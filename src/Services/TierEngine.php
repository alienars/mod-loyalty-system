<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Automated tier assignment engine.
 *
 *   evaluateClient($id)        : eval one client, atomically write tier change + history
 *   recalcDueClients($limit)   : cron-side batch over clients due for evaluation
 *   evaluateDowngradeRisk($id) : compute "you will lose this tier in N days" projection
 *   flagDueWarnings($limit)    : cron-side batch — mark at-risk clients
 *
 * Spend basis: SUM(tblaccounts.amountin − amountout) per client per
 *              window, multi-currency converted to base via currency.rate.
 *
 * Tier resolution: tiers sorted by min_purchase_usd DESC. For each
 *              (highest first), check purchase qualification OR wallet-
 *              shortcut. First match wins. If none, assign lowest active.
 */
class TierEngine
{
    /** @var TierRepository */
    private $tiers;
    /** @var ConfigRepository */
    private $config;
    /** @var CurrencyService */
    private $currency;
    /** @var RoundingService */
    private $rounding;
    /** @var AuditLogger */
    private $audit;
    /** @var NotificationService|null Optional — wired in Phase 8. */
    private $notifications;
    /** @var RolloutGate */
    private $gate;

    /** @var array<int,int> tier_id => sort_order, cached per-request */
    private $sortOrderCache = [];

    /**
     * Hysteresis: per-request guard so the effective-threshold refresh
     * runs at most once per PHP process. The USD rate is memoised in
     * CurrencyService for the process, so one pass is always sufficient —
     * a batch sweep funnels every client through evaluateClient(), and the
     * first call here stabilises all tiers; the rest are no-ops.
     * @var bool
     */
    private $thresholdsRefreshed = false;

    /**
     * Request-cached decode of the TIER_THRESHOLD_STATE JSON map
     * (tier id => published thresholds). Null until first loaded.
     * @var array<string,array>|null
     */
    private $thresholdState = null;

    public function __construct(
        TierRepository $tiers,
        ConfigRepository $config,
        CurrencyService $currency,
        RoundingService $rounding,
        AuditLogger $audit,
        NotificationService $notifications = null,
        RolloutGate $gate
    ) {
        $this->tiers = $tiers;
        $this->config = $config;
        $this->currency = $currency;
        $this->rounding = $rounding;
        $this->audit = $audit;
        $this->notifications = $notifications;
        $this->gate = $gate;
    }

    /**
     * Returns true when the iterator should SKIP this client.
     * Fail-closed: if gate is somehow absent, skip the client rather
     * than silently broadcasting to everyone outside rollout scope.
     */
    private function shouldSkipForRollout($clientId)
    {
        if ($this->gate === null) {
            return true; // fail-closed: gate unavailable → skip
        }
        return !$this->gate->isEnabledForClient((int) $clientId);
    }

    // ─── Threshold hysteresis (Schmitt trigger) ─────────────────────────

    /**
     * Run refreshEffectiveThresholds() at most once per request. Cheap in
     * steady state: one settings read + a handful of tier reads and ZERO
     * writes unless the rate actually crossed a dead-band edge. Failures are
     * swallowed so a transient issue never blocks tier evaluation — reads
     * then fall back to live smart-rounding.
     *
     * @param float $usdRate
     * @return bool  true only on the call that actually performed the refresh.
     */
    private function ensureEffectiveThresholds($usdRate)
    {
        if ($this->thresholdsRefreshed) {
            return false;
        }
        $this->thresholdsRefreshed = true;
        try {
            $this->refreshEffectiveThresholds($usdRate);
        } catch (\Throwable $e) {
            $this->audit->exception($e, ['stage' => 'tier_threshold_stabilize']);
        }
        return true;
    }

