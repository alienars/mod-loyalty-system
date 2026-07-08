<?php

namespace LoyaltySystem\Rbac;

/**
 * Phase 13 — The single permission-check function.
 *
 * Every other enforcement point (the RequiresPermission trait, the
 * BaseController nav filter, the AdminRouter middleware step) ends
 * up calling `adminCan($adminId, $scope)`. Concentrating the logic
 * in one place means a future policy change (e.g., "add API tokens")
 * needs to touch this file only.
 *
 * ─── Resolution algorithm ────────────────────────────────────────
 *
 *   1. If $adminId <= 0 → false (no logged-in admin → no scopes).
 *
 *   2. If the admin's role is auto-full-access (per the JSON's
 *      `auto_full_access_role_ids` list — defaults to [1] = WHMCS
 *      Full Administrators) → true.
 *
 *   3. If the RBAC JSON has NO assignments at all (no roles, no
 *      admins) → bootstrap mode → grant `*` so the first admin can
 *      configure RBAC for everyone else. As soon as one assignment
 *      is saved, bootstrap mode ends.
 *
 *   4. Build the admin's scope set from the union of:
 *        a) the custom role mapped to their WHMCS role (if any)
 *        b) the custom role mapped to their WHMCS admin ID (if any)
 *
 *   5. If `*` is in the set → true.
 *      Else: return whether $scope is explicitly in the set.
 *
 * ─── Per-request memoization ─────────────────────────────────────
 *
 * Each (adminId → scope-set) resolution is cached for the lifetime
 * of the request. A page that does 50 nav-filter checks pays the
 * lookup once.
 */
class PermissionService
{
    /** @var RbacRepository */
    private $repo;

    /** @var array<int, array{scopes: string[], isFullAccess: bool, roleId: int}> */
    private $resolutionCache = [];

    public function __construct(RbacRepository $repo)
    {
        $this->repo = $repo;
    }

    /**
     * The headline question. Returns true when the admin holds the
     * scope (either directly, via their role, or via a wildcard).
     */
    public function adminCan($adminId, $scope)
    {
        $adminId = (int) $adminId;
        if ($adminId <= 0) {
            return false;
        }
        $resolution = $this->resolve($adminId);
        if ($resolution['isFullAccess']) {
            return true;
        }
        $scopes = $resolution['scopes'];
        if (in_array(Scopes::WILDCARD, $scopes, true)) {
            return true;
        }
        return in_array((string) $scope, $scopes, true);
    }

    /**
     * Throwing variant — used by the controller trait and the
     * AdminRouter to enforce at dispatch time.
     *
     * @throws AccessDeniedException
     */
    public function requireScope($adminId, $scope, $attemptedAction = '')
    {
        if (!$this->adminCan($adminId, $scope)) {
            throw new AccessDeniedException(
                (string) $scope,
                (string) ($attemptedAction !== '' ? $attemptedAction : 'unknown')
            );
        }
    }

    /**
     * Surface the admin's full scope list — for the UI's "what can
     * I do?" display on the access-denied page.
     *
     * @return string[]
     */
    public function scopesFor($adminId)
    {
        $adminId = (int) $adminId;
        if ($adminId <= 0) {
            return [];
        }
        $resolution = $this->resolve($adminId);
        if ($resolution['isFullAccess']
            || in_array(Scopes::WILDCARD, $resolution['scopes'], true)) {
            return [Scopes::WILDCARD];
        }
        return $resolution['scopes'];
    }

    /**
     * Whether this admin has *any* scope — for the no-permissions
     * landing-page check.
     */
    public function adminHasAnyScope($adminId)
    {
        $adminId = (int) $adminId;
        if ($adminId <= 0) {
            return false;
        }
        $resolution = $this->resolve($adminId);
        if ($resolution['isFullAccess']) {
            return true;
        }
        return !empty($resolution['scopes']);
    }

    /**
     * Whether the system is in bootstrap mode (no assignments saved
     * yet). Surfaced on the RBAC admin page as a banner so the first
     * admin understands why everyone has full access right now.
     */
    public function isBootstrapMode()
    {
        $state = $this->repo->load();
        return empty($state['custom_roles']);
    }

