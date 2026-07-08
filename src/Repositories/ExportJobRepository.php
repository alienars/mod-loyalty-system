<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

/**
 * Phase 12 — Background marketing export job queue repository.
 *
 * Thin CRUD over `mod_loyalty_export_jobs`. The cron job (see
 * MarketingExportJob) picks up pending rows, generates the CSV, and
 * flips status to complete/failed. The admin UI lists jobs for the
 * requesting admin and serves the completed CSV.
 *
 * Lifecycle states:
 *   pending  → enqueued, awaiting cron pickup
 *   running  → cron is currently writing the CSV
 *   complete → CSV exists at file_path, ready to download
 *   failed   → cron encountered an error; error_message populated
 */
class ExportJobRepository
{
    const TABLE = 'mod_loyalty_export_jobs';

    const STATUS_PENDING  = 'pending';
    const STATUS_RUNNING  = 'running';
    const STATUS_COMPLETE = 'complete';
    const STATUS_FAILED   = 'failed';

    /**
     * Enqueue a new export job. Returns the new id.
     *
     * @param int   $adminId
     * @param array $filterPayload  Serialised to JSON for storage.
     * @return int
     */
    public function enqueue($adminId, array $filterPayload)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId([
            'admin_id'       => (int) $adminId,
            'status'         => self::STATUS_PENDING,
            'filter_payload' => json_encode($filterPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Atomically claim the next pending job. Uses an UPDATE-then-SELECT
     * pattern to prevent two concurrent cron ticks from picking the
     * same job. Returns the claimed row, or null if no pending work.
     *
     * The UPDATE flips status pending → running and stamps started_at
     * in a single statement so no other tick can re-claim it.
     */
    public function claimNextPending()
    {
        $now = date('Y-m-d H:i:s');

        // Pick the oldest pending id first (FIFO).
        $row = Capsule::table(self::TABLE)
            ->where('status', self::STATUS_PENDING)
            ->orderBy('id', 'asc')
            ->first(['id']);
        if (!$row) {
            return null;
        }

        // Conditional UPDATE: only proceed if still pending. If another
        // tick beat us to it, the affected_count is 0 and we move on.
        $affected = Capsule::table(self::TABLE)
            ->where('id', (int) $row->id)
            ->where('status', self::STATUS_PENDING)
            ->update([
                'status'     => self::STATUS_RUNNING,
                'started_at' => $now,
            ]);
        if ($affected === 0) {
            return null;
        }

        return Capsule::table(self::TABLE)->where('id', (int) $row->id)->first();
    }

    public function markComplete($jobId, $filePath, $rowCount)
    {
        Capsule::table(self::TABLE)
            ->where('id', (int) $jobId)
            ->update([
                'status'       => self::STATUS_COMPLETE,
                'file_path'    => (string) $filePath,
                'row_count'    => (int) $rowCount,
                'finished_at'  => date('Y-m-d H:i:s'),
            ]);
    }

    public function markFailed($jobId, $errorMessage)
    {
        Capsule::table(self::TABLE)
            ->where('id', (int) $jobId)
            ->update([
                'status'        => self::STATUS_FAILED,
                'error_message' => mb_substr((string) $errorMessage, 0, 1000),
                'finished_at'   => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Recent jobs for a given admin. The admin UI shows this list.
     *
     * @return object[]
     */
    public function recentForAdmin($adminId, $limit = 25)
    {
        return Capsule::table(self::TABLE)
            ->where('admin_id', (int) $adminId)
            ->orderBy('id', 'desc')
            ->limit((int) $limit)
            ->get()
            ->all();
    }

    public function find($jobId)
    {
        return Capsule::table(self::TABLE)
            ->where('id', (int) $jobId)
            ->first();
    }

    /**
     * Returns all jobs whose file is past the retention cutoff.
     * Used by the cron retention sweep.
     *
     * @param int $retentionDays
     * @return object[]
     */
    public function findPastRetention($retentionDays = 7)
    {
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$retentionDays} days"));
        return Capsule::table(self::TABLE)
            ->where('created_at', '<', $cutoff)
            ->get(['id', 'file_path'])
            ->all();
    }

    public function delete($jobId)
    {
        Capsule::table(self::TABLE)
            ->where('id', (int) $jobId)
            ->delete();
    }

    public function hasPendingJobs()
    {
        return Capsule::table(self::TABLE)
            ->where('status', self::STATUS_PENDING)
            ->exists();
    }

    public function hasExpiredJobs($retentionDays = 7)
    {
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$retentionDays} days"));
        return Capsule::table(self::TABLE)
            ->where('created_at', '<', $cutoff)
            ->exists();
    }
}
