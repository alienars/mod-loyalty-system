<?php

namespace LoyaltySystem\Marketing;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Services\RolloutGate;
use WHMCS\Database\Capsule;

/**
 * Phase 12 — SQL compiler for marketing segment filter specs.
 *
 * Translates a structured filter spec (validated against
 * SegmentationFilters::all()) into a parameterised SQL WHERE clause
 * plus its bind parameter list.
 *
 * ─── Critical invariants ──────────────────────────────────────────
 *
 *   1. NEVER concatenates user input into SQL. Every value goes
 *      through Capsule's bind layer.
 *
 *   2. Every filter key is validated against the catalog whitelist
 *      BEFORE any SQL generation. Unknown keys are silently dropped,
 *      not echoed back into a query.
 *
 *   3. The rollout gate clause is ALWAYS prepended, regardless of
 *      what the marketer selected. Out-of-rollout customers are
 *      structurally invisible to this engine.
 *
 *   4. The opt-out filter is ALWAYS appended, regardless of what the
 *      marketer selected. Opted-out customers are structurally
 *      invisible to this engine.
 *
 * ─── Filter spec shape ────────────────────────────────────────────
 *
 *   [
 *     'and' => [
 *       ['key' => 'current_tier',   'value' => [1, 3]],
 *       ['key' => 'country',        'value' => ['IR', 'AE']],
 *       ['or' => [
 *         ['key' => 'spend_last_days',     'value' => ['days' => 90, 'min' => 1000000]],
 *         ['key' => 'available_balance',   'value' => ['min' => 50000]],
 *       ]],
 *     ],
 *   ]
 *
 * AND default, with one level of OR nesting allowed (per the
 * Phase 12 decision matrix). Deeper nesting throws.
 *
 * ─── Return format ────────────────────────────────────────────────
 *
 * compile() returns:
 *   [
 *     'sql_where'  => '(rollout) AND (opt_out) AND (user_filters)',
 *     'bindings'   => [param values in order],
 *     'used_keys'  => ['current_tier', 'country', ...] (for audit)
 *   ]
 *
 * Callers concatenate this WHERE into their own SELECT skeleton.
 * The compiler does NOT build SELECT clauses — the engine and
 * exporter each have their own column lists.
 */
class SegmentationCompiler
{
    const MAX_NESTING_DEPTH = 2; // top-level AND + one OR group

    /** @var ConfigRepository */
    private $config;
    /** @var RolloutGate */
    private $gate;

    public function __construct(ConfigRepository $config, RolloutGate $gate)
    {
        $this->config = $config;
        $this->gate = $gate;
    }

    /**
     * @param array $spec Filter spec — see class docblock.
     * @return array{sql_where: string, bindings: array, used_keys: string[]}
     */
    public function compile(array $spec)
    {
        $bindings = [];
        $usedKeys = [];

        // ─── Mandatory rollout gate clause (Phase 11.2 compliance) ─
        // Marketers can NEVER see customers outside the rollout scope,
        // regardless of any filter combination they choose.
        $rolloutClause = $this->buildRolloutClause($bindings);

        // ─── Mandatory opt-out filter (Phase 12 decision #5) ──────
        // Opted-out customers are excluded from every export,
        // unconditionally. Marketers cannot disable this.
        $optOutClause = "(tblclients.emailoptout IS NULL "
                      . "OR tblclients.emailoptout = '' "
                      . "OR tblclients.emailoptout = 'off')";

        // ─── User-selected filters ────────────────────────────────
        // Phase 12 post-deploy hardening: track whether the spec
        // contained items vs. whether the compiler actually produced
        // SQL from them. A spec with items that produced no clauses
        // is a SILENT FAILURE (typo'd filter keys, malformed values,
        // unknown filter types) — we surface it via `had_user_clauses`
        // in the return value so callers can detect it.
        $userClause = '1=1';
        $hadItems = isset($spec['and']) && is_array($spec['and']) && !empty($spec['and']);
        $compiledItemCount = 0;
        if ($hadItems) {
            $userClause = $this->compileAndGroup(
                $spec['and'], $bindings, $usedKeys, 1, $compiledItemCount
            );
        }

        // Strict AND of the three mandatory components. Parenthesise
        // each to make operator precedence unambiguous regardless of
        // any future OR sub-group inside `userClause`.
        $sql = "({$rolloutClause}) AND ({$optOutClause}) AND ({$userClause})";

        return [
            'sql_where'        => $sql,
            'bindings'         => $bindings,
            'used_keys'        => array_values(array_unique($usedKeys)),
            // Diagnostic flags for the controller / tests:
            'had_user_items'   => $hadItems,
            'compiled_items'   => $compiledItemCount,
            // True ONLY when spec had items but ZERO produced SQL —
            // i.e. the engine ran an effectively unfiltered query.
            // Controller logs this so production issues surface in
            // the audit log.
            'silent_drop'      => $hadItems && $compiledItemCount === 0,
        ];
    }

