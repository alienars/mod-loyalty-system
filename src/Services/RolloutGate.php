<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use WHMCS\Database\Capsule;

/**
 * Phase 11.2 — Production Rollout Gatekeeper.
 *
 * Single source of truth for "is the Loyalty System active for this
 * client / for this request?" Every UI hook, business hook, cron
 * iterator, and client-area controller asks ONE question of this
 * service before doing any work. That keeps gating off business logic
 * (no scattered `if` statements) and gives the admin a single dial
 * to control the live rollout state.
 *
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  ROLLOUT MODES                                                   ║
 * ║                                                                  ║
 * ║    disabled         Module is dormant for every client. No UI,   ║
 * ║                     no hooks fire side-effects, no cron loyalty  ║
 * ║                     work. Default for fresh installs.            ║
 * ║                                                                  ║
 * ║    specific_clients Only clients whose ids are listed in         ║
 * ║                     rollout_client_ids see loyalty features.     ║
 * ║                     Used for internal testing with 1–5 accounts. ║
 * ║                                                                  ║
 * ║    client_groups    Only clients belonging to a WHMCS Client     ║
 * ║                     Group listed in rollout_group_ids see        ║
 * ║                     loyalty features. Manage membership via the  ║
 * ║                     native WHMCS Client Groups UI.               ║
 * ║                                                                  ║
 * ║    global           Every client sees loyalty features. GA.      ║
 * ║                                                                  ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * ─── Performance ──────────────────────────────────────────────────
 *
 * Each gate decision boils down to one in-memory hash lookup after
 * the first call in a request. Three per-request caches:
 *
 *   $mode          Settings read ONCE per request.
 *   $clientIdSet   Parsed from CSV ONCE per request.
 *   $groupIdSet    Parsed from CSV ONCE per request.
 *   $decisionCache clientId → bool, populated lazily.
 *
 * For client-group mode, a single `value('groupid')` lookup per
 * unique client per request hits tblclients; cached in
 * $clientGroupLookup so subsequent checks for the same client
 * are pure-memory.
 *
 * At 50k clients in a cron iterator the gate adds ~50ms of overhead
 * — invisible against the SQL the cron does for its real work.
 *
 * ─── Public surface ──────────────────────────────────────────────
 *
 *   isEnabledForClient(int $clientId): bool
 *   isEnabledGlobally(): bool
 *   activeScopeSummary(): array   // for the admin status banner
 *   mode(): string                 // for the admin form preselect
 *
 * That's it. Adding anything else means we're letting gating leak
 * into business logic; reject the change instead.
 */
class RolloutGate
{
    /** @var ConfigRepository */
    private $config;

    // ─── Per-request caches ───────────────────────────────────────
    /** @var string|null */
    private $mode = null;
    /** @var array<int,bool>|null */
    private $clientIdSet = null;
    /** @var array<int,bool>|null */
    private $groupIdSet = null;
    /** @var array<int,bool> */
    private $decisionCache = [];
    /** @var array<int,int|null> clientId → groupid|null */
    private $clientGroupLookup = [];

    public function __construct(ConfigRepository $config)
    {
        $this->config = $config;
    }

    // ─── Primary gate calls ───────────────────────────────────────

    /**
     * Should the loyalty system be active for this specific client?
     *
     * Safe to call with $clientId == 0 — returns false for guest /
     * unknown identities so guest hooks naturally skip.
     */
    public function isEnabledForClient($clientId)
    {
        $clientId = (int) $clientId;
        if ($clientId <= 0) {
            return false;
        }
        if (isset($this->decisionCache[$clientId])) {
            return $this->decisionCache[$clientId];
        }

        $mode = $this->loadMode();
        switch ($mode) {
            case ConfigKeys::ROLLOUT_MODE_GLOBAL:
                $result = true;
                break;

            case ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS:
                $result = isset($this->loadClientIdSet()[$clientId]);
                break;

            case ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS:
                $result = $this->clientIsInActiveGroup($clientId);
                break;

            case ConfigKeys::ROLLOUT_MODE_DISABLED:
            default:
                $result = false;
                break;
        }

        $this->decisionCache[$clientId] = $result;
        return $result;
    }

    /**
     * Should ANY loyalty work happen at all this request?
     *
     * Used by entry points that don't have a clientId (cron master
     * dispatcher, guest cart hooks). Returns false ONLY when the mode
     * is 'disabled' — in every other mode SOME client is in scope,
     * so the per-client gate downstream decides what runs.
     */
    public function isEnabledGlobally()
    {
        return $this->loadMode() !== ConfigKeys::ROLLOUT_MODE_DISABLED;
    }

    /**
     * The active mode, for admin UI preselection.
     */
    public function mode()
    {
        return $this->loadMode();
    }

    // ─── Admin status helpers ─────────────────────────────────────