    /**
     * Recompute and persist each active tier's hysteresis-stabilised
     * base-currency thresholds for the current USD rate.
     *
     * SCHEMA-LESS: the published thresholds live as a JSON map under
     * ConfigKeys::TIER_THRESHOLD_STATE in mod_loyalty_settings (no migration,
     * no new columns). The threshold only moves once the converted value
     * (min/max_purchase_usd × rate) clears its smart-round snap boundary by
     * the configured margin — see RoundingService::stabilize(). The whole
     * map is rewritten only when something actually changes, so a hovering
     * rate produces no write churn. An admin editing min/max_purchase_usd is
     * detected (stored *_usd differs) and re-anchors live immediately.
     *
     * A short MySQL advisory lock serialises concurrent refreshes so two
     * processes can't clobber the single JSON row; if the lock can't be had
     * quickly another process is already refreshing, so we simply skip.
     *
     * @param float|null $usdRate  resolved rate (null → resolve here)
     */
    public function refreshEffectiveThresholds($usdRate = null)
    {
        if ($usdRate === null) {
            try {
                $usdRate = $this->currency->getUsdRate();
            } catch (\Throwable $e) {
                return;
            }
        }
        $usdRate = (float) $usdRate;
        if ($usdRate <= 0) {
            return;
        }

        // Defensive clamp: a negative margin is meaningless; an absurd one
        // would freeze the threshold forever. 50% is far beyond any sane band.
        $marginPct = max(0.0, min(50.0,
            $this->config->getFloat(ConfigKeys::TIER_THRESHOLD_HYSTERESIS_PERCENT, 2.0)
        ));

        // Calculation model. 'period' uses the SAME smart-round snapping but
        // skips the hysteresis dead-band, so the threshold tracks the selected
        // averaging period directly. Grace-period demotion protection below is
        // untouched and stays active in BOTH models.
        $periodMode = $this->config->getString(
            ConfigKeys::TIER_CALC_MODEL, ConfigKeys::TIER_CALC_MODEL_SMART
        ) === ConfigKeys::TIER_CALC_MODEL_PERIOD;

        if (!$this->acquireStateLock()) {
            return; // another process is refreshing; its result is authoritative.
        }
        try {
            $old = $this->loadThresholdState();   // fresh read under the lock
            $rows = Capsule::table('mod_loyalty_tiers')->where('is_active', 1)->get();
            $now = date('Y-m-d H:i:s');

            $new = [];
            $changed = false;

            foreach ($rows as $t) {
                $id      = (string) $t->id;
                $minUsd  = (float) $t->min_purchase_usd;
                $maxUsd  = ($t->max_purchase_usd !== null) ? (float) $t->max_purchase_usd : null;
                $entry   = isset($old[$id]) && is_array($old[$id]) ? $old[$id] : null;

                // Re-anchor (prev = null) when there is no prior entry OR the
                // admin changed the source USD amount — a deliberate edit must
                // take effect at once, not be damped by the dead-band.
                $minUnchanged = $entry !== null
                    && isset($entry['min_usd']) && abs((float) $entry['min_usd'] - $minUsd) <= 0.0001;
                $prevMin = ($minUnchanged && isset($entry['min'])) ? (float) $entry['min'] : null;
                $newMin  = $periodMode
                    ? $this->rounding->periodRound($minUsd * $usdRate)
                    : $this->rounding->stabilize($minUsd * $usdRate, $prevMin, $marginPct);

                $newMax = null;
                if ($maxUsd !== null) {
                    $maxUnchanged = $entry !== null
                        && array_key_exists('max_usd', $entry) && $entry['max_usd'] !== null
                        && abs((float) $entry['max_usd'] - $maxUsd) <= 0.0001;
                    $prevMax = ($maxUnchanged && isset($entry['max'])) ? (float) $entry['max'] : null;
                    $newMax  = $periodMode
                        ? $this->rounding->periodRound($maxUsd * $usdRate)
                        : $this->rounding->stabilize($maxUsd * $usdRate, $prevMax, $marginPct);
                }

                // Did this tier's published state move at all?
                $entryChanged = $entry === null
                    || !isset($entry['min']) || abs((float) $entry['min'] - $newMin) > 0.001
                    || (($entry['max'] ?? null) === null ? $newMax !== null
                            : ($newMax === null || abs((float) $entry['max'] - $newMax) > 0.001))
                    || !$minUnchanged
                    || ($maxUsd !== null && !($entry !== null && array_key_exists('max_usd', $entry)
                            && $entry['max_usd'] !== null && abs((float) $entry['max_usd'] - $maxUsd) <= 0.0001));

                if ($entryChanged) {
                    $changed = true;
                    $newEntry = [
                        'min_usd' => $minUsd,
                        'max_usd' => $maxUsd,
                        'min'     => $newMin,
                        'max'     => $newMax,
                        'rate'    => $usdRate,   // USD→base rate at publish (as-of trail)
                        'ts'      => $now,
                    ];

                    // Grace period (status hold). When an EXISTING tier's min
                    // threshold INCREASES — a real rate-driven jump, not a first
                    // anchor or admin min_usd edit (both leave $prevMin null) —
                    // shield current members from demotion for the configured
                    // Downgrade Warning lead time. They keep the tier and see the
                    // warning instead. A DECREASE grants no grace (promotions
                    // stay instant). A min-unchanged rebuild (e.g. a max-only
                    // change) preserves any in-flight grace.
                    if ($prevMin !== null && $newMin > $prevMin + 0.001) {
                        $warningDays = max(1, $this->config->getInt(ConfigKeys::DOWNGRADE_WARNING_DAYS_AHEAD, 14));
                        $newEntry['grace_until'] = date('Y-m-d', strtotime("+{$warningDays} days"));
                        $newEntry['grace_from']  = $prevMin; // pre-jump threshold (incumbent test)
                    } elseif ($prevMin !== null && abs($newMin - $prevMin) <= 0.001
                              && $entry !== null && !empty($entry['grace_until'])) {
                        $newEntry['grace_until'] = $entry['grace_until'];
                        if (isset($entry['grace_from'])) {
                            $newEntry['grace_from'] = $entry['grace_from'];
                        }
                    }

                    $new[$id] = $newEntry;
                } else {
                    // Unchanged → carry the prior entry verbatim (preserve its
                    // rate/ts) so the map serialises identically and we skip the write.
                    $new[$id] = $entry;
                }
            }

            // A removed/deactivated tier drops out of $new → map shrank → changed.
            if (count($new) !== count($old)) {
                $changed = true;
            }

            if ($changed) {
                $this->config->set(ConfigKeys::TIER_THRESHOLD_STATE, $new);
            }
            $this->thresholdState = $new; // refresh in-request cache either way
        } finally {
            $this->releaseStateLock();
        }
    }

    /**
     * The base-currency threshold actually in force for a tier: the
     * persisted, hysteresis-stabilised value from the JSON state map when
     * present, else a live smart-round fallback (pre-anchor window — e.g. the
     * very first evaluation, or a brand-new tier). Returns null for the 'max'
     * side of an open-ended top tier.
     *
     * @param object $tier
     * @param string $which   'min' | 'max'
     * @param float  $usdRate
     * @return float|null
     */
    private function effectiveThreshold($tier, $which, $usdRate)
    {
        $state = $this->thresholdStateMap();
        $entry = isset($state[(string) $tier->id]) && is_array($state[(string) $tier->id])
            ? $state[(string) $tier->id]
            : null;

        if ($which === 'max') {
            if (!isset($tier->max_purchase_usd) || $tier->max_purchase_usd === null) {
                return null;
            }
            if ($entry !== null && isset($entry['max']) && $entry['max'] !== null) {
                return (float) $entry['max'];
            }
            return $this->rounding->smartRound((float) $tier->max_purchase_usd * $usdRate);
        }

        if ($entry !== null && isset($entry['min']) && $entry['min'] !== null) {
            return (float) $entry['min'];
        }
        return $this->rounding->smartRound((float) $tier->min_purchase_usd * $usdRate);
    }

    /**
     * Lazy-loaded, request-cached decode of the TIER_THRESHOLD_STATE map.
     * @return array<string,array>
     */
    private function thresholdStateMap()
    {
        if ($this->thresholdState === null) {
            $this->thresholdState = $this->loadThresholdState();
        }
        return $this->thresholdState;
    }