    /**
     * Phase 15 — STRICT "is this admin a WHMCS Full Administrator?"
     * check, used as a hard second factor for destructive actions
     * (e.g. truncating the audit log).
     *
     * Unlike adminCan(), this returns true ONLY when the admin's WHMCS
     * role is listed in `auto_full_access_role_ids` (default [1] =
     * Full Administrators). It deliberately does NOT grant via:
     *   • bootstrap mode (empty RBAC map), nor
     *   • a custom role holding the wildcard `*`.
     * So even an admin explicitly granted PURGE_AUDIT_LOG cannot pass
     * this unless they are a genuine Full Administrator.
     */
    public function isFullAdministrator($adminId)
    {
        $adminId = (int) $adminId;
        if ($adminId <= 0) {
            return false;
        }
        $admin = $this->repo->findAdmin($adminId);
        if (!$admin || (int) $admin->disabled === 1) {
            return false;
        }
        $roleId = (int) $admin->roleid;
        $state = $this->repo->load();
        $autoFull = isset($state['auto_full_access_role_ids']) ? $state['auto_full_access_role_ids'] : [];
        return in_array($roleId, $autoFull, true);
    }

    // ─── Internals ────────────────────────────────────────────────

    /**
     * Resolve the admin's scope set + full-access flag. Memoized per
     * request keyed on adminId.
     *
     * @return array{scopes: string[], isFullAccess: bool, roleId: int}
     */
    private function resolve($adminId)
    {
        if (isset($this->resolutionCache[$adminId])) {
            return $this->resolutionCache[$adminId];
        }

        $admin = $this->repo->findAdmin($adminId);
        if (!$admin || (int) $admin->disabled === 1) {
            return $this->resolutionCache[$adminId] = [
                'scopes' => [], 'isFullAccess' => false, 'roleId' => 0,
            ];
        }
        $roleId = (int) $admin->roleid;

        $state = $this->repo->load();

        // (2) Auto-full-access role check.
        $autoFull = isset($state['auto_full_access_role_ids']) ? $state['auto_full_access_role_ids'] : [];
        if (in_array($roleId, $autoFull, true)) {
            return $this->resolutionCache[$adminId] = [
                'scopes' => [Scopes::WILDCARD], 'isFullAccess' => true, 'roleId' => $roleId,
            ];
        }

        // (3) Bootstrap mode — no assignments at all.
        $bootstrap = empty($state['custom_roles']);
        if ($bootstrap) {
            return $this->resolutionCache[$adminId] = [
                'scopes' => [Scopes::WILDCARD], 'isFullAccess' => true, 'roleId' => $roleId,
            ];
        }

        // (4) Union of mapped custom roles.
        $roleScopes = [];
        $adminScopes = [];
        
        $assignedRoleId = isset($state['assignments']['whmcs_roles'][$roleId]) ? $state['assignments']['whmcs_roles'][$roleId] : null;
        if ($assignedRoleId !== null && isset($state['custom_roles'][$assignedRoleId])) {
            $roleScopes = $state['custom_roles'][$assignedRoleId]['scopes'];
        }

        $assignedAdminId = isset($state['assignments']['whmcs_admins'][$adminId]) ? $state['assignments']['whmcs_admins'][$adminId] : null;
        if ($assignedAdminId !== null && isset($state['custom_roles'][$assignedAdminId])) {
            $adminScopes = $state['custom_roles'][$assignedAdminId]['scopes'];
        }

        $merged = array_values(array_unique(array_merge($roleScopes, $adminScopes)));

        return $this->resolutionCache[$adminId] = [
            'scopes' => $merged, 'isFullAccess' => false, 'roleId' => $roleId,
        ];
    }

    /**
     * Reset the per-request memoization. Used after a save so a
     * within-request re-check sees the new state.
     */
    public function flushCache()
    {
        $this->resolutionCache = [];
        $this->repo->flushCache();
    }
}
