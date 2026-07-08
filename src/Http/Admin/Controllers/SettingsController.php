<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Notifications\GenericHttpSmsDriver;
use LoyaltySystem\Notifications\GenericUrlSmsDriver;
use LoyaltySystem\Notifications\SendPostSmsDriver;
use LoyaltySystem\Rbac\AccessDeniedException;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Services\RoundingService;
use WHMCS\Database\Capsule;

class SettingsController extends BaseController
{
    use RequiresPermission;

    /**
     * Phase 13 — The router enforces VIEW_SETTINGS for any access
     * to this controller (GET or POST). Per-tab save permissions
     * (manage_settings / manage_rollout / manage_logging) are
     * enforced inside the POST handler via `enforceTabPermission()`
     * because the same `index()` method serves all tabs.
     */
    protected $requiredScope = Scopes::VIEW_SETTINGS;

    /**
     * Per-method scope override. Sending a real SMS is a write-level,
     * externally-visible side effect, so the test endpoint requires the
     * same scope as saving settings — not the read-only VIEW_SETTINGS
     * that gates the rest of this controller. The AdminRouter enforces
     * this BEFORE doSendTestSms() runs.
     */
    protected function methodScope($method)
    {
        if ($method === 'doSendTestSms') {
            return Scopes::MANAGE_SETTINGS;
        }
        return null;
    }
    /**
     * Phase 10.9 — Tab-aware boolean coercion map.
     *
     * Each settings tab only renders its OWN fields, so a save POST from
     * (say) the Earn tab carries no input for `keep_data_on_uninstall`.
     * The pre-10.9 code coerced EVERY boolean key to '0' on every save,
     * which silently flipped checkboxes on tabs the admin wasn't even
     * editing — `Keep data on uninstall` reverted to off whenever any
     * other tab was saved.
     *
     * Fix: only coerce booleans that are visible on the tab being saved.
     * Each entry must mirror exactly the checkboxes rendered in
     * `resources/views/admin/settings.phtml` for that tab — keep them in
     * sync when adding/removing toggles.
     */
    const TAB_BOOLEAN_MAP = [
        'rollout' => [],
        'logging' => [
            ConfigKeys::AUDIT_LOG_ENABLED,
            // Phase 15 — Debug Mode moved here from the General tab. It
            // now drives the two-tier logger (DEBUG-tier events fire only
            // when this is on).
            ConfigKeys::DEBUG_MODE,
        ],
        'general' => [
            ConfigKeys::KEEP_DATA_ON_UNINSTALL,
            ConfigKeys::CLIENT_UI_ENABLED,
            ConfigKeys::SHOW_ACTIVE_CREDITS,
        ],
        'earn' => [
            // Phase 15 — EARN_ENABLED removed; earning respects rollout state.
            ConfigKeys::POINTS_NEVER_EXPIRE,
        ],
        'discount-codes' => [],
        'tier-eval'      => [],
        'cron-jobs'      => [
            ConfigKeys::CRON_ENABLED,
        ],
        'notifications'  => [
            ConfigKeys::NOTIFY_EMAIL_ENABLED,
            ConfigKeys::NOTIFY_SMS_ENABLED,
            ConfigKeys::NOTIFY_ACTIVE_CLIENTS_ONLY,
            ConfigKeys::NOTIFY_EVENT_TIER_PROMOTED,
            ConfigKeys::NOTIFY_EVENT_DOWNGRADE_WARNING,
            ConfigKeys::NOTIFY_EVENT_EXPIRING_SOON,
            ConfigKeys::NOTIFY_EVENT_DISCOUNT_CODE_ISSUED,
            // SMS column of the per-event matrix.
            ConfigKeys::NOTIFY_SMS_EVENT_TIER_PROMOTED,
            ConfigKeys::NOTIFY_SMS_EVENT_DOWNGRADE_WARNING,
            ConfigKeys::NOTIFY_SMS_EVENT_EXPIRING_SOON,
            ConfigKeys::NOTIFY_SMS_EVENT_DISCOUNT_CODE_ISSUED,
        ],
        'sms' => [],
    ];

    /**
     * Phase 10.9 — Tab-aware multi-select coercion map.
     *
     * Same bug shape as TAB_BOOLEAN_MAP: zero-selection multi-selects
     * don't POST anything, so "clear all" must only be applied on the
     * tab that actually owns the field.
     */
    const TAB_ID_LIST_MAP = [
        'rollout'        => [],
        'logging'        => [],
        'general'        => [],
        'earn'           => [],
        'discount-codes' => [
            ConfigKeys::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS,
        ],
        'tier-eval'      => [],
        'cron-jobs'      => [],
        'notifications'  => [],
        'sms'            => [],
    ];