    /**
     * Structured summary for the admin Rollout-tab status banner.
     *
     * @return array{
     *   mode: string,
     *   client_count: int,
     *   group_count: int,
     *   sample_client_ids: int[],   // first 5 ids — for the banner preview
     *   group_names: array<int,string>
     * }
     */
    public function activeScopeSummary()
    {
        $mode = $this->loadMode();
        $clientIds = array_keys($this->loadClientIdSet());
        $groupIds  = array_keys($this->loadGroupIdSet());

        $groupNames = [];
        if (!empty($groupIds)) {
            try {
                $rows = Capsule::table('tblclientgroups')
                    ->whereIn('id', $groupIds)
                    ->get(['id', 'groupname']);
                foreach ($rows as $r) {
                    $groupNames[(int) $r->id] = (string) $r->groupname;
                }
            } catch (\Throwable $e) {
                // tblclientgroups missing on minimal WHMCS test installs.
                // Skip; the admin banner will just show ids.
            }
        }

        return [
            'mode'              => $mode,
            'client_count'      => count($clientIds),
            'group_count'       => count($groupIds),
            'sample_client_ids' => array_slice($clientIds, 0, 5),
            'group_names'       => $groupNames,
        ];
    }

    // ─── Internal loaders ─────────────────────────────────────────

    private function loadMode()
    {
        if ($this->mode !== null) {
            return $this->mode;
        }
        $raw = (string) $this->config->getString(ConfigKeys::ROLLOUT_MODE, ConfigKeys::ROLLOUT_MODE_DISABLED);
        $allowed = [
            ConfigKeys::ROLLOUT_MODE_DISABLED,
            ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS,
            ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS,
            ConfigKeys::ROLLOUT_MODE_GLOBAL,
        ];
        // Unknown / corrupt value fails CLOSED (disabled). Better a
        // briefly-dormant module than an accidentally-global one.
        $this->mode = in_array($raw, $allowed, true) ? $raw : ConfigKeys::ROLLOUT_MODE_DISABLED;
        return $this->mode;
    }

    /**
     * @return array<int,bool>
     */
    private function loadClientIdSet()
    {
        if ($this->clientIdSet !== null) {
            return $this->clientIdSet;
        }
        $this->clientIdSet = $this->parseCsvAsIdSet(
            (string) $this->config->getString(ConfigKeys::ROLLOUT_CLIENT_IDS, '')
        );
        return $this->clientIdSet;
    }

    /**
     * @return array<int,bool>
     */
    private function loadGroupIdSet()
    {
        if ($this->groupIdSet !== null) {
            return $this->groupIdSet;
        }
        $this->groupIdSet = $this->parseCsvAsIdSet(
            (string) $this->config->getString(ConfigKeys::ROLLOUT_GROUP_IDS, '')
        );
        return $this->groupIdSet;
    }

    /**
     * Resolve a client to their tblclients.groupid once per request,
     * then test membership against the active group set.
     */
    private function clientIsInActiveGroup($clientId)
    {
        $groupSet = $this->loadGroupIdSet();
        if (empty($groupSet)) {
            return false;
        }

        if (!array_key_exists($clientId, $this->clientGroupLookup)) {
            $groupId = null;
            try {
                $val = Capsule::table('tblclients')->where('id', $clientId)->value('groupid');
                $groupId = $val !== null ? (int) $val : null;
            } catch (\Throwable $e) {
                $groupId = null;
            }
            $this->clientGroupLookup[$clientId] = $groupId;
        }

        $groupId = $this->clientGroupLookup[$clientId];
        if ($groupId === null || $groupId <= 0) {
            return false;
        }
        return isset($groupSet[$groupId]);
    }

    /**
     * Turn a CSV / whitespace / newline-separated string of integer ids
     * into a hash set for O(1) membership tests. Non-numeric tokens and
     * non-positive ids are dropped silently — the admin form already
     * normalises, but a corrupt DB row should never throw.
     *
     * @return array<int,bool>
     */
    private function parseCsvAsIdSet($raw)
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $tokens = preg_split('/[\s,;]+/', $raw);
        $out = [];
        foreach ($tokens as $t) {
            $t = trim($t);
            if ($t === '') { continue; }
            if (!ctype_digit($t)) { continue; }
            $id = (int) $t;
            if ($id > 0) {
                $out[$id] = true;
            }
        }
        return $out;
    }

    /**
     * Phase 11.2 — explicit cache reset for test harnesses + the
     * SettingsController's "save → re-render" path so the banner
     * reflects the saved state inside the same request.
     */
    public function flushCache()
    {
        $this->mode = null;
        $this->clientIdSet = null;
        $this->groupIdSet = null;
        $this->decisionCache = [];
        $this->clientGroupLookup = [];
    }
}