    /** @return array<string,array> */
    private function loadThresholdState()
    {
        $decoded = $this->config->getJson(ConfigKeys::TIER_THRESHOLD_STATE, []);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Active threshold-increase grace window for a tier, or null.
     *
     * Set by refreshEffectiveThresholds() when a tier's min threshold jumps
     * UP; it shields existing members from demotion for the Downgrade Warning
     * lead time. Returns ['until' => 'Y-m-d', 'from' => float|null] while
     * today ≤ grace_until, else null (no window / expired). `from` is the
     * pre-jump threshold, used to protect only genuine incumbents.
     *
     * @param int $tierId
     * @return array{until:string,from:?float}|null
     */
    private function activeGraceFor($tierId)
    {
        $state = $this->thresholdStateMap();
        $entry = isset($state[(string) $tierId]) && is_array($state[(string) $tierId])
            ? $state[(string) $tierId]
            : null;
        if ($entry === null || empty($entry['grace_until'])) {
            return null;
        }
        $today = strtotime(date('Y-m-d'));
        $until = strtotime((string) $entry['grace_until']);
        if ($until === false || $until < $today) {
            return null; // no longer in the grace window
        }
        return [
            'until' => (string) $entry['grace_until'],
            'from'  => isset($entry['grace_from']) ? (float) $entry['grace_from'] : null,
        ];
    }

    /** Best-effort advisory lock around the single JSON state row. */
    private function acquireStateLock()
    {
        try {
            $row = Capsule::selectOne('SELECT GET_LOCK(?, ?) AS got', ['mod_loyalty_threshold_state', 2]);
            return !empty($row) && !empty($row->got);
        } catch (\Throwable $e) {
            // If locking is unavailable, proceed unguarded rather than block —
            // the worst case is a redundant recompute, which is harmless.
            return true;
        }
    }

    private function releaseStateLock()
    {
        try {
            Capsule::statement('SELECT RELEASE_LOCK(?)', ['mod_loyalty_threshold_state']);
        } catch (\Throwable $e) {
            // Best effort; the lock auto-releases when the connection closes.
        }
    }

    // ─── Single-client evaluation ───────────────────────────────────────

    /**
     * INSTANT evaluation — reads live wallet from `tblclients.credit`
     * and live in-window spend, atomically writes the tier change.
     *
     * Phase 9.13 CONTRACT: this method MUST NOT consult
     * `next_evaluation_at`. That gate is internal to
     * `recalcDueClients()`'s batch SELECT and exists ONLY to throttle
     * the scheduled cron. Direct callers (the WHMCS credit-change
     * hooks, admin actions, the Force-Run sweep) rely on this method
     * being unconditional so promotion and demotion happen in the
     * same request as the triggering event.
     *
     * Adding a "skip if next_evaluation_at is in the future" check
     * here would silently re-open the cron-latency exploit window
     * the 9.13 hooks were written to close. Don't.
     */
    public function evaluateClient($clientId)
    {
        $clientId = (int) $clientId;

        $tiers = $this->tiers->activeOrderedByThreshold();
        if (empty($tiers)) {
            return ['evaluated' => false, 'reason' => 'no_active_tiers'];
        }

        try {
            $usdRate = $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            // USD-rate misconfiguration is a recurring "missing config"
            // condition that would write the same row on every cron tick;
            // we only audit it as an exception so it shows up in the
            // error-severity filter.
            $this->audit->exception($e, [
                'client_id' => $clientId,
                'stage'     => 'tier_eval_usd_rate',
            ]);
            return ['evaluated' => false, 'reason' => 'usd_not_configured'];
        }

        // Hysteresis — stabilise every tier's effective base threshold for
        // the current rate before resolving. Runs once per process (memoised),
        // refreshing the in-memory state map that effectiveThreshold() reads.
        $this->ensureEffectiveThresholds($usdRate);

        $client = Capsule::table('tblclients')->where('id', $clientId)->first(['id', 'credit']);
        if (!$client) {
            return ['evaluated' => false, 'reason' => 'client_not_found'];
        }
        $wallet = (float) $client->credit;

        return Capsule::connection()->transaction(function () use ($clientId, $tiers, $usdRate, $wallet) {
            $current = Capsule::table('mod_loyalty_client_tiers')
                ->where('client_id', $clientId)
                ->lockForUpdate()
                ->first();

            $resolution = $this->resolveTier($clientId, $tiers, $usdRate, $wallet);
            $newTierId = $resolution['tier_id'];
            $method = $resolution['method'];
            $spend = $resolution['spend'];

            $prevTierId = $current ? (int) $current->tier_id : null;

            // Threshold-increase grace hold. If this evaluation would demote the
            // member OUT of a tier whose min threshold just jumped up (grace
            // window still open) AND they qualified under the pre-jump threshold,
            // keep them in their current tier until the window expires. They are
            // warned (see evaluateDowngradeRisk) rather than demoted on the spot.
            if ($prevTierId !== null
                && $newTierId !== $prevTierId
                && $this->changeDirection($prevTierId, $newTierId) === 'down') {
                $grace = $this->activeGraceFor($prevTierId);
                if ($grace !== null
                    && ($grace['from'] === null || $spend >= $grace['from'] - 0.001)) {
                    $newTierId = $prevTierId;
                    $method = 'grace_hold';
                }
            }

            $changed = $prevTierId !== $newTierId;

            $now = date('Y-m-d H:i:s');
            $recheckHours = max(1, $this->config->getInt(ConfigKeys::TIER_RECHECK_HOURS, 24));
            $nextEval = date('Y-m-d H:i:s', time() + ($recheckHours * 3600));

            if ($current) {
                Capsule::table('mod_loyalty_client_tiers')
                    ->where('client_id', $clientId)
                    ->update([
                        'tier_id' => $newTierId,
                        'assigned_at' => $changed ? $now : $current->assigned_at,
                        'qualifying_purchase_amount' => $spend,
                        'qualifying_wallet_balance' => $wallet,
                        'evaluation_method' => $method,
                        'next_evaluation_at' => $nextEval,
                        // Clear warning flag when tier actually changes.
                        'downgrade_warning_sent_at' => $changed ? null : $current->downgrade_warning_sent_at,
                    ]);
            } else {
                Capsule::table('mod_loyalty_client_tiers')->insert([
                    'client_id' => $clientId,
                    'tier_id' => $newTierId,
                    'assigned_at' => $now,
                    'qualifying_purchase_amount' => $spend,
                    'qualifying_wallet_balance' => $wallet,
                    'evaluation_method' => $method,
                    'next_evaluation_at' => $nextEval,
                ]);
            }

            $direction = null;
            if ($changed) {
                $direction = $this->changeDirection($prevTierId, $newTierId);
                Capsule::table('mod_loyalty_tier_history')->insert([
                    'client_id' => $clientId,
                    'from_tier_id' => $prevTierId,
                    'to_tier_id' => $newTierId,
                    'reason' => "Auto-eval ({$method})",
                    'changed_at' => $now,
                ]);

                // NOTE: tier.promoted / tier.demoted audit events are
                // intentionally NOT recorded. During cron/forced batch sweeps
                // they generated thousands of near-duplicate rows per run. The
                // authoritative per-client change trail is mod_loyalty_tier_history
                // (written just above); aggregate counts still roll up into the
                // cron.job_completed summary. The constants are retained in
                // AuditEvents so historical rows stay valid/filterable.

                // Phase 8: fire promotion notification when applicable.
                if ($this->notifications && $direction === 'up') {
                    try {
                        $this->notifications->tierPromoted($clientId, $prevTierId, $newTierId, $wallet);
                    } catch (\Throwable $e) {
                        $this->audit->exception($e, [
                            'client_id' => $clientId,
                            'stage'     => 'tier_promoted_notification',
                        ]);
                    }
                }
            }

            return [
                'evaluated' => true,
                'changed' => $changed,
                'direction' => $direction,
                'from_tier_id' => $prevTierId,
                'to_tier_id' => $newTierId,
                'method' => $method,
                'spend' => $spend,
                'wallet_balance' => $wallet,
                'next_evaluation_at' => $nextEval,
            ];
        });
    }

    // ─── Batch evaluation (cron) ────────────────────────────────────────

    /**
     * Phase 9.6 — Force sweep of EVERY Active WHMCS client, regardless of
     * whether they currently hold a `mod_loyalty_client_tiers` row. This
     * is the only correct "rebuild from authoritative source" operation:
     * the WHMCS client table is the truth, our assignment table is a
     * derivative cache. Any active client missing from it gets force-
     * assigned the base (lowest-threshold) tier via evaluateClient().
     *
     * Replaces Phase 9.5's recalcAllAssigned() (kept for back-compat
     * but now delegates here).
     *
     * @param int|null $limit  Optional cap (null = no cap).
     */
    public function recalcAllActiveClients($limit = null, callable $onProgress = null)
    {
        $stats = [
            'evaluated'      => 0,
            'newly_assigned' => 0,
            'promoted'       => 0,
            'demoted'        => 0,
            'unchanged'      => 0,
            'errors'         => 0,
            'skipped'        => 0,
        ];

        // Cursor-based chunked processing: never loads more than CHUNK_SIZE
        // client IDs into memory at once, regardless of total client count.
        // Each chunk sleeps 10ms after processing to release sustained DB
        // pressure on large datasets (18k+ clients).
        $chunkSize = 500;
        $lastId = 0;
        $totalProcessed = 0;
        $seen = 0; // clients iterated (incl. skipped) — the progress numerator

        // Live-progress denominator: total Active clients in scope (capped by
        // $limit when set). Best-effort — a count failure leaves it null
        // (indeterminate bar) and never blocks the sweep.
        $total = null;
        try {
            $total = (int) Capsule::table('tblclients')->where('status', 'Active')->count();
            if ($limit !== null) {
                $total = min($total, (int) $limit);
            }
        } catch (\Throwable $e) {
            $total = null;
        }
        if ($onProgress !== null) {
            $onProgress(0, $total);
        }

        do {
            $rows = Capsule::table('tblclients')
                ->where('status', 'Active')
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit($chunkSize)
                ->pluck('id');

            if (method_exists($rows, 'all')) {
                $rows = $rows->all();
            } else {
                $rows = (array) $rows;
            }

            if (empty($rows)) {
                break;
            }

            // Pre-load existing tier rows only for this chunk (≤500 IDs),
            // keeping the IN clause small and memory usage bounded.
            $existing = Capsule::table('mod_loyalty_client_tiers')
                ->whereIn('client_id', $rows)
                ->pluck('client_id');
            if (method_exists($existing, 'all')) {
                $existing = $existing->all();
            } else {
                $existing = (array) $existing;
            }
            $existingSet = array_flip(array_map('intval', $existing));

            foreach ($rows as $cid) {
                $cid = (int) $cid;

                if ($limit !== null && $totalProcessed >= (int) $limit) {
                    break 2;
                }
                $seen++;

                // Phase 11.2 — Rollout scope check. Out-of-scope clients
                // are skipped silently (counted under skipped, not errors).
                if ($this->shouldSkipForRollout($cid)) {
                    $stats['skipped']++;
                    continue;
                }
                $wasNew = !isset($existingSet[$cid]);
                try {
                    $result = $this->evaluateClient($cid);
                    if (!($result['evaluated'] ?? false)) {
                        $stats['skipped']++;
                        continue;
                    }
                    $stats['evaluated']++;
                    $totalProcessed++;
                    if ($wasNew) {
                        $stats['newly_assigned']++;
                    } elseif ($result['changed']) {
                        if ($result['direction'] === 'up') {
                            $stats['promoted']++;
                        } elseif ($result['direction'] === 'down') {
                            $stats['demoted']++;
                        }
                    } else {
                        $stats['unchanged']++;
                    }
                } catch (\Throwable $e) {
                    $stats['errors']++;
                    $this->audit->exception($e, [
                        'client_id' => $cid,
                        'stage'     => 'forced_tier_eval',
                    ]);
                }
            }

            $lastId = (int) end($rows);

            // Publish live progress once per chunk (bounded: ~total/500 writes).
            if ($onProgress !== null) {
                $onProgress($seen, $total);
            }

            // Brief yield between chunks — reduces sustained DB pressure
            // without meaningfully extending total runtime.
            if (count($rows) === $chunkSize) {
                usleep(10000); // 10ms
            }

        } while (count($rows) === $chunkSize);

        // Prune assignment rows only for clients that are PERMANENTLY gone —
        // deleted (no tblclients row) or Closed. Inactive is transient
        // (WHMCS auto-reactivates a client on new activity), so we preserve
        // an Inactive client's assignment + history rather than churning it
        // and rebuilding on their return. Bounded anti-join.
        $pruned = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->leftJoin('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->where(function ($q) {
                $q->whereNull('c.id')->orWhere('c.status', '=', 'Closed');
            })
            ->delete();
        $stats['pruned_ghosts'] = (int) $pruned;

        // Phase 11.3 — Summary stats roll up into the CronScheduler's
        // CRON_JOB_COMPLETED row when called from cron; for the admin-
        // initiated "force run" path, the dashboard already shows the
        // result. No standalone audit row needed here.
        return $stats;
    }

