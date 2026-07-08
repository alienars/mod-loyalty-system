<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Marketing\ExportStreamer;
use LoyaltySystem\Marketing\SegmentationEngine;
use LoyaltySystem\Marketing\SegmentationFilters;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\ExportJobRepository;
use LoyaltySystem\Repositories\MarketingSegmentRepository;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 12 — Marketing Segments admin page.
 *
 * Single screen with three sub-actions:
 *
 *   index()        Renders the filter builder UI + recent export jobs.
 *   doPreview()    POST: compiles filter spec, returns preview + count.
 *   doExport()     POST: streams CSV if small, enqueues background
 *                  job if large.
 *   doDownload()   GET:  serves a completed background export file.
 *
 * The Phase 11.2 rollout gate is ENFORCED by the SegmentationCompiler
 * itself — the controller doesn't need to add any gating here, the
 * SQL always filters to in-rollout customers.
 *
 * The mandatory opt-out filter is ENFORCED by the SegmentationCompiler
 * itself. The marketer cannot disable it.
 */
class MarketingController extends BaseController
{
    use RequiresPermission;

    /**
     * Phase 13 — Default scope is VIEW_MARKETING_SEGMENTS (the
     * filter builder, preview, recent-jobs listing). Export actions
     * require the higher EXPORT_MARKETING_DATA scope because they
     * extract customer PII.
     */
    protected $requiredScope = Scopes::VIEW_MARKETING_SEGMENTS;

    protected function methodScope($method)
    {
        $exportMethods = ['doExport', 'doDownload'];
        if (in_array($method, $exportMethods, true)) {
            return Scopes::EXPORT_MARKETING_DATA;
        }
        return null;
    }

