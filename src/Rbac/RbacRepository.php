<?php

namespace LoyaltySystem\Rbac;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 13 — Read/write the RBAC assignments blob.
 *
 * Storage: the entire RBAC state lives as one JSON-encoded string in
 * `mod_loyalty_settings` under the key RBAC_ASSIGNMENTS. The shape is:
 *
 *   {
 *     "version": 2,
 *     "custom_roles": {
 *       "cr_1": { "name": "Marketing Team", "scopes": ["view_dashboard"] }
 *     },
 *     "assignments": {
 *       "whmcs_roles": { "3": "cr_1" },
 *       "whmcs_admins": { "12": "cr_1" }
 *     },
 *     "auto_full_access_role_ids": [1]
 *   }
 *
 * ─── Why we own the JSON parse/serialize here ─────────────────────
 *
 * Concentrating the parse/serialize boundary in one repository class
 * means every other component (PermissionService, RbacController,
 * future audit tools) sees a typed `array` payload instead of raw
 * strings. The JSON shape can evolve (we keep a `version` field for
 * forward-compat) without touching every caller.
 *
 * ─── Read-side: WHMCS admins + roles lookup ───────────────────────
 *
 * `listRoles()` and `listAdmins()` are read-only SELECTs against
 * tbladminroles and tbladmins. We NEVER write to those tables. The
 * RBAC matrix UI uses these lists to render rows and the live state
 * uses them to resolve role names for display.
 */
class RbacRepository
{
    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;

    /** @var array|null Per-request memoization of the parsed JSON. */
    private $cached = null;

    public function __construct(ConfigRepository $config, AuditLogger $audit)
    {
        $this->config = $config;
        $this->audit = $audit;
    }