    /**
     * @deprecated since 9.6 — kept for back-compat. Use
     *   recalcAllActiveClients(); this now delegates there.
     */
    public function recalcAllAssigned($limit = null)
    {
        return $this->recalcAllActiveClients($limit);
    }

    public function recalcDueClients($limit = 500, callable $onProgress = null)
    {
        $now = date('Y-m-d H:i:s');
        $stats = ['evaluated' => 0, 'promoted' => 0, 'demoted' => 0, 'unchanged' => 0, 'errors' => 0, 'skipped' => 0];

        // Only sweep Active WHMCS clients. Inactive/Closed clients keep
        // their assignment row but are not re-evaluated on the schedule —
        // any real transaction re-evaluates them instantly via the
        // InvoicePaid / AddCredit hooks, which are not status-gated.
        $clientIds = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->join('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->where('c.status', 'Active')
            ->where(function ($q) use ($now) {
                $q->whereNull('ct.next_evaluation_at')
                  ->orWhere('ct.next_evaluation_at', '<=', $now);
            })
            ->orderByRaw('ct.next_evaluation_at IS NULL DESC')
            ->orderBy('ct.next_evaluation_at')
            ->limit((int) $limit)
            ->pluck('ct.client_id');

        if (method_exists($clientIds, 'all')) {
            $clientIds = $clientIds->all();
        } else {
            $clientIds = (array) $clientIds;
        }

        $total = count($clientIds);
        $seen = 0;
        if ($onProgress !== null) {
            $onProgress(0, $total);
        }

        foreach ($clientIds as $cid) {
            $seen++;
            // Phase 11.2 — Rollout scope check.
            if ($this->shouldSkipForRollout((int) $cid)) {
                $stats['skipped']++;
            } else {
                try {
                    $result = $this->evaluateClient((int) $cid);
                    if (!($result['evaluated'] ?? false)) {
                        $stats['skipped']++;
                    } else {
                        $stats['evaluated']++;
                        if ($result['changed']) {
                            if ($result['direction'] === 'up') {
                                $stats['promoted']++;
                            } elseif ($result['direction'] === 'down') {
                                $stats['demoted']++;
                            }
                        } else {
                            $stats['unchanged']++;
                        }
                    }
                } catch (\Throwable $e) {
                    $stats['errors']++;
                    $this->audit->exception($e, [
                        'client_id' => $cid,
                        'stage'     => 'cron_tier_eval',
                    ]);
                }
            }

            // Publish progress every 50 clients so a batch of up to $limit
            // shows movement without a settings write per client.
            if ($onProgress !== null && ($seen % 50) === 0) {
                $onProgress($seen, $total);
            }
        }

        if ($onProgress !== null) {
            $onProgress($seen, $total);
        }

        return $stats;
    }

    // ─── Downgrade risk ─────────────────────────────────────────────────

    public function evaluateDowngradeRisk($clientId)
    {
        $clientId = (int) $clientId;
        $current = Capsule::table('mod_loyalty_client_tiers')->where('client_id', $clientId)->first();
        if (!$current) {
            return null;
        }

        $tier = $this->tiers->find($current->tier_id);
        if (!$tier || (int) $tier->is_active !== 1) {
            return null;
        }

        // Can't downgrade below lowest active tier.
        $lowest = $this->tiers->lowestActive();
        if ($lowest && (int) $lowest->id === (int) $tier->id) {
            return null;
        }

        try {
            $usdRate = $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            return null;
        }

        $thresholdBase = $this->effectiveThreshold($tier, 'min', $usdRate);

        // Phase 9.16 — Wallet anchor SHORT-CIRCUIT.
        // Load the live wallet FIRST. If the user's wallet already
        // covers the current-tier threshold AND that tier honours the
        // wallet shortcut, they cannot lose this tier via spend-window
        // expiration — the wallet alone anchors them. Suppress the
        // warning before doing any projected-spend math.
        $client = Capsule::table('tblclients')->where('id', $clientId)->first(['credit']);
        $wallet = $client ? (float) $client->credit : 0.0;
        $walletShortcutAvailable = (int) $tier->allow_wallet_shortcut === 1;

        if ($walletShortcutAvailable && $wallet >= $thresholdBase) {
            return null;
        }

        $windowDays = max(0.000001, $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365));
        $since = date('Y-m-d H:i:s', (int) round(time() - $windowDays * 86400));
        $currentSpend = $this->clientSpendInBase($clientId, $since);

        $warningDays = max(1, $this->config->getInt(ConfigKeys::DOWNGRADE_WARNING_DAYS_AHEAD, 14));
        $atRiskEnd = date('Y-m-d 23:59:59', strtotime($since . " +{$warningDays} days"));
        $atRiskAmount = $this->clientSpendInBase($clientId, $since, $atRiskEnd);

        $projectedSpend = max(0.0, $currentSpend - $atRiskAmount);

        // Threshold-increase grace warning (takes precedence). When this tier's
        // min threshold just jumped up and the member is being shielded by the
        // grace window (they qualified under the pre-jump threshold but not the
        // new one), the real demotion deadline is the grace expiry — surface
        // that, with the shortfall to the NEW threshold ("spend this much more
        // to keep your tier"), rather than the payment-aging math.
        $grace = $this->activeGraceFor((int) $tier->id);
        if ($grace !== null
            && $currentSpend < $thresholdBase
            && ($grace['from'] === null || $currentSpend >= $grace['from'] - 0.001)) {
            $graceDays = max(1, (int) ((strtotime($grace['until']) - strtotime(date('Y-m-d'))) / 86400));
            return [
                'current_tier_id'           => (int) $tier->id,
                'current_tier_name'         => $tier->name,
                'current_spend'             => round($currentSpend, 2),
                'threshold_base'            => round($thresholdBase, 2),
                'at_risk_amount'            => 0.0,
                'projected_spend'           => round($currentSpend, 2),
                'shortfall_amount'          => round(max(0, $thresholdBase - $currentSpend), 2),
                'wallet_balance'            => round($wallet, 2),
                'wallet_shortcut_available' => $walletShortcutAvailable,
                'shortfall_wallet'          => $walletShortcutAvailable
                    ? round(max(0, $thresholdBase - $wallet), 2)
                    : null,
                'warning_days'              => $warningDays,
                'qualifying_path'           => (isset($current->evaluation_method) && $current->evaluation_method)
                    ? (string) $current->evaluation_method : null,
                'evaluation_window_days'    => $windowDays,
                'deadline_date'             => $grace['until'],
                'days_until_deadline'       => $graceDays,
                'reason'                    => 'threshold_increase', // distinguishes from window-aging
            ];
        }

        if ($projectedSpend >= $thresholdBase) {
            return null;
        }

        // Phase 11.1 — Capture HOW this client originally qualified for
        // the tier so the keep-tier modal can give path-specific advice
        // ("you qualified by purchases" vs "you qualified by wallet").
        // The persisted `evaluation_method` is the source of truth from
        // the last successful tier eval; null when older rows pre-date
        // Phase 9.x.
        $qualifyingPath = isset($current->evaluation_method) && $current->evaluation_method
            ? (string) $current->evaluation_method
            : null;

        // Compute the true deadline: the day the most-recent at-risk payment
        // ages out of the qualification window.  That payment was made on date D;
        // it exits the window when D + windowDays rolls past "today", so the
        // last day the client is still safe is D + windowDays (date-only math).
        // Using the MOST-RECENT at-risk payment gives the latest possible safe
        // date — i.e. the actual last day the user can act before being demoted.
        $windowDaysInt = (int) round($windowDays);
        $latestAtRiskDate = Capsule::table('tblaccounts')
            ->where('userid', $clientId)
            ->where('date', '>=', $since)
            ->where('date', '<=', $atRiskEnd)
            ->whereRaw('amountin > amountout')
            ->max('date');

        if ($latestAtRiskDate) {
            $deadlineDate = date('Y-m-d', strtotime(
                date('Y-m-d', strtotime($latestAtRiskDate)) . " +{$windowDaysInt} days"
            ));
        } else {
            // No individual payment row found (edge case: net computed from
            // multiple rows, or fractional-day window).  Fall back to the
            // at-risk window's far edge + one full window — still more accurate
            // than the old "today + warningDays" guess.
            $deadlineDate = date('Y-m-d', strtotime(
                date('Y-m-d', strtotime($atRiskEnd)) . " +{$windowDaysInt} days"
            ));
        }

        // Days remaining until the deadline (whole days, minimum 1 so the UI
        // never shows "0 days left" when the demotion fires on the same day).
        $todayMidnight = strtotime(date('Y-m-d'));
        $deadlineMidnight = strtotime($deadlineDate);
        $daysUntilDeadline = max(1, (int) (($deadlineMidnight - $todayMidnight) / 86400));

        return [
            'current_tier_id' => (int) $tier->id,
            'current_tier_name' => $tier->name,
            'current_spend' => round($currentSpend, 2),
            'threshold_base' => round($thresholdBase, 2),
            'at_risk_amount' => round($atRiskAmount, 2),
            'projected_spend' => round($projectedSpend, 2),
            'shortfall_amount' => round(max(0, $thresholdBase - $projectedSpend), 2),
            'wallet_balance' => round($wallet, 2),
            'wallet_shortcut_available' => $walletShortcutAvailable,
            'shortfall_wallet' => $walletShortcutAvailable
                ? round(max(0, $thresholdBase - $wallet), 2)
                : null,
            'warning_days' => $warningDays,
            // Phase 11.1 fields
            'qualifying_path'         => $qualifyingPath,   // 'purchase' | 'wallet_shortcut' | null
            'evaluation_window_days'  => $windowDays,
            'deadline_date'           => $deadlineDate,     // exact Y-m-d the qualifying spend ages out
            'days_until_deadline'     => $daysUntilDeadline, // whole days from today to deadline
        ];
    }

