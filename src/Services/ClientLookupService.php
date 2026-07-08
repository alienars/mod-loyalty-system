<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Repositories\TransactionRepository;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Services\RoundingService;
use WHMCS\Database\Capsule;

/**
 * Read-only helpers for the admin Manage-Credit UI:
 * find / search WHMCS clients and decorate them with current tier
 * + outstanding loyalty balance.
 */
class ClientLookupService
{
    /** @var TransactionRepository */
    private $tx;
    /** @var CurrencyService|null Phase 9.12 — live USD rate for chip cross-check */
    private $currency;
    /** @var RoundingService|null */
    private $rounding;

    public function __construct(
        TransactionRepository $tx,
        CurrencyService $currency = null,
        RoundingService $rounding = null
    ) {
        $this->tx = $tx;
        $this->currency = $currency;
        $this->rounding = $rounding;
    }

    public function find($clientId)
    {
        $client = Capsule::table('tblclients')
            ->select('id', 'firstname', 'lastname', 'email', 'companyname', 'status', 'credit AS native_credit')
            ->where('id', (int) $clientId)
            ->first();
        if (!$client) {
            return null;
        }
        return $this->decorate([$client])[0] ?? null;
    }

    /**
     * Default ordering: clients with the largest active balance first.
     * If $query is provided, it filters by id / email / name / company.
     *
     * Phase 9.6 — accepts an optional $filters array (existing callers
     * still pass nothing, so frozen-API safe):
     *   - 'tier_id'    : int     restrict to a specific tier
     *   - 'status'     : string  'Active' | 'Inactive' | 'Closed' | 'all' (default Active)
     *   - 'balance_min': float   include clients with active balance ≥ N
     *   - 'balance_max': float   include clients with active balance ≤ N
     *   - 'sort'       : string  'balance_desc' (default) | 'balance_asc' | 'id_desc'
     *
     * @return array{rows: object[], total: int}
     */
    public function search($query = '', $limit = 50, $offset = 0, array $filters = [])
    {
        $query = trim((string) $query);

        // Phase 9.6: a balance subquery is always joined (LEFT) so it can
        // serve both filtering (min/max) and sorting paths uniformly. The
        // PDO-quoted "now" literal stays inside the raw subquery, never
        // concatenated with user input — search/filter values are bound.
        $now = date('Y-m-d H:i:s');
        $balanceSubquery = Capsule::raw(
            '(SELECT client_id, SUM(remaining_amount) AS bal
                FROM mod_loyalty_transactions
               WHERE type IN ("earn","manual_credit","refund")
                 AND remaining_amount > 0
                 AND (expires_at IS NULL OR expires_at > '
                . Capsule::connection()->getPdo()->quote($now) . ')
               GROUP BY client_id) AS b'
        );

        $base = Capsule::table('tblclients AS c')
            ->leftJoin($balanceSubquery, 'b.client_id', '=', 'c.id')
            ->select(
                'c.id', 'c.firstname', 'c.lastname', 'c.email',
                'c.companyname', 'c.status', 'c.credit AS native_credit',
                Capsule::raw('COALESCE(b.bal, 0) AS balance_amount')
            );

        // Status filter — defaults to Active, 'all' opts out.
        $statusFilter = isset($filters['status']) ? (string) $filters['status'] : 'Active';
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $base->where('c.status', $statusFilter);
        }

        // Free-text / id search.
        if ($query !== '') {
            $base->where(function ($q) use ($query) {
                if (ctype_digit($query)) {
                    $q->orWhere('c.id', (int) $query);
                }
                $like = '%' . $query . '%';
                $q->orWhere('c.email', 'LIKE', $like)
                  ->orWhere('c.firstname', 'LIKE', $like)
                  ->orWhere('c.lastname', 'LIKE', $like)
                  ->orWhere('c.companyname', 'LIKE', $like);
            });
        }

        // Tier filter — inner-join the assignment table only when set.
        if (!empty($filters['tier_id'])) {
            $base->join(
                'mod_loyalty_client_tiers AS ct_f',
                'ct_f.client_id', '=', 'c.id'
            )->where('ct_f.tier_id', (int) $filters['tier_id']);
        }

        // Balance range — note: these match ACTIVE balance only.
        if (isset($filters['balance_min']) && $filters['balance_min'] !== '' && $filters['balance_min'] !== null) {
            $base->whereRaw('COALESCE(b.bal, 0) >= ?', [(float) $filters['balance_min']]);
        }
        if (isset($filters['balance_max']) && $filters['balance_max'] !== '' && $filters['balance_max'] !== null) {
            $base->whereRaw('COALESCE(b.bal, 0) <= ?', [(float) $filters['balance_max']]);
        }

        $countQ = clone $base;
        $total = (int) $countQ->count();

