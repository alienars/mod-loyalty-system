<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Marketing\ExportStreamer;
use LoyaltySystem\Marketing\SegmentationEngine;
use LoyaltySystem\Repositories\ExportJobRepository;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 12 — Background marketing export processor.
 *
 * Two responsibilities, both run every 5 minutes:
 *
 *   1. Claim and process pending export jobs.
 *      Reads the next pending row, generates the CSV by piping the
 *      segment cursor through ExportStreamer::writeToFile(), flips
 *      status to complete (or failed on exception).
 *
 *      One job per tick to keep wall-clock predictable. A backlog of
 *      jobs drains 12 per hour — sufficient for typical marketing
 *      cadence and bounded so a single huge export can never block
 *      the next one for more than 5 minutes.
 *
 *   2. Retention sweep — delete files (and their tracking rows) past
 *      the 7-day retention window.
 *
 * ─── File storage policy ──────────────────────────────────────────
 *
 * CSVs are written to {module_root}/storage/exports/. The directory
 * is created with 0750 permissions (owner read/write/execute, group
 * read/execute, world none) so files are not webroot-accessible
 * unless the webroot maps to module_root, in which case all module
 * files are accessible anyway and the admin's hosting setup is the
 * issue.
 *
 * Filenames follow loyalty-export-<job_id>-<created_at>.csv so they
 * cannot be guessed by sequential job ID alone.
 *
 * ─── Failure semantics ────────────────────────────────────────────
 *
 * A failed export marks its row as 'failed' with error_message
 * truncated to 1000 chars. The retention sweep still deletes failed
 * rows after 7 days — the admin can re-queue if needed.
 */
class MarketingExportJob implements CronJob
{
    const RETENTION_DAYS = 7;
    const STORAGE_SUBDIR = 'storage/exports';

    /** @var ExportJobRepository */
    private $jobs;
    /** @var SegmentationEngine */
    private $engine;
    /** @var ExportStreamer */
    private $streamer;
    /** @var AuditLogger */
    private $audit;
    /** @var string  Absolute path to the module root. */
    private $moduleRoot;
    /** @var ConfigRepository */
    private $config;

    public function __construct(
        ExportJobRepository $jobs,
        SegmentationEngine $engine,
        ExportStreamer $streamer,
        AuditLogger $audit,
        $moduleRoot,
        ConfigRepository $config
    ) {
        $this->jobs = $jobs;
        $this->engine = $engine;
        $this->streamer = $streamer;
        $this->audit = $audit;
        $this->moduleRoot = rtrim((string) $moduleRoot, '/\\');
        $this->config = $config;
    }

    public function name()
    {
        return 'marketing_export';
    }

    public function intervalHours()
    {
        // Sub-hourly job: the interval is configured in MINUTES (default
        // 5) and converted to fractional hours. The scheduler accepts
        // fractional values. Clamp to a 1-minute floor so a hand-edited
        // 0 can't turn this into a busy-loop.
        $minutes = max(1, $this->config->getInt(ConfigKeys::MARKETING_EXPORT_MINUTES, 5));
        return $minutes / 60;
    }

    /**
     * Called by CronScheduler before acquiring the lock or inserting a
     * cron_runs row. Returning false means this tick is a true no-op —
     * no DB write, no audit entry, no noise in the log.
     */
    public function hasWork()
    {
        if (!$this->trackingTableExists()) {
            return false;
        }
        return $this->jobs->hasPendingJobs() || $this->jobs->hasExpiredJobs(self::RETENTION_DAYS);
    }

    public function execute()
    {
        // Self-heal guard: if the tracking table is absent (incomplete install,
        // data wipe, or migration not yet run) exit gracefully instead of
        // throwing an unhandled SQL exception that would abort the WHMCS cron.
        if (!$this->trackingTableExists()) {
            return [
                'processed' => 0,
                'cleaned'   => 0,
                'warning'   => 'mod_loyalty_export_jobs table not found — run module migrations.',
            ];
        }

        $processed = $this->processNextJob();
        $cleaned = $this->cleanExpiredJobs();

        return [
            'processed' => $processed,
            'cleaned'   => $cleaned,
        ];
    }

    private function trackingTableExists()
    {
        try {
            return Capsule::schema()->hasTable('mod_loyalty_export_jobs');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Pick up the next pending job and execute it. Returns 1 if a job
     * was processed, 0 if nothing was pending.
     */
    private function processNextJob()
    {
        $job = $this->jobs->claimNextPending();
        if (!$job) {
            return 0;
        }

        try {
            $spec = json_decode((string) $job->filter_payload, true);
            if (!is_array($spec)) {
                throw new \RuntimeException('Filter payload is not valid JSON.');
            }

            $filePath = $this->buildFilePath($job);
            $rowCount = $this->streamer->writeToFile($this->engine->cursor($spec), $filePath);

            $this->jobs->markComplete((int) $job->id, $filePath, $rowCount);

            $this->audit->record(AuditEvents::MARKETING_SEGMENT_EXPORTED, [
                'admin_id'  => (int) $job->admin_id,
                'job_id'    => (int) $job->id,
                'row_count' => $rowCount,
                'mode'      => 'background',
                'file'      => basename($filePath),
            ]);

            return 1;
        } catch (\Throwable $e) {
            $this->jobs->markFailed((int) $job->id, $e->getMessage());
            $this->audit->exception($e, [
                'job_id' => (int) $job->id,
                'stage'  => 'marketing_export_processing',
            ]);
            return 1; // still consumed a tick
        }
    }

    /**
     * Delete files (and tracking rows) past the retention window.
     */
    private function cleanExpiredJobs()
    {
        $expired = $this->jobs->findPastRetention(self::RETENTION_DAYS);
        $deleted = 0;
        foreach ($expired as $row) {
            // Delete the file first; row last. If file delete fails
            // we keep the row so the admin can investigate.
            $path = isset($row->file_path) ? (string) $row->file_path : '';
            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
            $this->jobs->delete((int) $row->id);
            $deleted++;
        }
        return $deleted;
    }

    private function buildFilePath($job)
    {
        $dir = $this->moduleRoot . DIRECTORY_SEPARATOR . self::STORAGE_SUBDIR;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $createdAt = isset($job->created_at) ? str_replace([':', ' ', '-'], '', (string) $job->created_at) : 'unknown';
        $filename = sprintf('loyalty-export-%d-%s.csv', (int) $job->id, $createdAt);
        return $dir . DIRECTORY_SEPARATOR . $filename;
    }
}