    /** @var SegmentationEngine */
    private $engine;
    /** @var ExportJobRepository */
    private $jobs;
    /** @var MarketingSegmentRepository */
    private $segments;
    /** @var ExportStreamer */
    private $streamer;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        ConfigRepository $config,
        SegmentationEngine $engine,
        ExportJobRepository $jobs,
        MarketingSegmentRepository $segments,
        ExportStreamer $streamer,
        AuditLogger $audit
    ) {
        parent::__construct($config);
        $this->engine = $engine;
        $this->jobs = $jobs;
        $this->segments = $segments;
        $this->streamer = $streamer;
        $this->audit = $audit;
    }

    public function index()
    {
        $this->render('marketing/index', [
            'filterGroups'      => $this->prepareFilterGroups(),
            'optionCatalogs'    => $this->buildOptionCatalogs(),
            'savedSegments'     => $this->segments->getForAdmin($this->currentAdminId()),
            'recentJobs'        => $this->jobs->recentForAdmin($this->currentAdminId(), 10),
            'streamThreshold'   => SegmentationEngine::STREAM_THRESHOLD,
            'rolloutModeLabel'  => $this->describeCurrentRollout(),
            // Phase 15 — Export CSV button visibility. The button (and the
            // Recent Exports download links) only render when the admin
            // holds EXPORT_MARKETING_DATA. The controller already enforces
            // this scope server-side on doExport/doDownload (methodScope),
            // so this is the matching UI gate.
            'canExport'         => $this->adminCanExport(),
        ]);
    }

    /**
     * Phase 15 — Whether the current admin may export (separate from the
     * VIEW_MARKETING_SEGMENTS scope that grants the page + preview).
     */
    private function adminCanExport()
    {
        try {
            /** @var PermissionService $permissions */
            $permissions = ServiceContainer::resolve(PermissionService::class);
            return $permissions->adminCan($this->currentAdminId(), Scopes::EXPORT_MARKETING_DATA);
        } catch (\Throwable $e) {
            return false; // Fail closed — hide the button if RBAC is unavailable.
        }
    }

    /**
     * Preview a filter spec — returns the JSON {rows, total} payload.
     * Caller is the inline AJAX request from the filter builder.
     */
    public function doPreview()
    {
        $this->verifyCsrf();
        $spec = $this->parseFilterSpecFromPost();
        $sortOpts = $this->parseSortOptsFromPost();

        try {
            $result = $this->engine->preview($spec, $sortOpts);
        } catch (\Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 400);
            return;
        }

        // Phase 12 post-deploy hardening: detect silent drops where
        // the spec had items but no SQL was generated.
        if (!empty($result['silent_drop'])) {
            try {
                $this->audit->record(\LoyaltySystem\Config\AuditEvents::EXCEPTION_UNHANDLED, [
                    'severity' => 'warning',
                    'message'  => 'Marketing segmentation: spec contained items but no SQL was compiled',
                    'spec'     => $spec,
                ]);
            } catch (\Throwable $e) { /* audit failure is non-blocking */ }
        }

        $this->jsonResponse([
            'rows'            => array_map([$this, 'rowToArray'], $result['rows']),
            'total'           => $result['total'],
            'use_background'  => $this->engine->shouldUseBackgroundJob($result['total']),
            'threshold'       => SegmentationEngine::STREAM_THRESHOLD,
            'silent_drop'     => !empty($result['silent_drop']),
            'compiled_items'  => isset($result['compiled_items']) ? (int) $result['compiled_items'] : 0,
            // Phase 13 hotfix: surface compiled SQL to the UI so the
            // reporter can see exactly what the engine ran. This is
            // the ground truth that ends the "filters ignored?" debate.
            'debug' => [
                'spec'             => $spec,
                'sql_where'        => isset($result['sql_where']) ? $result['sql_where'] : '',
                'bindings'         => isset($result['bindings']) ? $result['bindings'] : [],
                'interpolated_sql' => isset($result['interpolated_sql']) ? $result['interpolated_sql'] : '',
                'sort_by'          => isset($result['sort_by']) ? $result['sort_by'] : 'client_id',
                'sort_dir'         => isset($result['sort_dir']) ? $result['sort_dir'] : 'asc',
            ],
        ]);
    }

    /**
     * Parse and whitelist the sort options from POST. Anything not on
     * the engine's whitelist falls back to client_id ASC — the engine
     * also re-validates, so this is defence-in-depth.
     */
    private function parseSortOptsFromPost()
    {
        $by  = (string) $this->input('sort_by', 'client_id');
        $dir = strtolower((string) $this->input('sort_dir', 'asc'));
        if (!array_key_exists($by, SegmentationEngine::SORT_WHITELIST)) {
            $by = 'client_id';
        }
        if ($dir !== 'desc') {
            $dir = 'asc';
        }
        return ['sort_by' => $by, 'sort_dir' => $dir];
    }

    /**
     * Smart export routing:
     *   - Small segments (≤ STREAM_THRESHOLD rows) → stream the CSV directly to the browser now.
     *   - Large segments (> STREAM_THRESHOLD rows)  → enqueue a background cron job; the admin
     *     downloads from the Recent Exports section once it completes.
     *
     * The count() call carries a MAX_EXECUTION_TIME hint so an overly broad filter fails fast
     * with a clear message rather than hanging the web request.
     */
    public function doExport()
    {
        $this->verifyCsrf();
        $spec = $this->parseFilterSpecFromPost();

        try {
            $total = $this->engine->count($spec);

            if ($this->engine->shouldUseBackgroundJob($total)) {
                // Large segment — background job; admin watches the Recent Exports panel.
                $jobId = $this->jobs->enqueue($this->currentAdminId(), $spec);
                $this->audit->record(AuditEvents::MARKETING_SEGMENT_EXPORTED, [
                    'admin_id' => $this->currentAdminId(),
                    'mode'     => 'background',
                    'job_id'   => $jobId,
                    'row_count'=> $total,
                    'filters'  => array_keys($spec['and'] ?? []),
                ]);
                $this->setFlash('success',
                    'Export queued (Job #' . $jobId . '): ' . number_format($total) . ' rows are being prepared. '
                    . 'Check the <strong>Recent Exports</strong> section below — '
                    . 'a Download button will appear when the file is ready.'
                );
                $this->redirect('marketing-segments');
                return;
            }

            // Small segment — stream immediately; browser receives the CSV file now.
            $cursor   = $this->engine->cursor($spec);
            $rowCount = $this->streamer->streamToBrowser($cursor);
            $this->audit->record(AuditEvents::MARKETING_SEGMENT_EXPORTED, [
                'admin_id'  => $this->currentAdminId(),
                'row_count' => $rowCount,
                'mode'      => 'streamed',
                'filters'   => array_keys($spec['and'] ?? []),
            ]);
            exit;

        } catch (\Throwable $e) {
            $this->audit->exception($e, ['stage' => 'marketing_export']);
            $this->setFlash('error', $this->t('marketing_export_failed', ['error' => $e->getMessage()]));
            $this->redirect('marketing-segments');
        }
    }

    /**
     * Serve a completed background export file. Access-controlled:
     * the requesting admin must be the same admin who created the
     * job. WHMCS auth gates the addon page above us; this layer
     * just enforces ownership.
     */
    public function doDownload()
    {
        $jobId = (int) $this->input('job_id', 0);
        if ($jobId <= 0) {
            $this->setFlash('error', $this->t('marketing_export_missing_id'));
            $this->redirect('marketing-segments');
            return;
        }

        $job = $this->jobs->find($jobId);
        if (!$job || (int) $job->admin_id !== $this->currentAdminId()) {
            $this->setFlash('error', $this->t('marketing_export_access_denied'));
            $this->redirect('marketing-segments');
            return;
        }
        if ($job->status !== ExportJobRepository::STATUS_COMPLETE || empty($job->file_path) || !is_file($job->file_path)) {
            $this->setFlash('error', $this->t('marketing_export_not_ready'));
            $this->redirect('marketing-segments');
            return;
        }

        // Stream the file.
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . basename($job->file_path) . '"');
        header('Content-Length: ' . filesize($job->file_path));
        header('Cache-Control: no-store, max-age=0');
        readfile($job->file_path);
        exit;
    }

    /**
     * AJAX polling endpoint — returns current status of the given job IDs.
     * Called every 20 s by the Recent Exports panel JS while jobs are active.
     * GET ?do=job-status&job_ids=1,2,3
     * Scope: VIEW_MARKETING_SEGMENTS (default — read-only, no CSRF needed).
     */
    public function doJobStatus()
    {
        $raw = (string) $this->input('job_ids', '');
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));

        if (empty($ids)) {
            $this->jsonResponse(['jobs' => []]);
            return;
        }

        $adminId  = $this->currentAdminId();
        $baseHref = $this->moduleUrl('marketing-segments') . '&do=download&job_id=';
        $out      = [];

        foreach ($ids as $jobId) {
            $job = $this->jobs->find($jobId);
            if (!$job || (int) $job->admin_id !== $adminId) {
                continue; // ownership check — never leak other admins' jobs
            }
            $out[] = [
                'id'            => (int) $job->id,
                'status'        => (string) $job->status,
                'row_count'     => $job->row_count !== null ? (int) $job->row_count : null,
                'finished_at'   => $job->finished_at ?? null,
                'download_url'  => $job->status === ExportJobRepository::STATUS_COMPLETE
                    ? $baseHref . (int) $job->id
                    : null,
                'error_message' => $job->status === ExportJobRepository::STATUS_FAILED
                    ? mb_strimwidth((string) ($job->error_message ?? 'Unknown error'), 0, 120, '…')
                    : null,
            ];
        }

        $this->jsonResponse(['jobs' => $out]);
    }

    // ─── Saved Segments CRUD ──────────────────────────────────────

    public function doSaveSegment()
    {
        $this->verifyCsrf();
        $id = (int) $this->input('segment_id', 0);
        $name = trim((string) $this->input('segment_name', ''));
        $spec = $this->parseFilterSpecFromPost();
        $payloadJson = json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payloadJson === false) {
            $payloadJson = '{"and":[]}';
        }

        if ($name === '') {
            $this->setFlash('error', $this->t('marketing_segment_name_required', [], 'Segment name is required.'));
            $this->redirect('marketing-segments');
            return;
        }

        try {
            if ($id > 0) {
                $this->segments->update($id, $this->currentAdminId(), $name, $payloadJson);
                $this->setFlash('success', $this->t('marketing_segment_updated', [], 'Segment updated successfully.'));
            } else {
                $this->segments->create($this->currentAdminId(), $name, $payloadJson);
                $this->setFlash('success', $this->t('marketing_segment_created', [], 'Segment saved successfully.'));
            }
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('marketing_segment_save_error', [], 'Failed to save segment.'));
        }
        $this->redirect('marketing-segments');
    }

    public function doDeleteSegment()
    {
        $this->verifyCsrf();
        $id = (int) $this->input('segment_id', 0);
        
        try {
            $this->segments->delete($id, $this->currentAdminId());
            $this->setFlash('success', $this->t('marketing_segment_deleted', [], 'Segment deleted successfully.'));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('marketing_segment_delete_error', [], 'Failed to delete segment.'));
        }
        $this->redirect('marketing-segments');
    }

    // ─── Input parsing ────────────────────────────────────────────

    /**
     * Read the filter spec from POST. The UI submits a JSON-encoded
     * `filter_spec` field. Validation:
     *
     *   • Must be valid JSON.
     *   • Must have the `and` top-level key.
     *   • Every leaf's `key` must be in SegmentationFilters::isKnown().
     *   • The compiler enforces depth limits and value-type rules.
     */
    private function parseFilterSpecFromPost()
    {
        $spec = ['and' => []];

        $raw = (string) $this->input('filter_spec', '');
        if ($raw !== '') {
            // Phase 16 Bugfix: WHMCS aggressively htmlspecialchars() all $_POST strings.
            // We must decode it before json_decode, or it fails silently and drops all filters.
            $raw = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            $decoded = json_decode($raw, true);
            // Defensive normalization — always wrap user input in a top-
            // level AND. The compiler treats anything outside `and` as a no-op.
            if (is_array($decoded) && isset($decoded['and']) && is_array($decoded['and'])) {
                $spec = $decoded;
            }
        }

        // Default audience = Active clients. When the marketer has NOT
        // explicitly added a `client_status` filter anywhere in the spec,
        // scope the segment to Active clients so routine segments don't
        // silently include Inactive/Closed accounts. This is a DEFAULT,
        // not a lock: adding an explicit client_status filter (e.g. to
        // target Inactive clients for a win-back campaign) overrides it.
        if (!$this->specHasClientStatus($spec)) {
            array_unshift($spec['and'], [
                'key'   => 'client_status',
                'value' => ['Active'],
            ]);
        }

        return $spec;
    }

    /**
     * True when the spec already contains a `client_status` leaf, at the
     * top level or inside a one-level OR group. Used to decide whether to
     * inject the default Active-only audience scope.
     */
    private function specHasClientStatus(array $spec)
    {
        $items = isset($spec['and']) && is_array($spec['and']) ? $spec['and'] : [];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }
            if (isset($item['key']) && $item['key'] === 'client_status') {
                return true;
            }
            if (isset($item['or']) && is_array($item['or'])) {
                foreach ($item['or'] as $leaf) {
                    if (is_array($leaf) && isset($leaf['key']) && $leaf['key'] === 'client_status') {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    // ─── View data builders ───────────────────────────────────────

    /**
     * Filter groups, with each group's filters in display order, and
     * each filter's label resolved via translations.
     */
    private function prepareFilterGroups()
    {
        $byGroup = SegmentationFilters::byGroup();
        $resolved = [];
        $groupLabels = [
            SegmentationFilters::GROUP_IDENTITY     => 'segment_group_identity',
            SegmentationFilters::GROUP_TIER         => 'segment_group_tier',
            SegmentationFilters::GROUP_POINTS       => 'segment_group_points',
            SegmentationFilters::GROUP_SPENDING     => 'segment_group_spending',
            SegmentationFilters::GROUP_SERVICES     => 'segment_group_services',
            SegmentationFilters::GROUP_ENGAGEMENT   => 'segment_group_engagement',
            SegmentationFilters::GROUP_SEGMENTATION => 'segment_group_segmentation',
        ];
        foreach ($byGroup as $groupKey => $filters) {
            $resolved[] = [
                'key'     => $groupKey,
                'label'   => $this->t($groupLabels[$groupKey] ?? $groupKey),
                'filters' => array_map(function ($f) {
                    return array_merge($f, [
                        'label_text' => $this->t($f['label']),
                        'help_text'  => isset($f['help']) ? $this->t($f['help']) : '',
                    ]);
                }, $filters),
            ];
        }
        return $resolved;
    }

    /**
     * Option lists for enum_multi filters. Built once per page render.
     * The UI uses these to populate dropdowns / multi-selects.
     */
    private function buildOptionCatalogs()
    {
        $out = [
            'client_status' => [
                ['value' => 'Active',   'label' => $this->t('segment_status_active')],
                ['value' => 'Inactive', 'label' => $this->t('segment_status_inactive')],
                ['value' => 'Closed',   'label' => $this->t('segment_status_closed')],
            ],
            'tier_methods' => [
                ['value' => 'purchase',         'label' => $this->t('segment_tier_method_purchase')],
                ['value' => 'wallet_shortcut',  'label' => $this->t('segment_tier_method_wallet')],
            ],
            'hosting_statuses' => [
                ['value' => 'Active',     'label' => 'Active'],
                ['value' => 'Suspended',  'label' => 'Suspended'],
                ['value' => 'Terminated', 'label' => 'Terminated'],
                ['value' => 'Pending',    'label' => 'Pending'],
                ['value' => 'Cancelled',  'label' => 'Cancelled'],
                ['value' => 'Fraud',      'label' => 'Fraud'],
            ],
        ];

        // Countries — distinct list from tblclients.
        try {
            $rows = Capsule::table('tblclients')
                ->select('country')
                ->whereNotNull('country')
                ->where('country', '!=', '')
                ->distinct()
                ->orderBy('country')
                ->get(['country']);
            $out['countries'] = array_map(function ($r) {
                return ['value' => $r->country, 'label' => $r->country];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['countries'] = [];
        }

        // Currencies
        try {
            $rows = Capsule::table('tblcurrencies')->orderBy('code')->get(['id', 'code']);
            $out['currencies'] = array_map(function ($r) {
                return ['value' => (int) $r->id, 'label' => (string) $r->code];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['currencies'] = [];
        }

        // Languages
        try {
            $rows = Capsule::table('tblclients')
                ->select('language')
                ->whereNotNull('language')
                ->where('language', '!=', '')
                ->distinct()
                ->orderBy('language')
                ->get(['language']);
            $out['languages'] = array_map(function ($r) {
                return ['value' => $r->language, 'label' => ucfirst($r->language)];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['languages'] = [];
        }

        // Client groups
        try {
            $rows = Capsule::table('tblclientgroups')->orderBy('groupname')->get(['id', 'groupname']);
            $out['client_groups'] = array_map(function ($r) {
                return ['value' => (int) $r->id, 'label' => (string) $r->groupname];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['client_groups'] = [];
        }

        // Loyalty tiers
        try {
            $rows = Capsule::table('mod_loyalty_tiers')
                ->where('is_active', 1)
                ->orderBy('sort_order')
                ->get(['id', 'name']);
            $out['loyalty_tiers'] = array_map(function ($r) {
                return ['value' => (int) $r->id, 'label' => (string) $r->name];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['loyalty_tiers'] = [];
        }

        // Loyalty product groups
        try {
            $rows = Capsule::table('mod_loyalty_product_groups')
                ->where('is_active', 1)
                ->orderBy('name')
                ->get(['id', 'name']);
            $out['product_groups'] = array_map(function ($r) {
                return ['value' => (int) $r->id, 'label' => (string) $r->name];
            }, $rows->all());
        } catch (\Throwable $e) {
            $out['product_groups'] = [];
        }

        return $out;
    }

    private function describeCurrentRollout()
    {
        $mode = $this->config->getString(\LoyaltySystem\Config\ConfigKeys::ROLLOUT_MODE, 'disabled');
        return $this->t('segment_rollout_label_' . $mode);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    private function rowToArray($row)
    {
        return [
            'client_id'      => isset($row->client_id) ? (int) $row->client_id : 0,
            'firstname'      => isset($row->firstname) ? (string) $row->firstname : '',
            'lastname'       => isset($row->lastname) ? (string) $row->lastname : '',
            'email'          => isset($row->email) ? (string) $row->email : '',
            'phone'          => isset($row->phonenumber) ? (string) $row->phonenumber : '',
            'country'        => isset($row->country) ? (string) $row->country : '',
            'client_status'  => isset($row->client_status) ? (string) $row->client_status : '',
            'current_tier'   => isset($row->current_tier) ? (string) $row->current_tier : '',
            'points_balance' => isset($row->points_balance) ? (float) $row->points_balance : 0,
        ];
    }

    private function currentAdminId()
    {
        if (isset($_SESSION['adminid']) && $_SESSION['adminid'] > 0) {
            return (int) $_SESSION['adminid'];
        }
        // Fallback for unusual WHMCS auth shapes — admin actions still
        // attribute to a placeholder ID 0 but the access checks treat
        // 0 as "no admin", so this is safe.
        return 0;
    }
}