    /**
     * Load the canonical RBAC state. Always returns the full shape
     * even when the stored JSON is partial or invalid.
     *
     * @return array{
     *   version: int,
     *   custom_roles: array<string, array{name: string, scopes: string[]}>,
     *   assignments: array{
     *     whmcs_roles: array<int, string>,
     *     whmcs_admins: array<int, string>
     *   },
     *   auto_full_access_role_ids: int[]
     * }
     */
    public function load()
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        $raw = (string) $this->config->getString(ConfigKeys::RBAC_ASSIGNMENTS, '');
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $this->cached = $this->normalise($decoded);
        return $this->cached;
    }

    /**
     * Persist a new RBAC state. The diff between the current and
     * the new state is captured for the audit row.
     *
     * @param array $newState
     * @param int   $actorAdminId The admin making the change.
     */
    public function save(array $newState, $actorAdminId)
    {
        $previous = $this->load();
        $clean = $this->normalise($newState);

        $diff = $this->computeDiff($previous, $clean);

        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->config->set(ConfigKeys::RBAC_ASSIGNMENTS, $encoded);

        // Bust the per-request cache so subsequent reads in the
        // same request reflect the saved state immediately.
        $this->cached = $clean;

        if (!empty($diff['custom_roles_changed']) || !empty($diff['assignments_changed'])) {
            $this->audit->record(AuditEvents::RBAC_PERMISSIONS_CHANGED, [
                'admin_id'             => (int) $actorAdminId,
                'custom_roles_changed' => $diff['custom_roles_changed'],
                'assignments_changed'  => $diff['assignments_changed'],
            ]);
        }
    }

    // ─── Read helpers for the matrix UI ───────────────────────────

    /**
     * All WHMCS admin roles, ordered by name.
     *
     * @return object[]
     */
    public function listRoles()
    {
        try {
            return Capsule::table('tbladminroles')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * All WHMCS staff admins (non-disabled), ordered by username.
     *
     * @return object[]
     */
    public function listAdmins()
    {
        try {
            return Capsule::table('tbladmins')
                ->where('disabled', 0)
                ->orderBy('username')
                ->get(['id', 'username', 'firstname', 'lastname', 'roleid'])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Single admin lookup (used by PermissionService).
     *
     * @return object|null
     */
    public function findAdmin($adminId)
    {
        try {
            return Capsule::table('tbladmins')
                ->where('id', (int) $adminId)
                ->first(['id', 'username', 'roleid', 'disabled']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Single role lookup.
     *
     * @return object|null
     */
    public function findRole($roleId)
    {
        try {
            return Capsule::table('tbladminroles')
                ->where('id', (int) $roleId)
                ->first(['id', 'name']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ─── Internals ────────────────────────────────────────────────

    /**
     * Coerce a decoded payload into the canonical shape, dropping
     * unknown scopes and non-integer subject ids. Defensive against
     * malformed JSON and old shape versions.
     */
    private function normalise(array $state)
    {
        $version = isset($state['version']) ? (int) $state['version'] : 1;
        $autoFull = isset($state['auto_full_access_role_ids']) && is_array($state['auto_full_access_role_ids'])
            ? $state['auto_full_access_role_ids']
            : [1];

        // V1 to V2 clean slate migration
        if ($version === 1) {
            return [
                'version' => 2,
                'custom_roles' => [],
                'assignments' => [
                    'whmcs_roles' => [],
                    'whmcs_admins' => []
                ],
                'auto_full_access_role_ids' => $this->cleanIntList($autoFull),
            ];
        }

        // V2 parsing
        $customRoles = isset($state['custom_roles']) && is_array($state['custom_roles']) ? $state['custom_roles'] : [];
        $assignments = isset($state['assignments']) && is_array($state['assignments']) ? $state['assignments'] : [];
        $whmcsRoles  = isset($assignments['whmcs_roles']) && is_array($assignments['whmcs_roles']) ? $assignments['whmcs_roles'] : [];
        $whmcsAdmins = isset($assignments['whmcs_admins']) && is_array($assignments['whmcs_admins']) ? $assignments['whmcs_admins'] : [];

        return [
            'version' => 2,
            'custom_roles' => $this->cleanCustomRoles($customRoles),
            'assignments' => [
                'whmcs_roles' => $this->cleanAssignmentsMap($whmcsRoles),
                'whmcs_admins' => $this->cleanAssignmentsMap($whmcsAdmins),
            ],
            'auto_full_access_role_ids' => $this->cleanIntList($autoFull),
        ];
    }

    private function cleanCustomRoles(array $map)
    {
        $out = [];
        foreach ($map as $id => $roleData) {
            if (!is_string($id) || $id === '') { continue; }
            if (!is_array($roleData)) { continue; }
            $name = isset($roleData['name']) ? trim((string) $roleData['name']) : '';
            if ($name === '') { continue; }
            
            $rawScopes = isset($roleData['scopes']) && is_array($roleData['scopes']) ? $roleData['scopes'] : [];
            $cleanScopes = [];
            foreach ($rawScopes as $s) {
                $s = (string) $s;
                if (Scopes::isKnown($s) && !in_array($s, $cleanScopes, true)) {
                    $cleanScopes[] = $s;
                }
            }
            sort($cleanScopes);
            $out[$id] = [
                'name' => $name,
                'scopes' => $cleanScopes,
            ];
        }
        return $out;
    }

    private function cleanAssignmentsMap(array $map)
    {
        $out = [];
        foreach ($map as $entityId => $customRoleId) {
            $id = (int) $entityId;
            if ($id <= 0) { continue; }
            $roleId = trim((string) $customRoleId);
            if ($roleId !== '') {
                $out[$id] = $roleId;
            }
        }
        return $out;
    }

    private function cleanIntList(array $list)
    {
        $out = [];
        foreach ($list as $v) {
            $i = (int) $v;
            if ($i > 0 && !in_array($i, $out, true)) {
                $out[] = $i;
            }
        }
        sort($out);
        return $out;
    }

    /**
     * Produce a structured diff between the previous and new state,
     * for the audit row. We only surface CHANGED subjects (added or
     * removed entirely) — small per-scope diffs would explode the
     * audit context budget.
     */
    private function computeDiff(array $prev, array $next)
    {
        // For audit trail, we just log how many things changed in V2. 
        // We can do deep diffing if needed, but for now simple arrays work.
        $rolesChanged = array_keys(array_diff_key($prev['custom_roles'] ?? [], $next['custom_roles'] ?? []) + array_diff_key($next['custom_roles'] ?? [], $prev['custom_roles'] ?? []));
        $adminsChanged = array_keys(array_diff_assoc($prev['assignments']['whmcs_admins'] ?? [], $next['assignments']['whmcs_admins'] ?? []) + array_diff_assoc($next['assignments']['whmcs_admins'] ?? [], $prev['assignments']['whmcs_admins'] ?? []));
        
        return [
            'custom_roles_changed' => $rolesChanged,
            'assignments_changed'  => $adminsChanged,
        ];
    }

    /**
     * Safely delete a custom role and cascade the deletion to any
     * orphaned assignments (whmcs_roles or whmcs_admins).
     *
     * @param string $roleId
     * @param int $actorAdminId
     * @return bool True if a role was deleted
     */
    public function deleteCustomRole($roleId, $actorAdminId)
    {
        $state = $this->load();
        
        if (!isset($state['custom_roles'][$roleId])) {
            return false;
        }

        unset($state['custom_roles'][$roleId]);

        // Cascade cleanup: remove any pointers to this deleted role
        if (isset($state['assignments']['whmcs_roles'])) {
            foreach ($state['assignments']['whmcs_roles'] as $rId => $cId) {
                if ($cId === $roleId) {
                    unset($state['assignments']['whmcs_roles'][$rId]);
                }
            }
        }
        if (isset($state['assignments']['whmcs_admins'])) {
            foreach ($state['assignments']['whmcs_admins'] as $aId => $cId) {
                if ($cId === $roleId) {
                    unset($state['assignments']['whmcs_admins'][$aId]);
                }
            }
        }

        $this->save($state, $actorAdminId);
        return true;
    }

    /**
     * Explicit cache flush — used by the controller after a save so
     * the immediate redirect-to-self reads the new state.
     */
    public function flushCache()
    {
        $this->cached = null;
    }
}
