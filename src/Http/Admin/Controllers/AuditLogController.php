<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\AuditLogRepository;
use LoyaltySystem\Services\AuditLogger;

/**
 * Phase 11.3 — Dedicated admin Audit Log viewer.
 *
 * Top-level addon-menu page (not nested inside Settings — operational
 * debug tool, not configuration). Powered by AuditLogRepository.
 *
 * GET: paginated, filterable table.
 * GET ?do=export-csv: streamed CSV of the current filter view.
 */
class AuditLogController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::VIEW_AUDIT_LOG;

    /**
     * Phase 15 — The destructive "Clear All" path requires the strict
     * PURGE_AUDIT_LOG scope (router-enforced before dispatch). A hard
     * Full-Administrator check is ALSO enforced inside doClearAll().
     * Everything else inherits VIEW_AUDIT_LOG.
     */
    protected function methodScope($method)
    {
        if ($method === 'doClearAll') {
            return Scopes::PURGE_AUDIT_LOG;
        }
        return null;
    }

    const PER_PAGE = 50;
    const EXPORT_CHUNK = 1000;

    /** @var AuditLogRepository */
    private $logs;

    public function __construct(ConfigRepository $config, AuditLogRepository $logs)
    {
        parent::__construct($config);
        $this->logs = $logs;
    }

    public function index()
    {
        $filters = $this->collectFilters();
        $page = max(1, (int) $this->input('page', 1));
        $offset = ($page - 1) * self::PER_PAGE;

        $result = $this->logs->search($filters, self::PER_PAGE, $offset);
        $totalPages = max(1, (int) ceil($result['total'] / self::PER_PAGE));
        $summary = $this->logs->summary();

        // For the event-type filter dropdown, build a grouped catalog
        // out of the controlled vocabulary so even unused event types
        // are selectable for forward-looking diagnostics.
        $eventGroups = AuditEvents::groups();

        $this->render('audit-log', [
            'rows'             => $result['rows'],
            'total'            => $result['total'],
            'page'             => $page,
            'totalPages'       => $totalPages,
            'prevPage'         => $page > 1 ? $page - 1 : null,
            'nextPage'         => $page < $totalPages ? $page + 1 : null,
            'filters'          => $filters,
            'eventGroups'      => $eventGroups,
            'summary'          => $summary,
            'masterEnabled'    => $this->config->getBool(ConfigKeys::AUDIT_LOG_ENABLED, true),
            'retentionDays'    => (int) $this->config->getInt(ConfigKeys::AUDIT_LOG_RETENTION_DAYS, 90),
            // Phase 15 — "Clear All" is shown ONLY to WHMCS Full
            // Administrators who also hold the strict PURGE_AUDIT_LOG
            // scope. Both conditions must hold.
            'canPurge'         => $this->canPurge(),
            'csrfToken'        => $this->csrfToken(),
        ]);
    }

    /**
     * Phase 15 — Truncate the entire audit log.
     *
     * Defence in depth:
     *   1. Router already enforced the PURGE_AUDIT_LOG scope (methodScope).
     *   2. CSRF token verified here.
     *   3. HARD Full-Administrator check here — even a non-full admin
     *      explicitly granted the scope is refused.
     *   4. Repository runs the truncate behind its table-safety guard.
     * A forced audit marker is written AFTER the truncate so the action
     * is always traceable, even if audit logging is disabled.
     */
    public function doClearAll()
    {
        $this->verifyCsrf();

        $adminId = $this->currentAdminId();

        // (3) Hard Full-Administrator second factor.
        if (!$this->isFullAdministrator($adminId)) {
            $this->setFlash('error', $this->t('audit_log_clear_denied'));
            $this->redirect('audit-log');
        }

        try {
            $deleted = $this->logs->purgeAll();

            // Forced marker — bypasses the master switch and tier gate
            // so the destructive action is never untraceable. It becomes
            // the first row of the freshly-cleared table.
            try {
                /** @var AuditLogger $logger */
                $logger = ServiceContainer::resolve(AuditLogger::class);
                $logger->recordForced(AuditEvents::AUDIT_LOG_CLEARED, [
                    'severity'      => 'warning',
                    'admin_id'      => $adminId,
                    'deleted_count' => $deleted,
                    'message'       => 'Audit log cleared by Full Administrator (' . (int) $deleted . ' rows removed).',
                ]);
            } catch (\Throwable $e) {
                // Marker is best-effort; the truncate already succeeded.
            }

            $this->setFlash('success', $this->t('audit_log_clear_success', ['count' => number_format((int) $deleted)]));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('audit_log_clear_failed', ['error' => $e->getMessage()]));
        }

        $this->redirect('audit-log');
    }

    /**
     * Whether the current admin may see/use "Clear All": must hold the
     * PURGE_AUDIT_LOG scope AND be a WHMCS Full Administrator.
     */
    private function canPurge()
    {
        $adminId = $this->currentAdminId();
        if ($adminId <= 0) {
            return false;
        }
        try {
            /** @var PermissionService $permissions */
            $permissions = ServiceContainer::resolve(PermissionService::class);
            return $permissions->adminCan($adminId, Scopes::PURGE_AUDIT_LOG)
                && $permissions->isFullAdministrator($adminId);
        } catch (\Throwable $e) {
            return false; // Fail closed.
        }
    }

    private function isFullAdministrator($adminId)
    {
        try {
            /** @var PermissionService $permissions */
            $permissions = ServiceContainer::resolve(PermissionService::class);
            return $permissions->isFullAdministrator((int) $adminId);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function currentAdminId()
    {
        if (isset($GLOBALS['_ADMIN']['id'])) {
            return (int) $GLOBALS['_ADMIN']['id'];
        }
        if (isset($_SESSION['adminid'])) {
            return (int) $_SESSION['adminid'];
        }
        return 0;
    }

    /**
     * Streamed CSV export of the current filter view.
     */
    public function doExportCsv()
    {
        $filters = $this->collectFilters();

        // Stream directly to the browser so a 100k-row export doesn't
        // build the entire CSV in memory.
        $filename = 'loyalty-audit-' . date('Y-m-d-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, max-age=0');
        // WHMCS admin pages render through the staff layout; force a
        // clean output buffer before streaming.
        while (ob_get_level() > 0) { @ob_end_clean(); }

        $out = fopen('php://output', 'w');
        // UTF-8 BOM so Excel opens the file with the right encoding
        // when the admin downloads it on Windows.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'id', 'created_at', 'event_type', 'severity',
            'client_id', 'related_type', 'related_id',
            'amount', 'message', 'context',
        ]);

        foreach ($this->logs->exportStream($filters, self::EXPORT_CHUNK) as $row) {
            fputcsv($out, [
                $row->id,
                $row->created_at,
                $row->event_type,
                $row->severity,
                $row->client_id,
                $row->related_type,
                $row->related_id,
                $row->amount,
                $row->message,
                $row->context,
            ]);
        }
        fclose($out);
        exit;
    }

    // ─── Filter parsing ────────────────────────────────────────────

    /**
     * Read filter values from query params. Whitelist-validates each
     * dimension; bad input is dropped silently rather than crashing.
     */
    private function collectFilters()
    {
        $f = [];

        $cid = (int) $this->input('client_id', 0);
        if ($cid > 0) { $f['client_id'] = $cid; }

        $events = $this->input('event_types', null);
        if (is_array($events)) {
            $clean = [];
            foreach ($events as $e) {
                if (AuditEvents::isKnown((string) $e)) {
                    $clean[] = (string) $e;
                }
            }
            if (!empty($clean)) { $f['event_types'] = $clean; }
        }

        $sev = (string) $this->input('severity', '');
        if (in_array($sev, ['info', 'warning', 'error'], true)) {
            $f['severity'] = $sev;
        }

        $from = (string) $this->input('from_date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $f['from_date'] = $from;
        }
        $to = (string) $this->input('to_date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $f['to_date'] = $to;
        }

        $search = trim((string) $this->input('search', ''));
        if ($search !== '') {
            $f['search'] = mb_substr($search, 0, 80);
        }

        return $f;
    }
}