        // Sort.
        $sort = isset($filters['sort']) ? (string) $filters['sort'] : '';
        if ($sort === '') {
            $sort = ($query === '') ? 'balance_desc' : 'id_desc';
        }
        switch ($sort) {
            case 'balance_asc':
                $base->orderByRaw('COALESCE(b.bal, 0) ASC')->orderBy('c.id', 'desc');
                break;
            case 'id_desc':
                $base->orderBy('c.id', 'desc');
                break;
            case 'balance_desc':
            default:
                $base->orderByRaw('COALESCE(b.bal, 0) DESC')->orderBy('c.id', 'desc');
                break;
        }

        $rows = $base
            ->limit($limit)
            ->offset($offset)
            ->get()
            ->all();

        return [
            'rows' => $this->decorate($rows),
            'total' => $total,
        ];
    }

    /**
     * Adds 'balance' and 'tier' to each client row.
     * @param object[] $clients
     * @return object[]
     */
    private function decorate(array $clients)
    {
        if (empty($clients)) {
            return [];
        }

        $ids = array_map(function ($c) { return (int) $c->id; }, $clients);
        $balances = $this->tx->balancesForClients($ids);

        // Phase 9.7: include the dual-metric snapshot (spend at last eval,
        // wallet at last eval, persisted method). Phase 9.12: also pull
        // `min_purchase_usd` + `allow_wallet_shortcut` so we can cross-
        // check the stored `evaluation_method` against the actual numbers.
        // The persisted method is stale the moment a client's spend
        // rolls out of the eval window; we recompute the "winning" chip
        // on the fly from snapshot vs threshold so the table never lies.
        $tierRows = Capsule::table('mod_loyalty_client_tiers AS ct')
            ->leftJoin('mod_loyalty_tiers AS t', 't.id', '=', 'ct.tier_id')
            ->select(
                'ct.client_id',
                't.name AS tier_name',
                't.color AS tier_color',
                't.id AS tier_id',
                't.min_purchase_usd AS min_usd',
                't.allow_wallet_shortcut AS shortcut_enabled',
                'ct.qualifying_purchase_amount AS spend_at_eval',
                'ct.qualifying_wallet_balance AS wallet_at_eval',
                'ct.evaluation_method AS method'
            )
            ->whereIn('ct.client_id', $ids)
            ->get();

        // Live USD rate (cached per request inside CurrencyService).
        $usdRate = null;
        if ($this->currency) {
            try {
                $usdRate = $this->currency->getUsdRate();
            } catch (\Throwable $e) {
                $usdRate = null;
            }
        }

        $tiers = [];
        foreach ($tierRows as $r) {
            // Phase 9.12 — derive the authoritative winning method.
            $minUsd          = (float) ($r->min_usd ?? 0);
            $shortcut        = (int) ($r->shortcut_enabled ?? 0) === 1;
            $spendSnap       = (float) ($r->spend_at_eval ?? 0);
            $walletSnap      = (float) ($r->wallet_at_eval ?? 0);
            $thresholdBase = ($usdRate !== null && $this->rounding)
                ? $this->rounding->smartRound($minUsd * $usdRate)
                : $minUsd;

            $spendQualifies  = ($thresholdBase <= 0) ? ($spendSnap  > 0) : ($spendSnap  >= $thresholdBase);
            $walletQualifies = $shortcut
                && (($thresholdBase <= 0) ? ($walletSnap > 0) : ($walletSnap >= $thresholdBase));

            // Strict resolution order — matches TierEngine::resolveTier:
            //   1. Spend qualifies → purchase wins.
            //   2. Wallet shortcut qualifies → wallet_shortcut wins.
            //   3. Neither qualifies (base-tier fallback) → no chip wins.
            if ($spendQualifies) {
                $live = 'purchase';
            } elseif ($walletQualifies) {
                $live = 'wallet_shortcut';
            } else {
                $live = ''; // honest "none" — both chips render neutral.
            }
            $r->method_live      = $live;            // authoritative for chip highlight
            $r->method_persisted = (string) ($r->method ?? '');
            $r->method           = $live !== '' ? $live : $r->method_persisted;
            $r->threshold_base   = $thresholdBase;

            $tiers[(int) $r->client_id] = $r;
        }

        $out = [];
        foreach ($clients as $c) {
            $cid = (int) $c->id;
            $out[] = (object) [
                'id' => $cid,
                'firstname' => $c->firstname,
                'lastname' => $c->lastname,
                'email' => $c->email,
                'companyname' => $c->companyname,
                'status' => $c->status,
                'native_credit' => isset($c->native_credit) ? (float) $c->native_credit : 0.0,
                'balance' => isset($balances[$cid]) ? (float) $balances[$cid] : 0.0,
                'tier' => $tiers[$cid] ?? null,
            ];
        }
        return $out;
    }

    public function clientCount()
    {
        try {
            return (int) Capsule::table('tblclients')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