    // ─── Top-level + recursive compilation ────────────────────────

    /**
     * Compile a list of items into a strictly AND-joined WHERE
     * fragment. Each leaf and each OR sub-group is wrapped in
     * parentheses so operator precedence is unambiguous:
     *
     *   (leaf1) AND (leaf2) AND ((leafA OR leafB))
     *
     * The `$producedCount` out-parameter reports how many items in
     * the input list actually contributed SQL — used by compile() to
     * detect the silent-drop failure mode.
     */
    private function compileAndGroup(array $items, array &$bindings, array &$usedKeys, $depth, &$producedCount = 0)
    {
        if ($depth > self::MAX_NESTING_DEPTH) {
            throw new \InvalidArgumentException('Filter nesting exceeds maximum depth.');
        }

        $clauses = [];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }

            if (isset($item['or']) && is_array($item['or'])) {
                // OR nest — one level only
                if ($depth >= self::MAX_NESTING_DEPTH) {
                    throw new \InvalidArgumentException('Only one level of OR nesting is supported.');
                }
                $or = $this->compileOrGroup($item['or'], $bindings, $usedKeys, $depth + 1);
                if ($or !== '') {
                    // Wrap in parens so the OR group binds tighter
                    // than the surrounding ANDs.
                    $clauses[] = "({$or})";
                    $producedCount++;
                }
            } elseif (isset($item['key'])) {
                $clause = $this->compileLeaf($item, $bindings, $usedKeys);
                if ($clause !== '') {
                    // Wrap leaf in parens too. Most leaves are already
                    // self-bounded (EXISTS, single comparison) but
                    // explicit parens protect against any future leaf
                    // that internally contains OR — strict AND
                    // semantics regardless.
                    $clauses[] = "({$clause})";
                    $producedCount++;
                }
            }
        }

        return empty($clauses) ? '1=1' : implode(' AND ', $clauses);
    }

    private function compileOrGroup(array $items, array &$bindings, array &$usedKeys, $depth)
    {
        if ($depth > self::MAX_NESTING_DEPTH) {
            throw new \InvalidArgumentException('Filter nesting exceeds maximum depth.');
        }

        $clauses = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['key'])) { continue; }
            $clause = $this->compileLeaf($item, $bindings, $usedKeys);
            if ($clause !== '') {
                $clauses[] = $clause;
            }
        }
        return implode(' OR ', $clauses);
    }

    // ─── Per-filter SQL generators ────────────────────────────────

    /**
     * Translate a single {key, value} leaf into a SQL fragment.
     * Returns '' for unknown keys (silent drop — UI shouldn't allow
     * but compiler is defensive).
     */
    private function compileLeaf(array $leaf, array &$bindings, array &$usedKeys)
    {
        $key = isset($leaf['key']) ? (string) $leaf['key'] : '';
        if (!SegmentationFilters::isKnown($key)) {
            return '';
        }
        $value = isset($leaf['value']) ? $leaf['value'] : null;
        $usedKeys[] = $key;

        switch ($key) {
            // ─── Group A — Identity ────────────────────────────────
            case 'client_status':
                return $this->enumMulti('tblclients.status', $value, $bindings, ['Active', 'Inactive', 'Closed']);
            case 'country':
                return $this->enumMulti('tblclients.country', $value, $bindings);
            case 'state':
                return $this->textContains('tblclients.state', $value, $bindings);
            case 'currency':
                return $this->enumMultiInt('tblclients.currency', $value, $bindings);
            case 'language':
                return $this->enumMulti('tblclients.language', $value, $bindings);
            case 'email_domain':
                // Match the part after @, case-insensitive
                $v = trim((string) $value);
                if ($v === '') { return ''; }
                $bindings[] = '%@' . str_replace(['%', '_'], ['\\%', '\\_'], $v) . '%';
                return 'tblclients.email LIKE ?';
            case 'signup_date':
                return $this->dateRange('tblclients.datecreated', $value, $bindings);
            case 'last_login_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return 'tblclients.lastlogin >= DATE_SUB(NOW(), INTERVAL ? DAY)';
            case 'client_group':
                return $this->enumMultiInt('tblclients.groupid', $value, $bindings);

            // ─── Group B — Tier signals ────────────────────────────
            case 'current_tier':
                $ids = $this->intArray($value);
                if (empty($ids)) { return ''; }
                $placeholders = $this->placeholders($ids, $bindings);
                return "EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id "
                     . "AND ct.tier_id IN ({$placeholders}))";
            case 'tier_assigned_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id "
                     . "AND ct.assigned_at >= DATE_SUB(NOW(), INTERVAL ? DAY))";
            case 'tier_method':
                $methods = $this->stringArray($value, ['purchase', 'wallet_shortcut']);
                if (empty($methods)) { return ''; }
                $placeholders = $this->placeholders($methods, $bindings);
                return "EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id "
                     . "AND ct.evaluation_method IN ({$placeholders}))";
            case 'at_risk_of_downgrade':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id "
                     . "AND ct.downgrade_warning_sent_at IS NOT NULL)";
            case 'no_tier_assigned':
                if (!$this->isTrue($value)) { return ''; }
                return "NOT EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id)";

            // ─── Group C — Points / credit ─────────────────────────
            case 'available_balance':
                return $this->balanceRange($value, $bindings);
            case 'lifetime_earned':
                return $this->sumByType($value, $bindings, ['earn', 'manual_credit', 'refund']);
            case 'lifetime_spent':
                return $this->sumByType($value, $bindings, ['consume']);
            case 'has_unused_balance':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM mod_loyalty_transactions tx "
                     . "WHERE tx.client_id = tblclients.id AND tx.remaining_amount > 0)";
            case 'has_expiring_within_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM mod_loyalty_transactions tx "
                     . "WHERE tx.client_id = tblclients.id "
                     . "AND tx.remaining_amount > 0 "
                     . "AND tx.expires_at IS NOT NULL "
                     . "AND tx.expires_at <= DATE_ADD(NOW(), INTERVAL ? DAY))";
            case 'last_earn_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM mod_loyalty_transactions tx "
                     . "WHERE tx.client_id = tblclients.id "
                     . "AND tx.type IN ('earn', 'manual_credit') "
                     . "AND tx.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY))";
            case 'last_spend_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM mod_loyalty_transactions tx "
                     . "WHERE tx.client_id = tblclients.id "
                     . "AND tx.type = 'consume' "
                     . "AND tx.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY))";
            case 'never_spent_points':
                if (!$this->isTrue($value)) { return ''; }
                return "NOT EXISTS (SELECT 1 FROM mod_loyalty_transactions tx "
                     . "WHERE tx.client_id = tblclients.id AND tx.type = 'consume')";

            // ─── Group D — Spending behavior ───────────────────────
            case 'lifetime_spend':
                return $this->invoiceSumRange($value, $bindings, null);
            case 'spend_last_days':
                return $this->spendInLastDays($value, $bindings);
            case 'qualifying_spend_last_days':
                return $this->qualifyingSpendInLastDays($value, $bindings);
            case 'paid_invoice_count':
                return $this->paidInvoiceCountRange($value, $bindings);
            case 'days_since_last_invoice':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM tblinvoices inv "
                     . "WHERE inv.userid = tblclients.id "
                     . "AND inv.status = 'Paid' "
                     . "AND inv.datepaid >= DATE_SUB(NOW(), INTERVAL ? DAY))";
            case 'has_overdue_invoice':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM tblinvoices inv "
                     . "WHERE inv.userid = tblclients.id "
                     . "AND inv.status = 'Unpaid' "
                     . "AND inv.duedate < CURDATE())";

            // ─── Group E — Product / service ───────────────────────
            case 'owns_loyalty_group':
                $groupIds = $this->intArray($value);
                if (empty($groupIds)) { return ''; }
                $placeholders = $this->placeholders($groupIds, $bindings);
                return "EXISTS (SELECT 1 FROM tblhosting h "
                     . "JOIN mod_loyalty_product_group_items pgi "
                     . "  ON pgi.item_type = 'product' AND pgi.item_id = h.packageid "
                     . "WHERE h.userid = tblclients.id "
                     . "AND pgi.loyalty_group_id IN ({$placeholders}))";
            case 'active_services_count':
                $range = $this->numberRange($value);
                if ($range === null) { return ''; }
                $clauses = [];
                $sub = "(SELECT COUNT(*) FROM tblhosting h "
                     . "WHERE h.userid = tblclients.id AND h.domainstatus = 'Active')";
                if ($range['min'] !== null) {
                    $bindings[] = $range['min'];
                    $clauses[] = "{$sub} >= ?";
                }
                if ($range['max'] !== null) {
                    $bindings[] = $range['max'];
                    $clauses[] = "{$sub} <= ?";
                }
                return empty($clauses) ? '' : implode(' AND ', $clauses);
            case 'hosting_status':
                $statuses = $this->stringArray($value, ['Active', 'Suspended', 'Terminated', 'Pending', 'Cancelled', 'Fraud']);
                if (empty($statuses)) { return ''; }
                $placeholders = $this->placeholders($statuses, $bindings);
                return "EXISTS (SELECT 1 FROM tblhosting h "
                     . "WHERE h.userid = tblclients.id "
                     . "AND h.domainstatus IN ({$placeholders}))";
            case 'domain_expiring_within_days':
                $days = $this->intDays($value);
                if ($days === null) { return ''; }
                $bindings[] = $days;
                return "EXISTS (SELECT 1 FROM tbldomains d "
                     . "WHERE d.userid = tblclients.id "
                     . "AND d.status = 'Active' "
                     . "AND d.expirydate <= DATE_ADD(CURDATE(), INTERVAL ? DAY))";

            // ─── Group F — Engagement ──────────────────────────────
            case 'has_redeemed_coupon':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM mod_loyalty_discount_codes dc "
                     . "WHERE dc.client_id = tblclients.id AND dc.status = 'used')";
            case 'has_active_coupon':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM mod_loyalty_discount_codes dc "
                     . "WHERE dc.client_id = tblclients.id AND dc.status = 'active')";
            case 'received_downgrade_warning':
                if (!$this->isTrue($value)) { return ''; }
                return "EXISTS (SELECT 1 FROM mod_loyalty_client_tiers ct "
                     . "WHERE ct.client_id = tblclients.id "
                     . "AND ct.downgrade_warning_sent_at IS NOT NULL)";

            // ─── Group G — Segmentation meta ───────────────────────
            case 'in_specific_whmcs_group':
                return $this->enumMultiInt('tblclients.groupid', $value, $bindings);
        }
        return '';
    }

    // ─── Reusable SQL fragment helpers ────────────────────────────

    private function enumMulti($column, $value, array &$bindings, array $whitelist = null)
    {
        $values = $this->stringArray($value, $whitelist);
        if (empty($values)) { return ''; }
        $placeholders = $this->placeholders($values, $bindings);
        return "{$column} IN ({$placeholders})";
    }

    private function enumMultiInt($column, $value, array &$bindings)
    {
        $ids = $this->intArray($value);
        if (empty($ids)) { return ''; }
        $placeholders = $this->placeholders($ids, $bindings);
        return "{$column} IN ({$placeholders})";
    }

    private function textContains($column, $value, array &$bindings)
    {
        $v = trim((string) $value);
        if ($v === '') { return ''; }
        $bindings[] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $v) . '%';
        return "{$column} LIKE ?";
    }

    private function dateRange($column, $value, array &$bindings)
    {
        if (!is_array($value)) { return ''; }
        $clauses = [];
        if (!empty($value['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value['from'])) {
            $bindings[] = $value['from'] . ' 00:00:00';
            $clauses[] = "{$column} >= ?";
        }
        if (!empty($value['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value['to'])) {
            $bindings[] = $value['to'] . ' 23:59:59';
            $clauses[] = "{$column} <= ?";
        }
        return empty($clauses) ? '' : '(' . implode(' AND ', $clauses) . ')';
    }

    private function balanceRange($value, array &$bindings)
    {
        $range = $this->numberRange($value);
        if ($range === null) { return ''; }
        $sub = "(SELECT COALESCE(SUM(tx.remaining_amount), 0) "
             . "FROM mod_loyalty_transactions tx "
             . "WHERE tx.client_id = tblclients.id AND tx.remaining_amount > 0)";
        $clauses = [];
        if ($range['min'] !== null) {
            $bindings[] = $range['min'];
            $clauses[] = "{$sub} >= ?";
        }
        if ($range['max'] !== null) {
            $bindings[] = $range['max'];
            $clauses[] = "{$sub} <= ?";
        }
        return empty($clauses) ? '' : implode(' AND ', $clauses);
    }

    private function sumByType($value, array &$bindings, array $types)
    {
        $range = $this->numberRange($value);
        if ($range === null) { return ''; }
        $typePlaceholders = [];
        foreach ($types as $t) {
            $bindings[] = $t;
            $typePlaceholders[] = '?';
        }
        $typeIn = implode(', ', $typePlaceholders);
        $sub = "(SELECT COALESCE(SUM(ABS(tx.amount)), 0) FROM mod_loyalty_transactions tx "
             . "WHERE tx.client_id = tblclients.id AND tx.type IN ({$typeIn}))";
        $clauses = [];
        if ($range['min'] !== null) {
            $bindings[] = $range['min'];
            $clauses[] = "{$sub} >= ?";
        }
        if ($range['max'] !== null) {
            $bindings[] = $range['max'];
            $clauses[] = "{$sub} <= ?";
        }
        return empty($clauses) ? '' : implode(' AND ', $clauses);
    }

    private function invoiceSumRange($value, array &$bindings, $daysWindow)
    {
        $range = $this->numberRange($value);
        if ($range === null) { return ''; }
        $whereExtras = '';
        if ($daysWindow !== null) {
            $bindings[] = (int) $daysWindow;
            $whereExtras = "AND inv.datepaid >= DATE_SUB(NOW(), INTERVAL ? DAY) ";
        }
        $sub = "(SELECT COALESCE(SUM(inv.total), 0) FROM tblinvoices inv "
             . "WHERE inv.userid = tblclients.id AND inv.status = 'Paid' {$whereExtras})";
        $clauses = [];
        if ($range['min'] !== null) {
            $bindings[] = $range['min'];
            $clauses[] = "{$sub} >= ?";
        }
        if ($range['max'] !== null) {
            $bindings[] = $range['max'];
            $clauses[] = "{$sub} <= ?";
        }
        return empty($clauses) ? '' : implode(' AND ', $clauses);
    }

    private function spendInLastDays($value, array &$bindings)
    {
        if (!is_array($value)) { return ''; }
        $days = isset($value['days']) ? (int) $value['days'] : 0;
        $min  = isset($value['min']) ? $this->parseNumber($value['min']) : null;
        $max  = isset($value['max']) ? $this->parseNumber($value['max']) : null;
        if ($days <= 0 || ($min === null && $max === null)) { return ''; }
        return $this->invoiceSumRange(['min' => $min, 'max' => $max], $bindings, $days);
    }

    /**
     * Qualifying spend over the last N days ≥ min, computed on the SAME basis
     * as TierEngine::clientSpendInBase() so the audience matches the tier
     * engine's decision exactly:
     *
     *   • Source is tblaccounts NET cash (amountin − amountout), NOT invoice
     *     totals — actual money received.
     *   • The client's TOTAL net over the window is taken (NOT split by the
     *     unreliable tblaccounts.currency, which is frequently 0 and used to
     *     make every payment get dropped); a net ≤ 0 contributes 0.
     *   • Conversion uses the client's own currency (tblclients.currency):
     *     base — or an unknown/zero currency, treated as base — needs no
     *     conversion; a valid non-base currency uses its tblcurrencies.rate
     *     (≤ 0 or missing → ×1, matching the engine's `if ($rate <= 0) 1.0`).
     *
     * IMPORTANT — query shape: correlation lives in SCALAR subqueries over
     * REAL tables (tblaccounts, tblcurrencies) referencing tblclients. We must
     * NOT use a derived table (`FROM (SELECT … GROUP BY …)`) that references
     * tblclients — MySQL/MariaDB cannot correlate a derived table to an outer
     * query (no portable LATERAL) and would throw "Unknown column
     * tblclients.id". Portable to MySQL 5.6+ / MariaDB.
     */
    private function qualifyingSpendInLastDays($value, array &$bindings)
    {
        if (!is_array($value)) { return ''; }
        $days = isset($value['days']) ? (int) $value['days'] : 0;
        $min  = isset($value['min']) ? $this->parseNumber($value['min']) : null;
        if ($days <= 0 || $min === null) { return ''; }

        $baseId = (int) $this->config->getInt(ConfigKeys::BASE_CURRENCY_ID, 1);

        // net = client's SUM(amountin - amountout) over the window (none → 0),
        // dropped if ≤ 0 via GREATEST(net, 0); then converted using the
        // client's currency. The rate lookup only runs for a genuine non-base
        // currency (the CASE short-circuits base/unknown to ×1 first).
        $sub = "(GREATEST(COALESCE((SELECT SUM(ta.amountin - ta.amountout) "
             .                     "FROM tblaccounts ta "
             .                     "WHERE ta.userid = tblclients.id "
             .                       "AND ta.date >= DATE_SUB(NOW(), INTERVAL ? DAY)), 0), 0) "
             .   "* (CASE WHEN tblclients.currency = ? THEN 1 "
             .           "WHEN COALESCE(tblclients.currency, 0) <= 0 THEN 1 "
             .           "ELSE COALESCE((SELECT c.rate FROM tblcurrencies c "
             .                          "WHERE c.id = tblclients.currency AND c.rate > 0), 1) END))";

        // Binding order MUST match placeholder order in $sub, left to right:
        // days (inner DATE_SUB), baseId (CASE), then the outer threshold.
        $bindings[] = $days;
        $bindings[] = $baseId;
        $bindings[] = $min;
        return "{$sub} >= ?";
    }

    private function paidInvoiceCountRange($value, array &$bindings)
    {
        $range = $this->numberRange($value);
        if ($range === null) { return ''; }
        $sub = "(SELECT COUNT(*) FROM tblinvoices inv "
             . "WHERE inv.userid = tblclients.id AND inv.status = 'Paid')";
        $clauses = [];
        if ($range['min'] !== null) {
            $bindings[] = (int) $range['min'];
            $clauses[] = "{$sub} >= ?";
        }
        if ($range['max'] !== null) {
            $bindings[] = (int) $range['max'];
            $clauses[] = "{$sub} <= ?";
        }
        return empty($clauses) ? '' : implode(' AND ', $clauses);
    }

    // ─── Rollout gate clause ──────────────────────────────────────

    /**
     * The Phase 11.2 rollout gate, expressed as a SQL clause that
     * limits the entire segment query to in-rollout customers.
     *
     *   mode = disabled         → '1=0'  (no customers ever visible)
     *   mode = specific_clients → tblclients.id IN (...)
     *   mode = client_groups    → tblclients.groupid IN (...)
     *   mode = global           → '1=1'  (all customers)
     */
    private function buildRolloutClause(array &$bindings)
    {
        $mode = $this->config->getString(ConfigKeys::ROLLOUT_MODE, ConfigKeys::ROLLOUT_MODE_DISABLED);

        switch ($mode) {
            case ConfigKeys::ROLLOUT_MODE_GLOBAL:
                return '1=1';

            case ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS:
                $csv = (string) $this->config->getString(ConfigKeys::ROLLOUT_CLIENT_IDS, '');
                $ids = $this->parseCsvIntList($csv);
                if (empty($ids)) { return '1=0'; }
                $placeholders = $this->placeholders($ids, $bindings);
                return "tblclients.id IN ({$placeholders})";

            case ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS:
                $csv = (string) $this->config->getString(ConfigKeys::ROLLOUT_GROUP_IDS, '');
                $ids = $this->parseCsvIntList($csv);
                if (empty($ids)) { return '1=0'; }
                $placeholders = $this->placeholders($ids, $bindings);
                return "tblclients.groupid IN ({$placeholders})";

            case ConfigKeys::ROLLOUT_MODE_DISABLED:
            default:
                return '1=0';
        }
    }

    // ─── Value-parsing helpers ────────────────────────────────────

    private function intArray($value)
    {
        if (!is_array($value)) { return []; }
        $out = [];
        foreach ($value as $v) {
            $i = (int) $v;
            if ($i > 0 && !in_array($i, $out, true)) { $out[] = $i; }
        }
        return $out;
    }

    private function stringArray($value, array $whitelist = null)
    {
        if (!is_array($value)) { return []; }
        $out = [];
        foreach ($value as $v) {
            $s = trim((string) $v);
            if ($s === '') { continue; }
            if ($whitelist !== null && !in_array($s, $whitelist, true)) { continue; }
            if (!in_array($s, $out, true)) { $out[] = $s; }
        }
        return $out;
    }

    private function isTrue($value)
    {
        if (is_bool($value)) { return $value; }
        if (is_int($value)) { return $value === 1; }
        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true);
        }
        return false;
    }

    private function intDays($value)
    {
        if (is_array($value) && isset($value['days'])) {
            $value = $value['days'];
        }
        $d = (int) $value;
        return $d > 0 ? $d : null;
    }

    private function numberRange($value)
    {
        if (!is_array($value)) { return null; }
        $min = isset($value['min']) ? $this->parseNumber($value['min']) : null;
        $max = isset($value['max']) ? $this->parseNumber($value['max']) : null;
        if ($min === null && $max === null) { return null; }
        return ['min' => $min, 'max' => $max];
    }

    private function parseNumber($value)
    {
        if ($value === null || $value === '') { return null; }
        if (is_numeric($value)) { return (float) $value; }
        return null;
    }

    private function placeholders(array $values, array &$bindings)
    {
        $placeholders = [];
        foreach ($values as $v) {
            $bindings[] = $v;
            $placeholders[] = '?';
        }
        return implode(', ', $placeholders);
    }

    private function parseCsvIntList($csv)
    {
        $csv = trim((string) $csv);
        if ($csv === '') { return []; }
        $tokens = preg_split('/[\s,;]+/', $csv);
        $out = [];
        foreach ($tokens as $t) {
            $t = trim($t);
            if ($t === '' || !ctype_digit($t)) { continue; }
            $i = (int) $t;
            if ($i > 0 && !in_array($i, $out, true)) { $out[] = $i; }
        }
        return $out;
    }
}