    /** Whitelist of tab slugs accepted by the save() coercion path. */
    const ALLOWED_TABS = ['rollout', 'general', 'earn', 'discount-codes', 'tier-eval', 'cron-jobs', 'notifications', 'sms', 'logging'];

    public function index()
    {
        if ($this->isPost()) {
            // Read the active tab BEFORE the try block so it's always
            // defined when any catch fires.
            $tabForCheck = (string) $this->input('tab', 'general');
            try {
                $this->verifyCsrf();
                // Phase 13 — Enforce tab-specific save scope.
                // GET access is already gated by the router to
                // VIEW_SETTINGS. POST saves require the right
                // write-scope for the tab being modified.
                $this->enforceTabPermission($tabForCheck);
                $this->save();
                $this->setFlash('success', $this->t('settings_saved'));
            } catch (AccessDeniedException $e) {
                $this->setFlash('error', $this->t('rbac_settings_tab_denied', [
                    'tab' => $tabForCheck,
                    'scope' => $e->getRequiredScope(),
                ]));
            } catch (\Throwable $e) {
                $this->setFlash('error', $this->t('settings_save_failed', ['error' => $e->getMessage()]));
            }

            $this->redirect('settings', ['tab' => $tabForCheck]);
        }

        $tab = $this->input('tab', 'rollout');
        $allowedTabs = self::ALLOWED_TABS;
        if (!in_array($tab, $allowedTabs, true)) {
            $tab = 'rollout';
        }

        $this->render('settings', [
            'values'                  => array_merge(ConfigKeys::defaults(), $this->config->all()),
            'tab'                     => $tab,
            'tabs'                    => [
                // Phase 11.2 — Rollout tab is FIRST and primary. Admin
                // lands on it after activation so they consciously
                // stage the rollout before doing anything else.
                'rollout'        => $this->t('settings_tab_rollout'),
                'general'        => $this->t('settings_tab_general'),
                'earn'           => $this->t('settings_tab_earn'),
                'discount-codes' => $this->t('settings_tab_codes'),
                'tier-eval'      => $this->t('settings_tab_tier_eval'),
                'cron-jobs'      => $this->t('settings_tab_cron_jobs'),
                'notifications'  => $this->t('settings_tab_notifications'),
                'sms'            => $this->t('settings_tab_sms'),
                'logging'        => $this->t('settings_tab_logging'),
            ],
            // Phase 9.1: structured catalog for the eligible-products select2.
            'eligibleProductsCatalog' => $this->eligibleProductsCatalog(),
            'eligibleProductsSelected' => $this->config->getIdList(ConfigKeys::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS, []),
            // Phase 11.2 — Rollout tab payload.
            'rolloutMode'             => $this->config->getString(ConfigKeys::ROLLOUT_MODE, ConfigKeys::ROLLOUT_MODE_DISABLED),
            'rolloutClientIdsCsv'     => $this->config->getString(ConfigKeys::ROLLOUT_CLIENT_IDS, ''),
            'rolloutGroupIdsCsv'      => $this->config->getString(ConfigKeys::ROLLOUT_GROUP_IDS, ''),
            'rolloutSelectedGroupIds' => $this->parseCsvIds($this->config->getString(ConfigKeys::ROLLOUT_GROUP_IDS, '')),
            'clientGroupCatalog'      => $this->clientGroupCatalog(),
            'rolloutScopeSummary'     => $this->buildRolloutSummary(),
            // Phase 11.3 — Logging tab payload.
            'auditLogSummary'         => $this->buildAuditLogSummary(),
            // Phase 15 — Base-currency dropdown source (General tab). Maps
            // tblcurrencies.id => "CODE (symbol)" so the admin picks by
            // name instead of guessing the numeric id.
            'currencies'              => $this->currencyCatalog(),
            // Tier-eval tab — calculation model + USD-rate source selectors
            // and the read-only preview/compare endpoint URL.
            'tierCalcModelOptions'    => ConfigKeys::tierCalcModelOptions(),
            'usdRateSourceOptions'    => ConfigKeys::usdRateSourceOptions(),
            'ratePreviewUrl'          => $this->moduleUrl('settings', ['do' => 'preview-rates']),
        ]);
    }

