<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronScheduler;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Services\RoundingService;
use WHMCS\Database\Capsule;

class DashboardController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::VIEW_DASHBOARD;

    /** @var CronScheduler */
    private $scheduler;
    /** @var TierRepository|null Phase 9.10 — optional for back-compat */
    private $tiers;
    /** @var CurrencyService|null */
    private $currency;
    /** @var RoundingService|null */
    private $rounding;

    public function __construct(
        ConfigRepository $config,
        CronScheduler $scheduler,
        TierRepository $tiers = null,
        CurrencyService $currency = null,
        RoundingService $rounding = null
    ) {
        parent::__construct($config);
        $this->scheduler = $scheduler;
        $this->tiers = $tiers;
        $this->currency = $currency;
        $this->rounding = $rounding;
    }

    public function index()
    {
        $stats = [
            'totalClients'           => $this->safeCount('mod_loyalty_client_tiers'),
            'totalCreditOutstanding' => $this->totalOutstanding(),
            'activeTiers'            => $this->safeCount('mod_loyalty_tiers', ['is_active' => 1]),
            'productGroups'          => $this->safeCount('mod_loyalty_product_groups'),
            'activeDiscountCodes'    => $this->safeCount('mod_loyalty_discount_codes', ['status' => 'active']),
            // Phase 11.6 — Sourced from ModuleMeta. Kept in the stats
            // array for back-compat with any custom template that might
            // still read $stats['moduleVersion']; the dashboard view
            // itself no longer renders it (sidebar footer is the
            // single display surface).
            'moduleVersion'          => \LoyaltySystem\Config\ModuleMeta::VERSION,
        ];

        $this->render('dashboard', [
            'stats'             => $stats,
            'jobs'              => $this->scheduler->listWithStatus(),
            'tierUpgradePaths'  => $this->buildTierUpgradePaths(),
            // Phase 9.11 — UnitFormatter is the single source of truth.
            'baseSymbol'        => \LoyaltySystem\Support\UnitFormatter::unit($this->config),
            // Phase 16 — Expose queue state to the view so it can render
            // the queued indicator badge on force-run buttons. Defaults to
            // false when the settings row doesn't exist yet (existing installs
            // that pre-date this phase work correctly without any migration).
            'forceRunQueued'    => $this->config->getBool(ConfigKeys::FORCE_RUN_QUEUED, false),
        ]);
    }

    /**
     * Phase 9.10 — Per-tier dual-metric reference table for the admin
     * dashboard. Replaces the obsolete development-phases roadmap.
     *
     * For each active tier (lowest first), exposes the live USD-derived
     * base-currency thresholds for BOTH metrics (purchase + wallet),
     * plus the evaluation window and wallet-shortcut flag. The view
     * renders this as a compact upgrade-paths table so admins can
     * answer "what does it take to reach tier X?" at a glance.
     *
     * Returns an empty array when prerequisites (TierRepository,
     * CurrencyService) aren't wired — the view degrades gracefully.
     */
    private function buildTierUpgradePaths()
    {
        if (!$this->tiers || !$this->currency) {
            return [];
        }
        try {
            $usdRate = $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            $usdRate = null;
        }

        // The evaluation window is a GLOBAL setting the engine reads on every
        // run (ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS) — NOT the legacy
        // per-tier mod_loyalty_tiers.evaluation_window_days column, which the
        // engine ignores and nothing keeps in sync. Reading the config here is
        // what makes this dashboard value reflect a Settings change live.
        $windowDays = (int) round(
            max(0.000001, $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365))
        );

        $tiers = $this->tiers->activeOrderedByThresholdAsc();
        $out = [];
        foreach ($tiers as $t) {
            $minBase = ($usdRate !== null && $this->rounding)
                ? $this->rounding->smartRound((float) $t->min_purchase_usd * $usdRate)
                : (float) $t->min_purchase_usd;
            $clientCount = $this->tiers->clientCount((int) $t->id);
            $out[] = (object) [
                'id'                    => (int) $t->id,
                'name'                  => (string) $t->name,
                'color'                 => (string) ($t->color ?: '#9ca3af'),
                'min_threshold_base'    => round($minBase, 2),
                'wallet_shortcut'       => (int) $t->allow_wallet_shortcut === 1,
                'evaluation_window_days'=> $windowDays,
                'client_count'          => $clientCount,
            ];
        }
        return $out;
    }

    // ─── Manual cron triggers ────────────────────────────────────────────
    //
    // ┌─────────────────────────────────────────────────────────────────┐
    // │  Button          │ Execution model │ Scope                     │
    // ├─────────────────────────────────────────────────────────────────┤
    // │ Run Due Now      │ Synchronous     │ Interval-gated: only jobs │
    // │                  │ (in this HTTP   │ whose interval has elapsed │
    // │                  │ request)        │ since their last run.     │
    // ├─────────────────────────────────────────────────────────────────┤
    // │ Force Run All    │ Async queue     │ All jobs, all clients,    │
    // │ Force Run [job]  │ (next cron tick,│ ignoring intervals.       │
    // │                  │ ≤ ~5 min)       │ executeForced() is used   │
    // │                  │                 │ where defined (widened     │
    // │                  │                 │ scope vs execute()).       │
    // └─────────────────────────────────────────────────────────────────┘
    //
    // Phase 16: "Force Run" operations write a flag to the settings table
    // and return immediately. cron.php picks up the flag on its next tick
    // and calls CronScheduler::runAll(). This eliminates PHP timeout risk
    // on large datasets and ensures a single, auditable execution path.

    /**
     * "Run Due Now" — synchronous, interval-gated.
     *
     * Identical to what cron.php does on a normal tick: runs only jobs
     * whose configured interval has elapsed since their last successful
     * run. Safe to execute synchronously because the per-job interval
     * gates the total work (no job runs unless it is genuinely due).
     */
    public function doRunScheduler()
    {
        $this->verifyCsrf();
        $results = $this->scheduler->runDue();
        $this->flashFromResults($this->t('dashboard_cron_scheduler_ran'), $results, true);
        $this->redirect('dashboard');
    }

    /**
     * "Force Run All" — async queue (Phase 16).
     *
     * Sets force_run_queued = '1' and returns immediately. The next
     * cron.php tick calls CronScheduler::runAll(), which runs every job
     * with widened scope (executeForced where defined), then resets the
     * flag to '0'. Intervals are ignored; all clients are in scope.
     */
    public function doForceRunAll()
    {
        $this->verifyCsrf();
        $this->config->set(ConfigKeys::FORCE_RUN_QUEUED, '1');
        $this->setFlash('info', $this->t('dashboard_cron_force_queued'));
        $this->redirect('dashboard');
    }

    /**
     * Per-job "Force Run" — async queue (Phase 16).
     *
     * Validates the requested job exists, then sets force_run_queued = '1'.
     * The next cron tick runs ALL jobs (runAll), not just the requested one,
     * because the queue is a global flag. This is intentional: a single
     * flag is simpler than a per-job queue and the execution cost of running
     * all jobs is the same as running one (intervals are already elapsed).
     */
    public function doForceRunJob()
    {
        $this->verifyCsrf();
        $jobName = (string) $this->input('job', '');

        // Validate the job name exists before accepting the queue request.
        $knownNames = array_column($this->scheduler->listWithStatus(), 'name');
        if (!in_array($jobName, $knownNames, true)) {
            $this->setFlash('error', $this->t('dashboard_cron_unknown_job', ['job' => $jobName]));
            $this->redirect('dashboard');
            return;
        }

        $this->config->set(ConfigKeys::FORCE_RUN_QUEUED, '1');
        $this->setFlash('info', $this->t('dashboard_cron_job_queued', ['job' => $jobName]));
        $this->redirect('dashboard');
    }

    /**
     * AJAX polling endpoint — live cron status for the dashboard Cron panel.
     * GET ?action=dashboard&do=cron-status
     *
     * Merges the persistent per-job last-run status (listWithStatus) with the
     * transient live-progress rows (progressSnapshot, Option B). Read-only,
     * gated by the class VIEW_DASHBOARD scope; no CSRF (GET, no mutation) —
     * mirrors MarketingController::doJobStatus().
     *
     * The `any_running` / `force_run_queued` flags tell the front-end poller
     * whether to keep polling or go idle.
     */
    public function doCronStatus()
    {
        $jobs     = $this->scheduler->listWithStatus();
        $progress = $this->scheduler->progressSnapshot();

        $anyRunning = false;
        $out = [];
        foreach ($jobs as $j) {
            $name = $j['name'];
            $p = isset($progress[$name]) ? $progress[$name] : null;
            $running = ($p !== null && empty($p['stale']));
            if ($running) {
                $anyRunning = true;
            }
            $out[] = [
                'name'             => $name,
                'running'          => $running,
                'stale'            => $p !== null ? (bool) ($p['stale'] ?? false) : false,
                'forced'           => $p !== null ? (bool) ($p['forced'] ?? false) : false,
                'processed'        => ($p !== null && isset($p['processed'])) ? (int) $p['processed'] : null,
                'total'            => ($p !== null && isset($p['total']) && $p['total'] !== null) ? (int) $p['total'] : null,
                'percent'          => ($p !== null && isset($p['percent']) && $p['percent'] !== null) ? (float) $p['percent'] : null,
                'started_at'       => $p !== null ? ($p['started_at'] ?? null) : null,
                'last_status'      => $j['last_status'],
                'last_run'         => $j['last_run'],
                'last_affected'    => $j['last_affected'],
                'last_duration_ms' => $j['last_duration_ms'],
            ];
        }

        $this->jsonResponse([
            'jobs'             => $out,
            'any_running'      => $anyRunning,
            'force_run_queued' => $this->config->getBool(ConfigKeys::FORCE_RUN_QUEUED, false),
            'server_time'      => date('Y-m-d H:i:s'),
        ]);
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    private function flashFromResults($prefix, array $results, $isDueOnly)
    {
        if (empty($results)) {
            $msg = $isDueOnly
                ? $this->t('dashboard_cron_no_due')
                : $prefix . ': ' . $this->t('dashboard_cron_no_jobs');
            $this->setFlash('warning', $msg);
            return;
        }

        $parts = [];
        $hadFailure = false;
        foreach ($results as $name => $r) {
            $status = $r['status'] ?? 'unknown';
            if ($status === 'failed') {
                $hadFailure = true;
                $parts[] = "{$name}=FAILED";
            } else {
                $parts[] = $name . ' (' . $this->summariseStats($r['stats'] ?? []) . ')';
            }
        }
        $this->setFlash(
            $hadFailure ? 'warning' : 'success',
            "{$prefix}: " . implode('; ', $parts)
        );
    }

    private function summariseStats(array $stats)
    {
        if (empty($stats)) {
            return '0';
        }
        $parts = [];
        foreach ($stats as $k => $v) {
            if (is_scalar($v)) {
                $parts[] = "{$k}={$v}";
            }
        }
        return implode(', ', $parts);
    }

    private function safeCount($table, array $where = [])
    {
        try {
            $q = Capsule::table($table);
            foreach ($where as $col => $val) {
                $q->where($col, $val);
            }
            return (int) $q->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function totalOutstanding()
    {
        try {
            return (float) Capsule::table('mod_loyalty_transactions')
                ->whereIn('type', ['earn', 'manual_credit', 'refund'])
                ->where('remaining_amount', '>', 0)
                ->sum('remaining_amount');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }
}
