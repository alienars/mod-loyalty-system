<?php

namespace LoyaltySystem\Marketing;

/**
 * Phase 12 — Filter catalog for the marketing segmentation engine.
 *
 * This file is the canonical, version-controlled list of every filter
 * the marketing team can use. The UI renders from this catalog; the
 * SegmentationCompiler accepts filter keys from this catalog; an
 * unknown key from the UI is rejected at the compiler boundary, not
 * silently accepted.
 *
 * ─── Why a catalog and not a free-form query builder ──────────────
 *
 * Every filter here has been:
 *   • Mapped to a known indexed column (or documented as a scan).
 *   • Validated for query-plan cost on representative data sizes.
 *   • Reviewed for combinatorial interaction with other filters.
 *
 * A free-form "build any WHERE clause" UI would let a marketer
 * accidentally write a query that scans tblinvoices unindexed. The
 * catalog approach makes those mistakes impossible at the source.
 *
 * ─── Filter definition shape ──────────────────────────────────────
 *
 *   key          — stable identifier the compiler matches against.
 *                  Never renamed (would break saved segments).
 *   group        — display grouping in the UI (A through G).
 *   label        — translation key for the human-facing name.
 *   input_type   — what UI control to render. One of:
 *                    'enum_multi'   — multi-select from a fixed list
 *                    'text_contains'— LIKE %term% (used sparingly)
 *                    'text_equals'  — exact match
 *                    'number_range' — min + max number inputs
 *                    'date_range'   — from/to date pickers
 *                    'days_since'   — single "within last N days" int
 *                    'spend_window' — days + minimum-amount pair
 *                    'boolean'      — single checkbox
 *   options_key  — for enum_multi: where to load the option list
 *                  (translated by controller before render).
 *   cost         — 'cheap' (indexed lookup), 'medium' (small join),
 *                  'expensive' (subquery aggregation). Surfaced in UI
 *                  so marketers know which filters slow the preview.
 */
class SegmentationFilters
{
    const GROUP_IDENTITY      = 'identity';
    const GROUP_TIER          = 'tier';
    const GROUP_POINTS        = 'points';
    const GROUP_SPENDING      = 'spending';
    const GROUP_SERVICES      = 'services';
    const GROUP_ENGAGEMENT    = 'engagement';
    const GROUP_SEGMENTATION  = 'segmentation';