    /**
     * Phase 15 — Installed WHMCS currencies for the Base-currency select.
     *
     * @return array<int,string>  id => "USD ($)"
     */
    private function currencyCatalog()
    {
        try {
            $rows = Capsule::table('tblcurrencies')
                ->orderBy('code')
                ->get(['id', 'code', 'prefix', 'suffix']);
            $out = [];
            foreach ($rows as $r) {
                $symbol = trim((string) (($r->prefix !== '' && $r->prefix !== null) ? $r->prefix : $r->suffix));
                $label  = (string) $r->code;
                if ($symbol !== '') {
                    $label .= ' (' . $symbol . ')';
                }
                $out[(int) $r->id] = $label;
            }
            return $out;
        } catch (\Throwable $e) {
            // tblcurrencies unreadable (minimal/test install) → caller
            // falls back to the manual numeric input.
            return [];
        }
    }

    /**
     * Phase 11.3 — Lightweight stats panel for the Logging settings tab.
     * Same shape the Audit Log page uses but without the per-page detail.
     */
    private function buildAuditLogSummary()
    {
        try {
            /** @var \LoyaltySystem\Repositories\AuditLogRepository $repo */
            $repo = \LoyaltySystem\Bootstrap\ServiceContainer::resolve(\LoyaltySystem\Repositories\AuditLogRepository::class);
            return $repo->summary();
        } catch (\Throwable $e) {
            return [
                'total' => 0,
                'by_severity' => ['info' => 0, 'warning' => 0, 'error' => 0],
                'oldest' => null,
                'newest' => null,
            ];
        }
    }

    /**
     * Phase 11.2 — Pull the live status banner data straight from the
     * RolloutGate so admin's "what's currently live" view is always
     * consistent with what the gate is enforcing in the same request.
     */
    private function buildRolloutSummary()
    {
        try {
            /** @var \LoyaltySystem\Services\RolloutGate $gate */
            $gate = \LoyaltySystem\Bootstrap\ServiceContainer::resolve(\LoyaltySystem\Services\RolloutGate::class);
            // Force a re-read in case the admin just saved — flush
            // mid-request so the banner reflects the saved state.
            $gate->flushCache();
            $summary = $gate->activeScopeSummary();

            // For the client_groups mode, count how many clients are
            // actually in the selected groups so the banner can say
            // "active for 12 clients across 2 groups" instead of just
            // "2 groups".
            $clientCountInGroups = 0;
            if ($summary['mode'] === ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS && !empty($summary['group_names'])) {
                try {
                    $clientCountInGroups = (int) Capsule::table('tblclients')
                        ->whereIn('groupid', array_keys($summary['group_names']))
                        ->count();
                } catch (\Throwable $e) {
                    $clientCountInGroups = 0;
                }
            }
            $summary['client_count_in_groups'] = $clientCountInGroups;

            // For Global mode, count all WHMCS clients so the banner
            // can quote a real number.
            $totalActiveClients = 0;
            if ($summary['mode'] === ConfigKeys::ROLLOUT_MODE_GLOBAL) {
                try {
                    $totalActiveClients = (int) Capsule::table('tblclients')->count();
                } catch (\Throwable $e) {
                    $totalActiveClients = 0;
                }
            }
            $summary['total_clients'] = $totalActiveClients;

            return $summary;
        } catch (\Throwable $e) {
            return [
                'mode' => ConfigKeys::ROLLOUT_MODE_DISABLED,
                'client_count' => 0,
                'group_count' => 0,
                'sample_client_ids' => [],
                'group_names' => [],
                'client_count_in_groups' => 0,
                'total_clients' => 0,
            ];
        }
    }