    public function flagDueWarnings($limit = 500, $cooldownDays = null)
    {
        // $cooldownDays is kept in the signature for backward compatibility but
        // is no longer used: we now send exactly ONE notification per at-risk
        // window (see Pass 2 below) and rely on flag-clearing (Pass 1) to allow
        // a fresh notification if the client becomes at-risk again in a future cycle.

        // ── Pass 1: clear stale flags ──────────────────────────────────────
        // For clients who already received a warning, re-evaluate their risk.
        // If they are no longer at risk (they spent enough, or the oldest
        // payment rolled back in scope), clear the flag.  This resets the
        // "already notified" state so a future at-risk entry will trigger
        // a new one-time notification.
        $flaggedIds = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->join('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->where('c.status', 'Active')
            ->whereNotNull('ct.downgrade_warning_sent_at')
            ->limit((int) $limit)
            ->pluck('ct.client_id');

        if (method_exists($flaggedIds, 'all')) {
            $flaggedIds = $flaggedIds->all();
        } else {
            $flaggedIds = (array) $flaggedIds;
        }

        foreach ($flaggedIds as $cid) {
            if ($this->shouldSkipForRollout((int) $cid)) {
                continue;
            }
            try {
                $risk = $this->evaluateDowngradeRisk((int) $cid);
                if ($risk === null) {
                    Capsule::table('mod_loyalty_client_tiers')
                        ->where('client_id', (int) $cid)
                        ->update(['downgrade_warning_sent_at' => null]);
                }
            } catch (\Throwable $e) {
                $this->audit->exception($e, [
                    'client_id' => (int) $cid,
                    'stage'     => 'downgrade_warning_flag_clear',
                ]);
            }
        }

        // ── Pass 2: detect newly at-risk clients and send ONE notification ─
        // Only clients with no existing flag are candidates — the flag is our
        // "notification already sent this cycle" marker.
        $unflaggedIds = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->join('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->where('c.status', 'Active')
            ->whereNull('ct.downgrade_warning_sent_at')
            ->limit((int) $limit)
            ->pluck('ct.client_id');

        if (method_exists($unflaggedIds, 'all')) {
            $unflaggedIds = $unflaggedIds->all();
        } else {
            $unflaggedIds = (array) $unflaggedIds;
        }

        $stats = ['checked' => 0, 'flagged' => 0, 'errors' => 0];

        foreach ($unflaggedIds as $cid) {
            // Phase 11.2 — Rollout scope check. We DON'T increment
            // 'checked' here because out-of-scope clients shouldn't
            // count against the per-run iteration limit.
            if ($this->shouldSkipForRollout((int) $cid)) {
                continue;
            }
            $stats['checked']++;
            try {
                $risk = $this->evaluateDowngradeRisk((int) $cid);
                if ($risk !== null) {
                    Capsule::table('mod_loyalty_client_tiers')
                        ->where('client_id', (int) $cid)
                        ->update(['downgrade_warning_sent_at' => date('Y-m-d H:i:s')]);
                    $stats['flagged']++;
                    $this->audit->record(AuditEvents::TIER_DOWNGRADE_WARNED, [
                        'client_id'    => (int) $cid,
                        'related_type' => 'tier',
                        'related_id'   => (int) $risk['current_tier_id'],
                        'tier_name'    => $risk['current_tier_name'],
                        'shortfall'    => $risk['shortfall_amount'],
                        'projected'    => $risk['projected_spend'],
                    ]);

                    // Phase 8: dispatch the email + SMS warning.
                    if ($this->notifications) {
                        try {
                            $this->notifications->downgradeWarning((int) $cid, $risk);
                        } catch (\Throwable $e) {
                            $this->audit->exception($e, [
                                'client_id' => (int) $cid,
                                'stage'     => 'downgrade_warning_notification',
                            ]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                $stats['errors']++;
                $this->audit->exception($e, [
                    'client_id' => (int) $cid,
                    'stage'     => 'downgrade_warning_eval',
                ]);
            }
        }

        return $stats;
    }

    // ─── Progress to next tier (for client widget) ──────────────────────

    /**
     * Compute the client's progress toward the next-higher active tier.
     *
     * @return array{
     *     percent: float,         // 0-100
     *     current_spend: float,   // in base currency
     *     current_threshold: float,
     *     next_threshold: float,
     *     next_tier: ?object,
     *     shortfall: float,
     *     is_max: bool,           // true when there is no next tier
     * }|null  null if the client has no tier assignment.
     */
    public function progressToNext($clientId)
    {
        $clientId = (int) $clientId;

        $current = Capsule::table('mod_loyalty_client_tiers')
            ->where('client_id', $clientId)
            ->first();
        if (!$current) {
            return null;
        }

        $currentTier = $this->tiers->find($current->tier_id);
        if (!$currentTier) {
            return null;
        }

        $allAsc = $this->tiers->activeOrderedByThresholdAsc();
        $next = null;
        $foundCurrent = false;
        foreach ($allAsc as $t) {
            if ($foundCurrent) { $next = $t; break; }
            if ((int) $t->id === (int) $currentTier->id) { $foundCurrent = true; }
        }

        try {
            $usdRate = $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            $usdRate = null;
        }

        $currentThreshold = ($usdRate !== null)
            ? $this->effectiveThreshold($currentTier, 'min', $usdRate)
            : 0.0;

        if ($next === null) {
            return [
                'percent' => 100.0,
                'current_spend' => 0.0,
                'current_threshold' => $currentThreshold,
                'next_threshold' => 0.0,
                'next_tier' => null,
                'shortfall' => 0.0,
                'is_max' => true,
            ];
        }

        $nextThreshold = ($usdRate !== null)
            ? $this->effectiveThreshold($next, 'min', $usdRate)
            : 0.0;

        $windowDays = max(0.000001, $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365));
        $since = date('Y-m-d H:i:s', (int) round(time() - $windowDays * 86400));
        $spend = $this->clientSpendInBase($clientId, $since);

        $span = $nextThreshold - $currentThreshold;
        $progress = max(0.0, $spend - $currentThreshold);
        $percent = ($span > 0) ? min(100.0, ($progress / $span) * 100.0) : 0.0;

        return [
            'percent' => round($percent, 1),
            'current_spend' => round($spend, 2),
            'current_threshold' => round($currentThreshold, 2),
            'next_threshold' => round($nextThreshold, 2),
            'next_tier' => $next,
            'shortfall' => round(max(0.0, $nextThreshold - $spend), 2),
            'is_max' => false,
        ];
    }

    /**
     * Phase 9.7 — Dual-metric tier transparency.
     *
     * Returns the FULL spend + wallet breakdown a UI needs to render two
     * parallel progress tracks. Tier qualification in this module is
     * "best-of": you reach a tier if EITHER your in-window spend OR
     * your current WHMCS wallet (`tblclients.credit`) crosses its
     * threshold (and the tier has wallet-shortcut enabled). The UI
     * needs both numbers and which one is winning.
     *
     * @return array{
     *   has_tier: bool,
     *   current_tier: ?object,
     *   current_tier_color: string,
     *   current_tier_threshold: float,    // base-currency threshold of current tier
     *   next_tier: ?object,
     *   next_tier_color: string,
     *   next_tier_threshold: float,       // 0 when is_max
     *   is_max: bool,
     *   wallet_shortcut_enabled: bool,    // for the NEXT tier (or current, when is_max)
     *   spend_current: float,
     *   spend_target: float,              // == next_tier_threshold (mirrored for templates)
     *   spend_percent: float,             // 0..100
     *   spend_shortfall: float,
     *   spend_qualifies: bool,            // does current spend already meet target?
     *   wallet_current: float,
     *   wallet_target: float,
     *   wallet_percent: float,            // 0..100
     *   wallet_shortfall: float,
     *   wallet_qualifies: bool,
     *   winning_method: ?string,          // 'purchase' | 'wallet_shortcut' | null
     *   stored_method: ?string,           // what was persisted at last eval
     * }|null  null when the client has no assignment at all.
     */
    public function tierBreakdown($clientId)
    {
        $clientId = (int) $clientId;

        $assignment = Capsule::table('mod_loyalty_client_tiers')
            ->where('client_id', $clientId)
            ->first();
        if (!$assignment) {
            return null;
        }

        $current = $this->tiers->find($assignment->tier_id);
        if (!$current) {
            return null;
        }

        try {
            $usdRate = $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            $usdRate = null;
        }

        // Resolve the next-higher active tier (or null when this is max).
        $allAsc = $this->tiers->activeOrderedByThresholdAsc();
        $next = null;
        $foundCurrent = false;
        foreach ($allAsc as $t) {
            if ($foundCurrent) { $next = $t; break; }
            if ((int) $t->id === (int) $current->id) { $foundCurrent = true; }
        }
        $isMax = ($next === null);

        // Threshold of the *target* metric — when max, the target IS the
        // current tier's own threshold (so the UI can still show 100%).
        $targetTier = $isMax ? $current : $next;
        $targetThreshold = ($usdRate !== null)
            ? $this->effectiveThreshold($targetTier, 'min', $usdRate)
            : 0.0;
        $currentTierThreshold = ($usdRate !== null)
            ? $this->effectiveThreshold($current, 'min', $usdRate)
            : 0.0;

        // Live wallet (authoritative — NOT the cached snapshot).
        $client = Capsule::table('tblclients')->where('id', $clientId)->first(['credit']);
        $walletCurrent = $client ? (float) $client->credit : 0.0;

        // Live in-window spend using the global qualification window.
        $windowDays = max(0.000001, $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365));
        $since = date('Y-m-d H:i:s', (int) round(time() - $windowDays * 86400));
        $spendCurrent = $this->clientSpendInBase($clientId, $since);

        // Percentages.
        if ($isMax) {
            $spendPercent  = 100.0;
            $walletPercent = 100.0;
        } else {
            $spendPercent  = $targetThreshold > 0 ? min(100.0, ($spendCurrent  / $targetThreshold) * 100.0) : 0.0;
            $walletPercent = $targetThreshold > 0 ? min(100.0, ($walletCurrent / $targetThreshold) * 100.0) : 0.0;
        }

        $walletShortcutEnabled = (int) $targetTier->allow_wallet_shortcut === 1;
        $spendQualifies  = $spendCurrent  >= $targetThreshold;
        $walletQualifies = $walletShortcutEnabled && ($walletCurrent >= $targetThreshold);

        // Winning method — the metric that actually grants the *current*
        // tier (or that holds them at max). When is_max we re-check
        // against the current tier's own threshold; otherwise we use the
        // persisted evaluation_method from the last evaluateClient() run
        // but cross-check against live values so the badge can't lie.
        $winning = null;
        if ($isMax) {
            $currentSpendForCurrent = $this->clientSpendInBase(
                $clientId,
                date('Y-m-d H:i:s', (int) round(time() - $windowDays * 86400))
            );
            if ($currentSpendForCurrent >= $currentTierThreshold) {
                $winning = 'purchase';
            } elseif ((int) $current->allow_wallet_shortcut === 1 && $walletCurrent >= $currentTierThreshold) {
                $winning = 'wallet_shortcut';
            }
        } else {
            $stored = isset($assignment->evaluation_method) ? (string) $assignment->evaluation_method : null;
            $winning = $stored ?: null;
        }

        return [
            'has_tier'                => true,
            'current_tier'            => $current,
            'current_tier_color'      => $current->color ?: '#5374b9',
            'current_tier_threshold'  => round($currentTierThreshold, 2),
            'next_tier'               => $next,
            'next_tier_color'         => $next ? ($next->color ?: '#5374b9') : ($current->color ?: '#5374b9'),
            'next_tier_threshold'     => round($targetThreshold, 2),
            'is_max'                  => $isMax,
            'wallet_shortcut_enabled' => $walletShortcutEnabled,
            'spend_current'           => round($spendCurrent, 2),
            'spend_target'            => round($targetThreshold, 2),
            'spend_percent'           => round($spendPercent, 1),
            'spend_shortfall'         => round(max(0.0, $targetThreshold - $spendCurrent), 2),
            'spend_qualifies'         => $spendQualifies,
            'wallet_current'          => round($walletCurrent, 2),
            'wallet_target'           => round($targetThreshold, 2),
            'wallet_percent'          => round($walletPercent, 1),
            'wallet_shortfall'        => round(max(0.0, $targetThreshold - $walletCurrent), 2),
            'wallet_qualifies'        => $walletQualifies,
            'winning_method'          => $winning,
            'stored_method'           => isset($assignment->evaluation_method) ? (string) $assignment->evaluation_method : null,
        ];
    }

    /**
     * Public exposure of the spend-in-base computation — used by hooks
     * that need to display client spend (e.g. progress widget).
     */
    public function clientSpendInBaseForRange($clientId, $since, $until = null)
    {
        return $this->clientSpendInBase($clientId, $since, $until);
    }

    // ─── Internals ──────────────────────────────────────────────────────

    private function resolveTier($clientId, array $tiers, $usdRate, $wallet)
    {
        $windowDays = max(0.000001, $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365));
        $since = date('Y-m-d H:i:s', (int) round(time() - $windowDays * 86400));

        // Spend is window-scoped, not tier-scoped: the SUM aggregation over
        // tblaccounts returns the same value for every tier. Compute it ONCE
        // per client instead of re-running the identical query inside the loop
        // (and again in the fallback) — the previous per-tier recompute
        // multiplied query volume by the tier count on every evaluation.
        $spend = $this->clientSpendInBase($clientId, $since);

        foreach ($tiers as $tier) {
            $minBase = $this->effectiveThreshold($tier, 'min', $usdRate);
            $maxBase = $this->effectiveThreshold($tier, 'max', $usdRate);

            $qualifiesByPurchase = $spend >= $minBase
                && ($maxBase === null || $spend < $maxBase);

            if ($qualifiesByPurchase) {
                return ['tier_id' => (int) $tier->id, 'method' => 'purchase', 'spend' => $spend];
            }

            if ((int) $tier->allow_wallet_shortcut === 1
                && $wallet >= $minBase
                && ($maxBase === null || $wallet < $maxBase)) {
                return ['tier_id' => (int) $tier->id, 'method' => 'wallet_shortcut', 'spend' => $spend];
            }
        }

        // Phase 9.12 — Fallback method now reflects HONEST state, not a
        // hardcoded "purchase". When the client doesn't qualify for any
        // tier on either metric and gets the lowest tier as a default,
        // we still label the method based on which side actually wins
        // (or 'purchase' when both are zero — base assignment).
        $lowest = end($tiers); // tiers sorted DESC by threshold, so last = lowest
        // $spend already computed once above — reuse it.

        $lowestMin = $this->effectiveThreshold($lowest, 'min', $usdRate);
        $walletShortcut = (int) $lowest->allow_wallet_shortcut === 1;

        // Spend qualifies the fallback tier → 'purchase'.
        if ($spend >= $lowestMin) {
            $method = 'purchase';
        // Wallet shortcut enabled AND wallet beats threshold → 'wallet_shortcut'.
        } elseif ($walletShortcut && $wallet >= $lowestMin) {
            $method = 'wallet_shortcut';
        // Neither qualifies → use whichever value is closer to the
        // threshold so the chip points at the "winning" condition.
        } else {
            $method = ($walletShortcut && $wallet > $spend) ? 'wallet_shortcut' : 'purchase';
        }

        return ['tier_id' => (int) $lowest->id, 'method' => $method, 'spend' => $spend];
    }

    /**
     * Sum of net cash received from a client within a date range,
     * converted to base currency. Defaults end to "now".
     */
    private function clientSpendInBase($clientId, $since, $until = null)
    {
        $q = Capsule::table('tblaccounts')
            ->where('userid', (int) $clientId)
            ->where('date', '>=', $since);
        if ($until !== null) {
            $q->where('date', '<=', $until);
        }

        // NET cash received in the CLIENT'S currency over the window.
        //
        // ROOT-CAUSE FIX: we no longer group by tblaccounts.currency. That
        // column is unreliable in WHMCS — for many installs/gateways it is 0
        // (unpopulated), because payment amounts are stored in the client's
        // currency and the authoritative currency is tblclients.currency. The
        // previous code treated any currency id that was neither the base id
        // NOR found in tblcurrencies (id 0 is never found) as "unknown" and
        // SKIPPED it — so every payment was dropped and every client's
        // qualifying spend came out as 0, stranding everyone in the base tier.
        // We now sum net ONCE and convert via the client's own currency, and
        // NEVER drop a payment.
        //
        // Uses the select(raw AS net)->first() idiom already proven elsewhere
        // in this codebase (StatisticsService, and the prior version of this
        // method) rather than ->sum(Expression), to avoid depending on how the
        // bundled Illuminate version handles a raw expression in aggregate().
        // COALESCE guarantees a numeric 0 (never NULL) when there are no rows.
        $row = $q->select(Capsule::raw('COALESCE(SUM(amountin - amountout), 0) AS net'))->first();
        $net = $row ? (float) $row->net : 0.0;
        if ($net <= 0.0) {
            return 0.0;
        }

        $baseId = (int) $this->config->getInt(ConfigKeys::BASE_CURRENCY_ID, 1);

        $client = Capsule::table('tblclients')->where('id', (int) $clientId)->first(['currency']);
        $curId = $client ? (int) $client->currency : 0;

        // Base currency — or an unknown/zero currency, defensively treated as
        // base — needs no conversion. A missing tblcurrencies row or a
        // non-positive rate also falls back to ×1 (never drop the payment).
        if ($curId <= 0 || $curId === $baseId) {
            return round($net, 2);
        }
        $cur = Capsule::table('tblcurrencies')->where('id', $curId)->first(['rate']);
        $rate = ($cur && (float) $cur->rate > 0) ? (float) $cur->rate : 1.0;
        return round($net * $rate, 2);
    }

    /**
     * 'up' / 'down' / null based on the sort_order of the two tiers.
     */
    private function changeDirection($fromId, $toId)
    {
        if ($fromId === null) {
            return 'up';
        }
        $fromSort = $this->tierSortOrder((int) $fromId);
        $toSort = $this->tierSortOrder((int) $toId);
        if ($toSort > $fromSort) {
            return 'up';
        }
        if ($toSort < $fromSort) {
            return 'down';
        }
        return null;
    }

    private function tierSortOrder($tierId)
    {
        if (isset($this->sortOrderCache[$tierId])) {
            return $this->sortOrderCache[$tierId];
        }
        $row = Capsule::table('mod_loyalty_tiers')->where('id', $tierId)->first(['sort_order']);
        return $this->sortOrderCache[$tierId] = ($row ? (int) $row->sort_order : 0);
    }
}