    /**
     * The full catalog. See class docblock for the shape of each
     * filter definition.
     *
     * @return array<string, array{
     *   key: string,
     *   group: string,
     *   label: string,
     *   input_type: string,
     *   options_key?: string,
     *   cost: string,
     *   help?: string
     * }>
     */
    public static function all()
    {
        return [
            // ─── Group A — Client identity & WHMCS-native ──────────
            'client_status' => [
                'key' => 'client_status',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_client_status',
                'input_type' => 'enum_multi',
                'options_key' => 'client_status',
                'cost' => 'cheap',
            ],
            'country' => [
                'key' => 'country',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_country',
                'input_type' => 'enum_multi',
                'options_key' => 'countries',
                'cost' => 'cheap',
            ],
            'state' => [
                'key' => 'state',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_state',
                'input_type' => 'text_contains',
                'cost' => 'medium',
            ],
            'currency' => [
                'key' => 'currency',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_currency',
                'input_type' => 'enum_multi',
                'options_key' => 'currencies',
                'cost' => 'cheap',
            ],
            'language' => [
                'key' => 'language',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_language',
                'input_type' => 'enum_multi',
                'options_key' => 'languages',
                'cost' => 'cheap',
            ],
            'email_domain' => [
                'key' => 'email_domain',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_email_domain',
                'input_type' => 'text_contains',
                'cost' => 'medium',
                'help' => 'segment_filter_email_domain_help',
            ],
            'signup_date' => [
                'key' => 'signup_date',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_signup_date',
                'input_type' => 'date_range',
                'cost' => 'cheap',
            ],
            'last_login_days' => [
                'key' => 'last_login_days',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_last_login_days',
                'input_type' => 'days_since',
                'cost' => 'cheap',
            ],
            'client_group' => [
                'key' => 'client_group',
                'group' => self::GROUP_IDENTITY,
                'label' => 'segment_filter_client_group',
                'input_type' => 'enum_multi',
                'options_key' => 'client_groups',
                'cost' => 'cheap',
            ],

            // ─── Group B — Loyalty tier signals ────────────────────
            'current_tier' => [
                'key' => 'current_tier',
                'group' => self::GROUP_TIER,
                'label' => 'segment_filter_current_tier',
                'input_type' => 'enum_multi',
                'options_key' => 'loyalty_tiers',
                'cost' => 'cheap',
            ],
            'tier_assigned_days' => [
                'key' => 'tier_assigned_days',
                'group' => self::GROUP_TIER,
                'label' => 'segment_filter_tier_assigned_days',
                'input_type' => 'days_since',
                'cost' => 'cheap',
                'help' => 'segment_filter_tier_assigned_days_help',
            ],
            'tier_method' => [
                'key' => 'tier_method',
                'group' => self::GROUP_TIER,
                'label' => 'segment_filter_tier_method',
                'input_type' => 'enum_multi',
                'options_key' => 'tier_methods',
                'cost' => 'cheap',
            ],
            'at_risk_of_downgrade' => [
                'key' => 'at_risk_of_downgrade',
                'group' => self::GROUP_TIER,
                'label' => 'segment_filter_at_risk_downgrade',
                'input_type' => 'boolean',
                'cost' => 'cheap',
            ],
            'no_tier_assigned' => [
                'key' => 'no_tier_assigned',
                'group' => self::GROUP_TIER,
                'label' => 'segment_filter_no_tier',
                'input_type' => 'boolean',
                'cost' => 'cheap',
            ],

            // ─── Group C — Loyalty credit balance ──────────────────
            'available_balance' => [
                'key' => 'available_balance',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_available_balance',
                'input_type' => 'number_range',
                'cost' => 'expensive',
                'help' => 'segment_filter_available_balance_help',
            ],
            'lifetime_earned' => [
                'key' => 'lifetime_earned',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_lifetime_earned',
                'input_type' => 'number_range',
                'cost' => 'expensive',
            ],
            'lifetime_spent' => [
                'key' => 'lifetime_spent',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_lifetime_spent',
                'input_type' => 'number_range',
                'cost' => 'expensive',
            ],
            'has_unused_balance' => [
                'key' => 'has_unused_balance',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_has_unused_balance',
                'input_type' => 'boolean',
                'cost' => 'medium',
            ],
            'has_expiring_within_days' => [
                'key' => 'has_expiring_within_days',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_has_expiring_within_days',
                'input_type' => 'days_since',
                'cost' => 'medium',
            ],
            'last_earn_days' => [
                'key' => 'last_earn_days',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_last_earn_days',
                'input_type' => 'days_since',
                'cost' => 'medium',
            ],
            'last_spend_days' => [
                'key' => 'last_spend_days',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_last_spend_days',
                'input_type' => 'days_since',
                'cost' => 'medium',
            ],
            'never_spent_points' => [
                'key' => 'never_spent_points',
                'group' => self::GROUP_POINTS,
                'label' => 'segment_filter_never_spent',
                'input_type' => 'boolean',
                'cost' => 'medium',
            ],

            // ─── Group D — Spending behavior ───────────────────────
            'lifetime_spend' => [
                'key' => 'lifetime_spend',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_lifetime_spend',
                'input_type' => 'number_range',
                'cost' => 'expensive',
            ],
            'spend_last_days' => [
                'key' => 'spend_last_days',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_spend_last_days',
                'input_type' => 'days_since',
                'cost' => 'expensive',
                'help' => 'segment_filter_spend_last_days_help',
            ],
            // Verification filter — mirrors the tier engine's qualifying-spend
            // calculation EXACTLY (net tblaccounts payments over the window,
            // per-currency converted to base) so a segment built with it lists
            // precisely the clients who should qualify for a spend-based tier.
            'qualifying_spend_last_days' => [
                'key' => 'qualifying_spend_last_days',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_qualifying_spend_last_days',
                'input_type' => 'spend_window',
                'cost' => 'expensive',
                'help' => 'segment_filter_qualifying_spend_last_days_help',
            ],
            'paid_invoice_count' => [
                'key' => 'paid_invoice_count',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_paid_invoice_count',
                'input_type' => 'number_range',
                'cost' => 'expensive',
            ],
            'days_since_last_invoice' => [
                'key' => 'days_since_last_invoice',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_days_since_last_invoice',
                'input_type' => 'days_since',
                'cost' => 'medium',
            ],
            'has_overdue_invoice' => [
                'key' => 'has_overdue_invoice',
                'group' => self::GROUP_SPENDING,
                'label' => 'segment_filter_has_overdue',
                'input_type' => 'boolean',
                'cost' => 'medium',
            ],

            // ─── Group E — Product / service relationships ─────────
            'owns_loyalty_group' => [
                'key' => 'owns_loyalty_group',
                'group' => self::GROUP_SERVICES,
                'label' => 'segment_filter_owns_loyalty_group',
                'input_type' => 'enum_multi',
                'options_key' => 'product_groups',
                'cost' => 'expensive',
            ],
            'active_services_count' => [
                'key' => 'active_services_count',
                'group' => self::GROUP_SERVICES,
                'label' => 'segment_filter_active_services_count',
                'input_type' => 'number_range',
                'cost' => 'expensive',
            ],
            'hosting_status' => [
                'key' => 'hosting_status',
                'group' => self::GROUP_SERVICES,
                'label' => 'segment_filter_hosting_status',
                'input_type' => 'enum_multi',
                'options_key' => 'hosting_statuses',
                'cost' => 'medium',
            ],
            'domain_expiring_within_days' => [
                'key' => 'domain_expiring_within_days',
                'group' => self::GROUP_SERVICES,
                'label' => 'segment_filter_domain_expiring_days',
                'input_type' => 'days_since',
                'cost' => 'medium',
            ],

            // ─── Group F — Engagement & loyalty interactions ───────
            'has_redeemed_coupon' => [
                'key' => 'has_redeemed_coupon',
                'group' => self::GROUP_ENGAGEMENT,
                'label' => 'segment_filter_has_redeemed_coupon',
                'input_type' => 'boolean',
                'cost' => 'medium',
            ],
            'has_active_coupon' => [
                'key' => 'has_active_coupon',
                'group' => self::GROUP_ENGAGEMENT,
                'label' => 'segment_filter_has_active_coupon',
                'input_type' => 'boolean',
                'cost' => 'medium',
            ],
            'received_downgrade_warning' => [
                'key' => 'received_downgrade_warning',
                'group' => self::GROUP_ENGAGEMENT,
                'label' => 'segment_filter_received_downgrade_warning',
                'input_type' => 'boolean',
                'cost' => 'cheap',
            ],

            // ─── Group G — Segmentation meta (our tooling) ─────────
            // Note: The rollout gate is enforced ALWAYS (see
            // SegmentationEngine). This filter only narrows further.
            'in_specific_whmcs_group' => [
                'key' => 'in_specific_whmcs_group',
                'group' => self::GROUP_SEGMENTATION,
                'label' => 'segment_filter_in_specific_whmcs_group',
                'input_type' => 'enum_multi',
                'options_key' => 'client_groups',
                'cost' => 'cheap',
            ],
        ];
    }

    /**
     * Returns the catalog grouped by display group for the UI.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function byGroup()
    {
        $out = [];
        foreach (self::all() as $filter) {
            $g = $filter['group'];
            if (!isset($out[$g])) {
                $out[$g] = [];
            }
            $out[$g][] = $filter;
        }
        return $out;
    }

    /**
     * Whether a given filter key is in the catalog. Compiler uses this
     * as the whitelist guard.
     */
    public static function isKnown($key)
    {
        return isset(self::all()[(string) $key]);
    }

    /**
     * Whether a given group key is one of the canonical seven.
     */
    public static function isKnownGroup($group)
    {
        $known = [
            self::GROUP_IDENTITY, self::GROUP_TIER, self::GROUP_POINTS,
            self::GROUP_SPENDING, self::GROUP_SERVICES, self::GROUP_ENGAGEMENT,
            self::GROUP_SEGMENTATION,
        ];
        return in_array((string) $group, $known, true);
    }

    /**
     * Catalog entry for a filter, or null.
     */
    public static function get($key)
    {
        $all = self::all();
        return isset($all[(string) $key]) ? $all[(string) $key] : null;
    }
}
