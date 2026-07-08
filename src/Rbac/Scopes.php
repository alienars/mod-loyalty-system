<?php

namespace LoyaltySystem\Rbac;

/**
 * Phase 13 — Canonical RBAC scope catalog.
 *
 * Every gateable action in the module has a scope here. The catalog is
 * the source of truth for:
 *   • the permissions matrix UI on the RBAC admin page (rows ↔ scopes)
 *   • the `RequiresPermission` trait's `$requiredScope` declarations
 *   • the audit log filter (granted/revoked scopes appear here)
 *
 * ─── Naming convention ────────────────────────────────────────────
 *
 *   view_X   — read-only access to section X
 *   manage_X — full read+write access to section X
 *
 * The view/manage split is reserved for sections where read-only
 * access has a real audience (Settings, Credit). For sections where
 * seeing implies acting (Tiers, Discount Codes), one scope is enough.
 *
 * ─── Special scope: `*` ───────────────────────────────────────────
 *
 * The wildcard means "every scope, including future ones". Implicitly
 * granted to WHMCS Full Administrators (see PermissionService). Can
 * be explicitly assigned to any role/admin.
 *
 * ─── Adding new scopes in future phases ───────────────────────────
 *
 * When a future phase introduces a new gated section:
 *   1. Add a constant here.
 *   2. Add it to `all()` and to the appropriate `groups()` entry.
 *   3. Add it to lang/english.php and lang/farsi.php.
 *   4. Declare it on the protecting controller via $requiredScope.
 *
 * Existing role/admin mappings stay as-is. Mappings that hold the
 * wildcard `*` auto-inherit the new scope; specific mappings have to
 * be explicitly updated through the RBAC UI.
 */
class Scopes
{
    const WILDCARD = '*';

    // ─── Group 1 — Dashboard & visibility ─────────────────────────
    const VIEW_DASHBOARD     = 'view_dashboard';
    const VIEW_REPORTS       = 'view_reports';
    const VIEW_AUDIT_LOG     = 'view_audit_log';
    // Phase 15 — Destructive: truncate the entire audit log. Even an
    // admin granted this scope must ALSO be a WHMCS Full Administrator
    // (hard isFullAdministrator() check in the controller). Granted to
    // no custom role by default → effectively Full-Admins-only.
    const PURGE_AUDIT_LOG    = 'purge_audit_log';

    // ─── Group 2 — Loyalty configuration ──────────────────────────
    const MANAGE_TIERS               = 'manage_tiers';
    const MANAGE_PRODUCT_GROUPS      = 'manage_product_groups';
    const MANAGE_DISCOUNT_CODES      = 'manage_discount_codes';

    // ─── Group 3 — Customer credit operations ─────────────────────
    const VIEW_CREDIT                  = 'view_credit';
    const MANAGE_CREDIT                = 'manage_credit';
    const MANAGE_CLIENT_LOYALTY_POPUP  = 'manage_client_loyalty_popup';

    // ─── Group 4 — System configuration ───────────────────────────
    const VIEW_SETTINGS   = 'view_settings';
    const MANAGE_SETTINGS = 'manage_settings';
    const MANAGE_ROLLOUT  = 'manage_rollout';
    const MANAGE_LOGGING  = 'manage_logging';

    // ─── Group 5 — Marketing ──────────────────────────────────────
    const VIEW_MARKETING_SEGMENTS = 'view_marketing_segments';
    const EXPORT_MARKETING_DATA   = 'export_marketing_data';

    // ─── Group 6 — RBAC self-management ───────────────────────────
    const MANAGE_PERMISSIONS = 'manage_permissions';

    /**
     * Every scope in catalog order. The RBAC matrix UI renders rows
     * in this exact order.
     *
     * @return string[]
     */
    public static function all()
    {
        return [
            self::VIEW_DASHBOARD,
            self::VIEW_REPORTS,
            self::VIEW_AUDIT_LOG,
            self::PURGE_AUDIT_LOG,
            self::MANAGE_TIERS,
            self::MANAGE_PRODUCT_GROUPS,
            self::MANAGE_DISCOUNT_CODES,
            self::VIEW_CREDIT,
            self::MANAGE_CREDIT,
            self::MANAGE_CLIENT_LOYALTY_POPUP,
            self::VIEW_SETTINGS,
            self::MANAGE_SETTINGS,
            self::MANAGE_ROLLOUT,
            self::MANAGE_LOGGING,
            self::VIEW_MARKETING_SEGMENTS,
            self::EXPORT_MARKETING_DATA,
            self::MANAGE_PERMISSIONS,
        ];
    }

    /**
     * Scopes grouped by domain for the matrix UI's row groupings.
     *
     * @return array<string, string[]>
     */
    public static function groups()
    {
        return [
            'dashboard'    => [
                self::VIEW_DASHBOARD,
                self::VIEW_REPORTS,
                self::VIEW_AUDIT_LOG,
                self::PURGE_AUDIT_LOG,
            ],
            'config'       => [
                self::MANAGE_TIERS,
                self::MANAGE_PRODUCT_GROUPS,
                self::MANAGE_DISCOUNT_CODES,
            ],
            'credit'       => [
                self::VIEW_CREDIT,
                self::MANAGE_CREDIT,
                self::MANAGE_CLIENT_LOYALTY_POPUP,
            ],
            'system'       => [
                self::VIEW_SETTINGS,
                self::MANAGE_SETTINGS,
                self::MANAGE_ROLLOUT,
                self::MANAGE_LOGGING,
            ],
            'marketing'    => [
                self::VIEW_MARKETING_SEGMENTS,
                self::EXPORT_MARKETING_DATA,
            ],
            'rbac'         => [
                self::MANAGE_PERMISSIONS,
            ],
        ];
    }

    /**
     * Whether a given string is a known scope. Used at the boundary
     * of every write path so unknown / typo'd scopes can't be saved.
     */
    public static function isKnown($scope)
    {
        if ($scope === self::WILDCARD) {
            return true;
        }
        return in_array((string) $scope, self::all(), true);
    }
}