    /**
     * Phase 11.2 — Build a {id, name, member_count} list of WHMCS
     * client groups for the Rollout-tab multi-select. Degrades
     * gracefully when tblclientgroups is absent (minimal test installs).
     *
     * @return array<int,array{id:int,name:string,member_count:int}>
     */
    private function clientGroupCatalog()
    {
        try {
            $rows = Capsule::table('tblclientgroups')
                ->orderBy('groupname')
                ->get(['id', 'groupname']);
            $out = [];
            foreach ($rows as $r) {
                $id = (int) $r->id;
                $count = 0;
                try {
                    $count = (int) Capsule::table('tblclients')->where('groupid', $id)->count();
                } catch (\Throwable $e) {
                    $count = 0;
                }
                $out[] = [
                    'id' => $id,
                    'name' => (string) $r->groupname,
                    'member_count' => $count,
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Phase 11.2 — CSV → int[] helper shared between the rollout
     * tab's preselect computation and the save-path sanitisation.
     *
     * @return int[]
     */
    private function parseCsvIds($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }
        $tokens = preg_split('/[\s,;]+/', $raw);
        $out = [];
        foreach ($tokens as $t) {
            $t = trim($t);
            if ($t === '' || !ctype_digit($t)) { continue; }
            $id = (int) $t;
            if ($id > 0 && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }
        return $out;
    }

    private function save()
    {
        // Phase 10.9 — read & whitelist the active tab BEFORE coercion. A
        // missing/unknown tab is treated as a no-op for the coercion step
        // (we still persist whatever fields DID post) so a malformed
        // request can never zero unrelated tabs' booleans.
        $activeTab = isset($_POST['tab']) ? (string) $_POST['tab'] : '';
        if (!in_array($activeTab, self::ALLOWED_TABS, true)) {
            $activeTab = null;
        }
        $tabBooleans = $activeTab !== null
            ? (self::TAB_BOOLEAN_MAP[$activeTab] ?? [])
            : [];
        $tabIdLists  = $activeTab !== null
            ? (self::TAB_ID_LIST_MAP[$activeTab] ?? [])
            : [];

        $payload = [];
        foreach (ConfigKeys::allKeys() as $key) {
            if (!array_key_exists($key, $_POST)) {
                continue;
            }
            $value = $_POST[$key];

            // Phase 9.1: multi-select fields arrive as PHP arrays.
            // Convert positive-int IDs → comma-separated string for storage.
            if (is_array($value) && in_array($key, $tabIdLists, true)) {
                $clean = [];
                foreach ($value as $raw) {
                    $id = (int) $raw;
                    if ($id > 0 && !isset($clean[$id])) {
                        $clean[$id] = $id;
                    }
                }
                // Strip hidden products / hidden-group products before persisting
                // (defence in depth — UI already hides them, but guards against
                // crafted requests or products hidden after the form was opened).
                if ($key === ConfigKeys::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS && !empty($clean)) {
                    try {
                        $visibleIds = Capsule::table('tblproducts AS p')
                            ->leftJoin('tblproductgroups AS g', 'g.id', '=', 'p.gid')
                            ->whereIn('p.id', array_keys($clean))
                            ->where('p.hidden', 0)
                            ->where(function ($q) {
                                $q->whereNull('g.hidden')->orWhere('g.hidden', 0);
                            })
                            ->pluck('p.id')
                            ->all();
                        $clean = array_fill_keys(array_map('intval', $visibleIds), true);
                    } catch (\Throwable $e) {
                        // On DB error keep the already-sanitised list as-is.
                    }
                }
                $payload[$key] = implode(',', array_keys($clean));
                continue;
            }

            $payload[$key] = is_string($value) ? trim($value) : $value;
        }

        // Phase 10.9 — Unchecked checkboxes don't POST anything, so the
        // missing-key case must coerce to '0' — BUT ONLY for booleans
        // that live on the tab being saved. Previously this loop ran
        // over every boolean key in the module, silently zeroing
        // toggles on OTHER tabs whenever any tab was saved.
        foreach ($tabBooleans as $key) {
            if (!array_key_exists($key, $payload)) {
                $payload[$key] = '0';
            }
        }

        // Phase 10.9 — Same tab-scoping rule for multi-selects. A
        // zero-selection multi-select must only clear if its tab is
        // being saved; otherwise the missing key means "this tab
        // didn't render that field", not "the admin emptied it".
        foreach ($tabIdLists as $key) {
            if (!array_key_exists($key, $payload)) {
                $payload[$key] = '';
            }
        }

        // Validate JSON-typed fields so a malformed paste doesn't poison runtime.
        // DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS no longer uses JSON — only SMS_HEADERS does.
        $jsonKeys = [
            ConfigKeys::SMS_HEADERS,
        ];
        foreach ($jsonKeys as $jk) {
            if (isset($payload[$jk]) && $payload[$jk] !== '') {
                $decoded = json_decode($payload[$jk], true);
                if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                    throw new \InvalidArgumentException("Field '{$jk}' must be valid JSON (" . json_last_error_msg() . ').');
                }
            }
        }

        // Phase 11.2 — Rollout tab is treated separately from the
        // generic per-tab coercion: the mode itself drives which
        // sub-fields are even meaningful. The save flow:
        //   1. Accept the posted mode (whitelist; fall closed to
        //      'disabled' on any malformed value).
        //   2. Normalise the CSV inputs to deduplicated int lists.
        //   3. Clear sub-fields that don't apply to the chosen mode
        //      so a future mode-switch can't bring back stale data.
        if ($activeTab === 'rollout') {
            $this->sanitiseRolloutPayload($payload);
        }

        // Phase 11.3 — Clamp the audit-log retention input on save so
        // a hand-edit of the form (e.g. via DevTools) can never set a
        // 0-day window that would purge everything on the next cron.
        if ($activeTab === 'logging' && isset($payload[ConfigKeys::AUDIT_LOG_RETENTION_DAYS])) {
            $days = (int) $payload[ConfigKeys::AUDIT_LOG_RETENTION_DAYS];
            if ($days < 7)    { $days = 7; }
            if ($days > 3650) { $days = 3650; }
            $payload[ConfigKeys::AUDIT_LOG_RETENTION_DAYS] = (string) $days;
        }

        // Clamp the hysteresis dead-band on save so a hand-edited request can
        // never set a negative band or one so wide it freezes thresholds.
        if ($activeTab === 'tier-eval' && isset($payload[ConfigKeys::TIER_THRESHOLD_HYSTERESIS_PERCENT])) {
            $pct = (float) $payload[ConfigKeys::TIER_THRESHOLD_HYSTERESIS_PERCENT];
            if ($pct < 0)  { $pct = 0; }
            if ($pct > 50) { $pct = 50; }
            $payload[ConfigKeys::TIER_THRESHOLD_HYSTERESIS_PERCENT] = (string) $pct;
        }

        // Whitelist the calculation model + USD-rate source on save so a
        // crafted request can never persist an unknown model or inject an
        // arbitrary `source=` value. Fall back to the safe defaults.
        if ($activeTab === 'tier-eval' && isset($payload[ConfigKeys::TIER_CALC_MODEL])) {
            $model = (string) $payload[ConfigKeys::TIER_CALC_MODEL];
            if (!array_key_exists($model, ConfigKeys::tierCalcModelOptions())) {
                $model = ConfigKeys::TIER_CALC_MODEL_SMART;
            }
            $payload[ConfigKeys::TIER_CALC_MODEL] = $model;
        }
        if ($activeTab === 'tier-eval' && isset($payload[ConfigKeys::USD_RATE_SOURCE])) {
            $src = strtolower(trim((string) $payload[ConfigKeys::USD_RATE_SOURCE]));
            if (!array_key_exists($src, ConfigKeys::usdRateSourceOptions())) {
                $src = 'ma30';
            }
            $payload[ConfigKeys::USD_RATE_SOURCE] = $src;
        }

        $this->config->setMany($payload);
    }

    /**
     * Phase 11.2 — Validate + normalise the Rollout tab's payload in
     * place. See save() for the rationale.
     */
    private function sanitiseRolloutPayload(array &$payload)
    {
        $mode = isset($payload[ConfigKeys::ROLLOUT_MODE])
            ? (string) $payload[ConfigKeys::ROLLOUT_MODE]
            : ConfigKeys::ROLLOUT_MODE_DISABLED;

        $allowed = [
            ConfigKeys::ROLLOUT_MODE_DISABLED,
            ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS,
            ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS,
            ConfigKeys::ROLLOUT_MODE_GLOBAL,
        ];
        if (!in_array($mode, $allowed, true)) {
            // Refuse-to-misconfigure: an unknown mode value is never
            // silently accepted. The default is the safest possible
            // state (dormant).
            $mode = ConfigKeys::ROLLOUT_MODE_DISABLED;
        }
        $payload[ConfigKeys::ROLLOUT_MODE] = $mode;

        $clientIds = $this->parseCsvIds($payload[ConfigKeys::ROLLOUT_CLIENT_IDS] ?? '');
        $groupIds = [];
        if (isset($_POST[ConfigKeys::ROLLOUT_GROUP_IDS])) {
            // Comes in as a multi-select array OR a CSV string — handle both.
            $raw = $_POST[ConfigKeys::ROLLOUT_GROUP_IDS];
            if (is_array($raw)) {
                foreach ($raw as $rawId) {
                    $id = (int) $rawId;
                    if ($id > 0 && !in_array($id, $groupIds, true)) {
                        $groupIds[] = $id;
                    }
                }
            } else {
                $groupIds = $this->parseCsvIds((string) $raw);
            }
        }

        // Mode-specific cleanup. Sub-fields outside the chosen mode
        // are wiped so the next mode-switch starts from a clean slate
        // — admin can't trip themselves later by toggling back into
        // a mode whose stale CSV they'd forgotten about.
        switch ($mode) {
            case ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS:
                $payload[ConfigKeys::ROLLOUT_CLIENT_IDS] = implode(',', $clientIds);
                $payload[ConfigKeys::ROLLOUT_GROUP_IDS]  = '';
                break;

            case ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS:
                $payload[ConfigKeys::ROLLOUT_CLIENT_IDS] = '';
                $payload[ConfigKeys::ROLLOUT_GROUP_IDS]  = implode(',', $groupIds);
                break;

            case ConfigKeys::ROLLOUT_MODE_GLOBAL:
            case ConfigKeys::ROLLOUT_MODE_DISABLED:
            default:
                $payload[ConfigKeys::ROLLOUT_CLIENT_IDS] = '';
                $payload[ConfigKeys::ROLLOUT_GROUP_IDS]  = '';
                break;
        }
    }

    /**
     * Phase 9.1: build a {productGroupName => Product[]} structure for the
     * eligible-products select2 in the Discount Codes settings tab.
     *
     * Reads tblproducts JOIN tblproductgroups, ordered by group order then
     * product order. Returns empty array if the catalog is unavailable
     * (e.g. fresh WHMCS install) — the view degrades gracefully.
     *
     * @return array<string, object[]>
     */
    private function eligibleProductsCatalog()
    {
        try {
            $rows = Capsule::table('tblproducts AS p')
                ->leftJoin('tblproductgroups AS g', 'g.id', '=', 'p.gid')
                ->select(
                    'p.id',
                    'p.name',
                    'p.hidden',
                    'g.id AS group_id',
                    'g.name AS group_name'
                )
                // Strictly exclude hidden products and products in hidden groups —
                // they must never be offered as eligible discount-code targets.
                ->where('p.hidden', 0)
                ->where(function ($q) {
                    $q->whereNull('g.hidden')->orWhere('g.hidden', 0);
                })
                ->orderBy('g.order')
                ->orderBy('g.name')
                ->orderBy('p.order')
                ->orderBy('p.name')
                ->get();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        $ungroupedLabel = $this->t('groups_items_ungrouped');
        foreach ($rows as $r) {
            $groupName = (string) ($r->group_name ?: $ungroupedLabel);
            if (!isset($grouped[$groupName])) {
                $grouped[$groupName] = [];
            }
            $grouped[$groupName][] = (object) [
                'id'     => (int) $r->id,
                'name'   => (string) $r->name,
                'hidden' => (int) ($r->hidden ?? 0) === 1,
            ];
        }
        return $grouped;
    }

    /**
     * Phase 13 — Enforce the tab-specific save scope on POST.
     *
     * Different tabs need different scopes because their settings
     * have different blast radii:
     *
     *   rollout → MANAGE_ROLLOUT  (largest blast radius — changing
     *                              rollout mode exposes/hides the
     *                              entire module to customers)
     *   logging → MANAGE_LOGGING  (forensic-impact — disabling
     *                              audit logging removes visibility)
     *   other   → MANAGE_SETTINGS (standard settings write)
     *
     * Throws AccessDeniedException on denial; the controller's POST
     * try/catch translates it to a flash error and redirect. An
     * audit row is written here so denied attempts are visible in
     * the Phase 11.3 audit log.
     */
    private function enforceTabPermission($tab)
    {
        $scope = $this->scopeForTab($tab);
        $adminId = isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0;

        try {
            /** @var PermissionService $permissions */
            $permissions = ServiceContainer::resolve(PermissionService::class);
        } catch (\Throwable $e) {
            // DI not available → fail closed.
            throw new AccessDeniedException($scope, 'settings.save.' . $tab);
        }

        if ($permissions->adminCan($adminId, $scope)) {
            return;
        }

        // Audit the denial before throwing.
        try {
            /** @var AuditLogger $audit */
            $audit = ServiceContainer::resolve(AuditLogger::class);
            $audit->record(AuditEvents::RBAC_ACCESS_DENIED, [
                'severity'         => 'warning',
                'admin_id'         => $adminId,
                'attempted_action' => 'settings.save.' . $tab,
                'required_scope'   => $scope,
            ]);
        } catch (\Throwable $e) { /* audit failure must not block the deny */ }

        throw new AccessDeniedException($scope, 'settings.save.' . $tab);
    }

    private function scopeForTab($tab)
    {
        if ($tab === 'rollout')   { return Scopes::MANAGE_ROLLOUT; }
        if ($tab === 'logging')   { return Scopes::MANAGE_LOGGING; }
        if ($tab === 'cron-jobs') { return Scopes::MANAGE_SETTINGS; }
        return Scopes::MANAGE_SETTINGS;
    }

    // ─── Rate preview & model comparison (read-only) ─────────────────────

    /**
     * Read-only JSON endpoint powering the tier-eval "Preview & Compare"
     * panel. Routed as ?action=settings&do=preview-rates.
     *
     * Returns:
     *   - the live rate each selectable source currently reports (so the
     *     admin can eyeball every averaging period before choosing one), and
     *   - per active tier, the currently-published Smart threshold vs the
     *     value Period Rounding would produce at the chosen source — a direct
     *     "compare the two models" view.
     *
     * Nothing is persisted and no setting is changed. RBAC: this method
     * declares no methodScope(), so the router gates it with the controller's
     * VIEW_SETTINGS — the correct read-only scope. Because it only reads, no
     * CSRF token is required (a GET with no side effects).
     */
    public function doPreviewRates()
    {
        try {
            /** @var CurrencyService $currency */
            $currency = ServiceContainer::resolve(CurrencyService::class);
            /** @var RoundingService $rounding */
            $rounding = ServiceContainer::resolve(RoundingService::class);
        } catch (\Throwable $e) {
            $this->emitJson(['ok' => false, 'error' => 'Services unavailable.']);
            return;
        }

        // 1. Live probe of every selectable source (cache-bypassing).
        $sources = [];
        $rateBysource = [];
        foreach (ConfigKeys::usdRateSourceOptions() as $src => $label) {
            $rate = null;
            try {
                $probed = $currency->probeSource($src);
                $rate = ($probed !== null && $probed > 0) ? (float) $probed : null;
            } catch (\Throwable $e) {
                $rate = null;
            }
            $rateBysource[$src] = $rate;
            $sources[] = ['source' => $src, 'label' => $label, 'rate' => $rate];
        }

        // 2. Source to base the model comparison on: the requested one if
        //    valid, else the configured one.
        $active = $currency->getRateSource();
        $requested = strtolower(trim((string) $this->input('src', $active)));
        if (!array_key_exists($requested, ConfigKeys::usdRateSourceOptions())) {
            $requested = $active;
        }
        $cmpRate = isset($rateBysource[$requested]) ? $rateBysource[$requested] : null;

        // 3. Per active tier: current published (Smart) min vs Period-now min.
        $state = $this->config->getJson(ConfigKeys::TIER_THRESHOLD_STATE, []);
        if (!is_array($state)) {
            $state = [];
        }
        $tiers = [];
        try {
            $rows = Capsule::table('mod_loyalty_tiers')
                ->where('is_active', 1)
                ->orderBy('min_purchase_usd')
                ->get();
            foreach ($rows as $t) {
                $minUsd = (float) $t->min_purchase_usd;
                $entry = isset($state[(string) $t->id]) && is_array($state[(string) $t->id])
                    ? $state[(string) $t->id] : null;
                $smartCurrent = ($entry !== null && isset($entry['min'])) ? (float) $entry['min'] : null;
                $periodNow = ($cmpRate !== null) ? $rounding->periodRound($minUsd * $cmpRate) : null;
                $tiers[] = [
                    'name'          => isset($t->name) ? (string) $t->name : ('Tier #' . (int) $t->id),
                    'min_usd'       => $minUsd,
                    'raw'           => ($cmpRate !== null) ? ($minUsd * $cmpRate) : null,
                    'smart_current' => $smartCurrent,
                    'period_now'    => $periodNow,
                ];
            }
        } catch (\Throwable $e) {
            // Leave $tiers empty — the panel shows the source table only.
        }

        $base = $currency->getBaseCurrency();
        $symbol = $base ? ($base->suffix ?: ($base->prefix ?: $base->code)) : '';

        $this->emitJson([
            'ok'             => true,
            'active_source'  => $active,
            'compare_source' => $requested,
            'base_symbol'    => (string) $symbol,
            'sources'        => $sources,
            'tiers'          => $tiers,
        ]);
    }

    /**
     * Emit a JSON response and stop. Mirrors the buffer-flush technique used
     * by ClientCreditPopupController: discard WHMCS's open output buffers so
     * only our JSON reaches the client (not the surrounding admin chrome).
     */
    private function emitJson(array $data)
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ─── Send Test SMS ───────────────────────────────────────────────────

    /**
     * Admin-initiated connectivity test: send ONE message to ONE number
     * via the configured driver. Routed as ?action=settings&do=send-test-sms.
     *
     * Safety posture (this endpoint can cause a real outbound SMS):
     *   - RBAC: router enforces MANAGE_SETTINGS via methodScope() above.
     *   - CSRF: verified below before any send.
     *   - Input: recipient must be a plausible phone (8–15 digits, optional
     *     leading '+'); message is required and length-capped. Nothing is
     *     persisted — save() is never called from this path.
     *   - One recipient only — no bulk path exists here.
     *   - The message body and token are never written to the audit log;
     *     only a masked number and the driver name are recorded.
     */
    public function doSendTestSms()
    {
        try {
            $this->verifyCsrf();
        } catch (\Throwable $e) {
            $this->setFlash('error', 'Security check failed. Please reload the page and try again.');
            $this->redirect('settings', ['tab' => 'sms']);
            return;
        }

        $phoneRaw = (string) $this->input('test_sms_phone', '');
        $message  = trim((string) $this->input('test_sms_message', ''));

        // Normalise then strictly validate the recipient so the test can't
        // be abused to reach arbitrary endpoints or inject payloads.
        $phone = preg_replace('/[\s\-()]/', '', $phoneRaw);
        if (!is_string($phone) || !preg_match('/^\+?\d{8,15}$/', $phone)) {
            $this->setFlash('error', 'Enter a valid recipient number (8–15 digits, optional leading +).');
            $this->redirect('settings', ['tab' => 'sms']);
            return;
        }
        if ($message === '') {
            $this->setFlash('error', 'Enter a message to send.');
            $this->redirect('settings', ['tab' => 'sms']);
            return;
        }
        if (function_exists('mb_strlen') && mb_strlen($message) > 500) {
            $message = mb_substr($message, 0, 500);
        }

        $driver = $this->resolveConfiguredSmsDriver();
        if ($driver === null) {
            $this->setFlash('error', 'No SMS gateway is configured. Enter a Service URL (or a generic driver) above and save first.');
            $this->redirect('settings', ['tab' => 'sms']);
            return;
        }

        $ok = false;
        $err = '';
        try {
            $ok = (bool) $driver->send($phone, $message);
        } catch (\Throwable $e) {
            $err = substr($e->getMessage(), 0, 200);
        }

        // Audit the explicit admin test (no body, no token — masked number only).
        try {
            /** @var AuditLogger $audit */
            $audit = ServiceContainer::resolve(AuditLogger::class);
            $audit->record(
                $ok ? AuditEvents::NOTIFICATION_SMS_SENT : AuditEvents::NOTIFICATION_SMS_FAILED,
                [
                    'severity'  => $ok ? 'info' : 'warning',
                    'admin_id'  => isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0,
                    'driver'    => $driver->name(),
                    'test'      => true,
                    'recipient' => $this->maskPhone($phone),
                    'error'     => $err !== '' ? $err : null,
                ]
            );
        } catch (\Throwable $e) {
            // Audit failure must not affect the response.
        }

        if ($ok) {
            $this->setFlash('success', 'Test SMS accepted by the gateway (driver: ' . $driver->name() . ').');
        } else {
            $this->setFlash('error', 'Test SMS failed via driver "' . $driver->name() . '". Check the gateway settings and the audit log.'
                . ($err !== '' ? ' (' . $err . ')' : ''));
        }
        $this->redirect('settings', ['tab' => 'sms']);
    }

    /**
     * Build the SMS driver from the saved config using the SAME priority
     * as the container binding (send-post → URL → HTTP), but WITHOUT the
     * NOTIFY_SMS_ENABLED master gate — so an admin can verify connectivity
     * before flipping the master on. Returns null when nothing is
     * configured. (Kept in sync with ServiceContainer's SMS binding.)
     */
    private function resolveConfiguredSmsDriver()
    {
        $audit = ServiceContainer::resolve(AuditLogger::class);
        if (trim((string) $this->config->getString(ConfigKeys::SMS_SENDPOST_URL, '')) !== '') {
            return new SendPostSmsDriver($this->config, $audit);
        }
        if (trim((string) $this->config->getString(ConfigKeys::SMS_URL_TEMPLATE, '')) !== '') {
            return new GenericUrlSmsDriver($this->config, $audit);
        }
        if (trim((string) $this->config->getString(ConfigKeys::SMS_ENDPOINT_URL, '')) !== '') {
            return new GenericHttpSmsDriver($this->config, $audit);
        }
        return null;
    }

    /** Mask a phone number for safe audit logging (keeps first/last 2). */
    private function maskPhone($phone)
    {
        $phone = (string) $phone;
        $len = strlen($phone);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return substr($phone, 0, 2) . str_repeat('*', $len - 4) . substr($phone, -2);
    }
}
