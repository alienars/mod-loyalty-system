<?php

namespace LoyaltySystem\Cron;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Cron\Jobs\AuditLogPruneJob;
use LoyaltySystem\Cron\Jobs\DiscountCodeCleanupJob;
use LoyaltySystem\Cron\Jobs\DowngradeWarningJob;
use LoyaltySystem\Cron\Jobs\ExpirationSweepJob;
use LoyaltySystem\Cron\Jobs\ExpiringSoonNotificationJob;
use LoyaltySystem\Cron\Jobs\MarketingExportJob;
use LoyaltySystem\Cron\Jobs\TierRecalculationJob;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Internal scheduler. The DailyCronHook / AfterCronJob handler calls
 * runDue() on every WHMCS cron tick. The scheduler reads each job's
 * latest successful run from mod_loyalty_cron_runs, compares against
 * the job's intervalHours(), and runs whichever are due.
 *
 * The admin Dashboard can also call:
 *   - runDue()      : same as cron behaviour, respects intervals
 *   - runAll()      : force every job (manual trigger button)
 *   - runJob($name) : force a specific job by name
 */
class CronScheduler
{
    const TABLE = 'mod_loyalty_cron_runs';

    /**
     * Live progress (Option B — transient, running-jobs-only). Each active
     * run writes ONE key-value row to mod_loyalty_settings, keyed
     * PROGRESS_KEY_PREFIX.<job_name>, and DELETES it on completion — so a
     * row exists iff that job is currently running. No migration, no schema
     * change: mod_loyalty_settings is a plain key-value table. Written
     * directly via Capsule (NOT ConfigRepository::set(), which whitelists
     * keys against ConfigKeys and would throw on these dynamic keys).
     */
    const PROGRESS_KEY_PREFIX = 'cron_progress_';

    /**
     * A running-progress row whose heartbeat (updated_at) is older than this
     * is treated as STALLED (the CLI worker was killed mid-run), not
     * "running" — so a crashed sweep never shows a perpetual progress bar.
     * Must comfortably exceed the gap between heartbeats (one per 500-row
     * chunk, i.e. a few seconds under normal load).
     */
    const PROGRESS_STALE_SECONDS = 180;

    /**
     * Grace window (seconds) for ANCHORED jobs: a scheduled slot fires on
     * the first cron tick landing within this many seconds after the slot
     * boundary. A slot whose window fully passes (server was down) is
     * skipped — no catch-up. Must comfortably exceed the cPanel tick cadence
     * (the module recommends every 5 minutes) so a normal tick always lands
     * inside it; 15 minutes tolerates a couple of missed/late ticks while
     * still treating any real outage as a missed slot.
     */
    const SLOT_GRACE_SECONDS = 900;

    /** @var array<int,string> Registered job class names. */
    private $jobClasses = [
        TierRecalculationJob::class,
        ExpirationSweepJob::class,
        DowngradeWarningJob::class,
        DiscountCodeCleanupJob::class,
        ExpiringSoonNotificationJob::class,
        AuditLogPruneJob::class,        // Phase 11.3 — audit log retention sweep
        MarketingExportJob::class,      // Phase 12 — background marketing exports
    ];

    /** @var ServiceContainer */
    private $container;
    /** @var AuditLogger */
    private $audit;

    /** @var bool|null Memoized: does cron_runs have the duration_ms column? */
    private $durationColumn = null;
    /** @var string|null Memoized: per-database hash for namespacing locks. */
    private $dbHash = null;

    public function __construct(ServiceContainer $container, AuditLogger $audit)
    {
        $this->container = $container;
        $this->audit = $audit;
    }

    // ─── Job discovery ──────────────────────────────────────────────────

    /**
     * @return CronJob[]
     */
    public function jobs()
    {
        $jobs = [];
        foreach ($this->jobClasses as $class) {
            $jobs[] = $this->container->get($class);
        }
        return $jobs;
    }

    /**
     * @return CronJob|null
     */
    public function findJob($name)
    {
        foreach ($this->jobs() as $job) {
            if ($job->name() === $name) {
                return $job;
            }
        }
        return null;
    }

    // ─── Execution ──────────────────────────────────────────────────────

    /**
     * Run every job whose interval has elapsed since its last successful run.
     * @return array<string,array> jobName => result
     */
    public function runDue()
    {
        $results = [];
        foreach ($this->jobs() as $job) {
            if (!$this->isDue($job)) {
                continue;
            }
            // Phase 15 — Double-checked locking. The isDue() above is a
            // cheap pre-filter; the authoritative gate is "acquire the
            // per-job lock, THEN re-check due". Two overlapping cPanel
            // ticks can both pass the first isDue(), but only one wins
            // the lock — the loser skips cleanly with no double-run.
            $results[$job->name()] = $this->runWithLock($job, false, true);
        }
        return $results;
    }

    /**
     * Force-run every registered job (respects per-job locks, ignores
     * intervals). This is the admin "Force Run" path (consumed from the
     * FORCE_RUN_QUEUED flag by cron.php): it passes $forced = true so each
     * job uses its widened-scope executeForced() where defined — e.g.
     * TierRecalculationJob sweeps EVERY active client instead of only the
     * ≤500 currently due under the scheduled execute() path.
     * @return array<string,array> jobName => result
     */
    public function runAll()
    {
        $results = [];
        foreach ($this->jobs() as $job) {
            $results[$job->name()] = $this->runWithLock($job, true, false);
        }
        return $results;
    }

    /**
     * Force-run one job by name. Returns null if unknown.
     */
    public function runJob($name)
    {
        $job = $this->findJob($name);
        if (!$job) {
            return null;
        }
        // Phase 9.5: opportunistic "forced" path — when the admin clicks
        // Force Run, prefer a job's executeForced() method (if defined) so
        // it can widen its scope (e.g., sweep ALL clients instead of only
        // ones currently due). Falls back to execute() for jobs that don't
        // implement the optional hook. Keeps the CronJob interface frozen.
        // Phase 15 — also guarded by the per-job lock so an admin Force Run
        // can never collide with an in-flight cron run of the same job.
        return $this->runWithLock($job, true, false);
    }

    /**
     * Phase 15 — Run a single job under its dedicated MySQL named lock.
     *
     * Per-job (not global) locking is intentional: a long-running job
     * such as marketing_export must NOT block independent jobs like
     * expiration_sweep on the next overlapping tick. Each job has its
     * own lock, so a stuck heavy job only blocks ITSELF.
     *
     * @param bool $forced    Use executeForced() if the job defines it.
     * @param bool $checkDue  Re-check isDue() AFTER acquiring the lock.
     * @return array{status:string, ...}
     */
    private function runWithLock(CronJob $job, $forced = false, $checkDue = false)
    {
        if (!$this->acquireJobLock($job->name())) {
            // Another process holds this job's lock — skip without error.
            return ['status' => 'skipped_locked', 'job' => $job->name()];
        }
        try {
            if ($checkDue && !$this->isDue($job)) {
                // A concurrent process completed it between our pre-filter
                // and lock acquisition. Nothing to do.
                return ['status' => 'skipped_not_due', 'job' => $job->name()];
            }
            // Optional idle-check hook. Jobs that implement hasWork() can
            // signal they have nothing to do this tick. Returning false skips
            // the cron_runs insert and audit entry entirely — pure no-op.
            if (method_exists($job, 'hasWork') && !$job->hasWork()) {
                return ['status' => 'idle', 'job' => $job->name()];
            }
            return $this->executeJob($job, $forced);
        } finally {
            $this->releaseJobLock($job->name());
        }
    }

    // ─── Status (for admin UI) ──────────────────────────────────────────

    /**
     * @return array<int, array{name:string, label:string, interval_hours:int,
     *                          last_run:?string, last_status:?string, last_affected:?int,
     *                          next_run:?string, overdue:bool}>
     */
    public function listWithStatus()
    {
        $out = [];
        foreach ($this->jobs() as $job) {
            $last = $this->latestRun($job->name(), 'success'); // latest SUCCESS — drives next_run/overdue
            $lastAny = $this->latestRun($job->name());          // genuine most-recent run — drives the status badge
            $interval = $job->intervalHours();

            $anchor = $this->anchorSecondsFor($job);
            $nextRun = null;
            $overdue = true;
            if ($anchor !== null) {
                // Anchored job — report against fixed wall-clock slots.
                $period = (int) round($interval * 3600);
                if ($period > 0) {
                    $now = time();
                    $boundary = $this->mostRecentSlot($now, $period, $anchor);
                    $grace = min(self::SLOT_GRACE_SECONDS, $period - 1);
                    $dueNow = (($now - $boundary) <= $grace)
                        && (!$last || strtotime($last->started_at) < $boundary);
                    if ($dueNow) {
                        // Due right now at the current slot.
                        $nextRun = date('Y-m-d H:i:s', $boundary);
                        $overdue = true;
                    } else {
                        // Current slot done or missed — next is one period on.
                        $nextRun = date('Y-m-d H:i:s', $boundary + $period);
                        $overdue = false;
                    }
                }
            } elseif ($last) {
                $ts = strtotime($last->started_at) + ($interval * 3600);
                $nextRun = date('Y-m-d H:i:s', $ts);
                $overdue = $ts <= time();
            }

            $out[] = [
                'name' => $job->name(),
                'label' => ucwords(str_replace('_', ' ', $job->name())),
                'interval_hours' => $interval,
                'last_run' => $lastAny ? $lastAny->started_at : null,
                'last_status' => $lastAny ? $lastAny->status : null,
                'last_affected' => $lastAny && $lastAny->affected_count !== null ? (int) $lastAny->affected_count : null,
                // Phase 15 — last execution duration (ms), if recorded.
                'last_duration_ms' => ($lastAny && isset($lastAny->duration_ms) && $lastAny->duration_ms !== null)
                    ? (int) $lastAny->duration_ms : null,
                'next_run' => $nextRun,
                'overdue' => $overdue,
            ];
        }
        return $out;
    }

    // ─── Internals ──────────────────────────────────────────────────────

    private function isDue(CronJob $job)
    {
        $anchor = $this->anchorSecondsFor($job);

        // Default RELATIVE behaviour (unchanged): run when the configured
        // gap has elapsed since the last successful run.
        if ($anchor === null) {
            $last = $this->latestRun($job->name(), 'success');
            if (!$last) {
                return true;
            }
            $age = time() - strtotime($last->started_at);
            return $age >= ($job->intervalHours() * 3600);
        }

        // ANCHORED behaviour: run at fixed wall-clock slots (anchor,
        // anchor+interval, …) aligned to the local day. A slot fires on the
        // first cron tick within SLOT_GRACE_SECONDS of its boundary. A slot
        // that fully elapses while the server is down is SKIPPED — we simply
        // wait for the next slot (no catch-up, no missed-job replay).
        $period = (int) round($job->intervalHours() * 3600);
        if ($period <= 0) {
            return false;
        }
        $now = time();
        $boundary = $this->mostRecentSlot($now, $period, $anchor);
        // Clamp the grace window below one period so it can never bleed into
        // the next slot and double-fire (defensive — anchored periods are
        // hours, far above the window).
        $grace = min(self::SLOT_GRACE_SECONDS, $period - 1);
        if (($now - $boundary) > $grace) {
            // The slot's window has passed — treat it as missed and wait.
            return false;
        }
        // Within the grace window: run once per slot. Skip if a successful
        // run already covered this slot (guards overlapping cPanel ticks).
        $last = $this->latestRun($job->name(), 'success');
        return !$last || strtotime($last->started_at) < $boundary;
    }

    /**
     * Resolve a job's schedule anchor to seconds-past-local-midnight, or
     * null when the job runs on the default relative interval.
     *
     * The anchor is an OPTIONAL per-job hook (detected via method_exists,
     * mirroring executeForced()/hasWork()) so the frozen CronJob interface
     * is never touched and jobs without it keep their exact behaviour. A
     * blank or malformed value falls back to null (relative) — fail safe.
     *
     * @return int|null 0..86399, or null for relative scheduling
     */
    private function anchorSecondsFor(CronJob $job)
    {
        if (!method_exists($job, 'anchorTime')) {
            return null;
        }
        $raw = trim((string) $job->anchorTime());
        if ($raw === '' || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $m)) {
            return null;
        }
        return ((int) $m[1]) * 3600 + ((int) $m[2]) * 60;
    }

    /**
     * Most recent scheduled slot at or before $now for an anchored job.
     *
     * Slots sit on the grid { midnight-today + anchor + k·period }. floor()
     * handles $now falling before today's anchor (previous-day slot). Uses
     * local midnight so anchors track the server timezone; a period that
     * doesn't divide 24h can drift by up to an hour across a DST change —
     * acceptable for these hourly/daily maintenance jobs.
     *
     * @return int unix timestamp of the boundary
     */
    private function mostRecentSlot($now, $period, $anchorSec)
    {
        $ref = strtotime('today', $now) + $anchorSec;
        $k = (int) floor(($now - $ref) / $period);
        return $ref + $k * $period;
    }

    private function latestRun($jobName, $status = null)
    {
        $q = Capsule::table(self::TABLE)->where('job_name', $jobName);
        if ($status !== null) {
            $q->where('status', $status);
        }
        return $q->orderBy('id', 'desc')->first();
    }

    /**
     * @return array{status:string, stats?:array, error?:string, run_id:int, duration_ms:int}
     */
    private function executeJob(CronJob $job, $forced = false)
    {
        $startedAt = date('Y-m-d H:i:s');
        $startMicro = microtime(true);
        $runId = (int) Capsule::table(self::TABLE)->insertGetId([
            'job_name' => $job->name(),
            'started_at' => $startedAt,
            'status' => 'running',
        ]);

        // Live progress (Option B). Publish an initial row immediately so the
        // admin UI shows "running" the instant the job starts — even for jobs
        // that don't report granular progress (total stays null →
        // indeterminate bar). Reporting jobs overwrite it with real counts.
        $this->writeProgress($job->name(), [
            'run_id'     => $runId,
            'job'        => $job->name(),
            'processed'  => 0,
            'total'      => null,
            'percent'    => null,
            'forced'     => (bool) $forced,
            'started_at' => $startedAt,
            'updated_at' => $startedAt,
        ]);

        // Throttled heartbeat handed to jobs that opt in via setProgressReporter()
        // (duck-typed, mirroring executeForced()/hasWork()/anchorTime() — the
        // CronJob interface stays frozen). Called once per processed chunk.
        $reporter = function ($processed, $total) use ($job, $runId, $forced, $startedAt) {
            $this->writeProgress($job->name(), [
                'run_id'     => $runId,
                'job'        => $job->name(),
                'processed'  => (int) $processed,
                'total'      => ($total === null) ? null : (int) $total,
                'percent'    => ($total > 0) ? min(100.0, round($processed / $total * 100, 1)) : null,
                'forced'     => (bool) $forced,
                'started_at' => $startedAt,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        };
        if (method_exists($job, 'setProgressReporter')) {
            $job->setProgressReporter($reporter);
        }

        try {
            // Phase 9.5: optional widened-scope path for admin "Force Run".
            $stats = ($forced && method_exists($job, 'executeForced'))
                ? $job->executeForced()
                : $job->execute();
            if (!is_array($stats)) {
                $stats = ['result' => $stats];
            }

            $affected = $this->affectedCount($stats);
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

            // Phase 15 — record execution duration. The duration_ms
            // column is added by migration 0025; guard for installs that
            // haven't run it yet so the cron never breaks.
            $update = [
                'finished_at' => date('Y-m-d H:i:s'),
                'status' => 'success',
                'affected_count' => $affected,
            ];
            if ($this->hasDurationColumn()) {
                $update['duration_ms'] = $durationMs;
            }
            Capsule::table(self::TABLE)->where('id', $runId)->update($update);

            // Phase 11.3 — One audit row per scheduled job per run. The
            // absence of this row signals "cron didn't run", which is
            // itself diagnostically useful.
            $this->audit->record(AuditEvents::CRON_JOB_COMPLETED, [
                'job'         => $job->name(),
                'affected'    => $affected,
                'run_id'      => $runId,
                'duration_ms' => $durationMs,
                'stats'       => is_array($stats) ? array_slice($stats, 0, 6, true) : $stats,
            ]);

            return [
                'status'      => 'success',
                'stats'       => $stats,
                'run_id'      => $runId,
                'duration_ms' => $durationMs,
            ];
        } catch (\Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

            $update = [
                'finished_at' => date('Y-m-d H:i:s'),
                'status' => 'failed',
                'error_message' => substr($e->getMessage(), 0, 1000),
            ];
            if ($this->hasDurationColumn()) {
                $update['duration_ms'] = $durationMs;
            }
            Capsule::table(self::TABLE)->where('id', $runId)->update($update);

            $this->audit->record(AuditEvents::CRON_JOB_FAILED, [
                'severity'    => 'error',
                'job'         => $job->name(),
                'run_id'      => $runId,
                'duration_ms' => $durationMs,
                'error'       => substr($e->getMessage(), 0, 200),
            ]);

            return [
                'status'      => 'failed',
                'error'       => $e->getMessage(),
                'run_id'      => $runId,
                'duration_ms' => $durationMs,
            ];
        } finally {
            // Progress rows are transient — clear on completion (success OR
            // failure) so a key exists ONLY while the job is actively running.
            // The permanent outcome lives in the cron_runs row updated above.
            $this->clearProgress($job->name());
        }
    }

    // ─── Live progress (Option B — transient, running-jobs-only) ─────────

    /**
     * Per-job progress as published by the running worker, or null when the
     * job is not currently running. Adds a computed `stale` flag: a running
     * row whose heartbeat is older than PROGRESS_STALE_SECONDS means the CLI
     * worker died mid-run (see the outage/kill scenario).
     *
     * @return array|null
     */
    public function progressFor($jobName)
    {
        try {
            $val = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', self::PROGRESS_KEY_PREFIX . $jobName)
                ->value('setting_value');
        } catch (\Throwable $e) {
            return null;
        }
        if ($val === null || $val === '') {
            return null;
        }
        $data = json_decode((string) $val, true);
        if (!is_array($data)) {
            return null;
        }
        $updated = isset($data['updated_at']) ? strtotime((string) $data['updated_at']) : false;
        $data['stale'] = ($updated !== false) && ((time() - $updated) > self::PROGRESS_STALE_SECONDS);
        return $data;
    }

    /**
     * Progress for every registered job, keyed by job name (null entries for
     * jobs not currently running). Consumed by the admin status poll endpoint.
     *
     * @return array<string,array|null>
     */
    public function progressSnapshot()
    {
        $out = [];
        foreach ($this->jobs() as $job) {
            $out[$job->name()] = $this->progressFor($job->name());
        }
        return $out;
    }

    /**
     * Upsert a job's progress row. Fail-safe: a progress-write error must
     * NEVER break the job it is measuring (same contract as the audit logger).
     */
    private function writeProgress($jobName, array $payload)
    {
        try {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                return;
            }
            $key = self::PROGRESS_KEY_PREFIX . $jobName;
            $now = date('Y-m-d H:i:s');
            // Explicit upsert — mirrors ConfigRepository::set() (this codebase
            // avoids updateOrInsert()) and populates updated_at like the rest
            // of mod_loyalty_settings.
            $exists = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', $key)
                ->exists();
            if ($exists) {
                Capsule::table('mod_loyalty_settings')
                    ->where('setting_key', $key)
                    ->update(['setting_value' => $json, 'updated_at' => $now]);
            } else {
                Capsule::table('mod_loyalty_settings')->insert([
                    'setting_key'   => $key,
                    'setting_value' => $json,
                    'updated_at'    => $now,
                ]);
            }
        } catch (\Throwable $e) {
            // Swallow — progress is best-effort telemetry, not business logic.
        }
    }

    /** Remove a job's progress row (best effort). */
    private function clearProgress($jobName)
    {
        try {
            Capsule::table('mod_loyalty_settings')
                ->where('setting_key', self::PROGRESS_KEY_PREFIX . $jobName)
                ->delete();
        } catch (\Throwable $e) {
            // Best effort — a stale row self-heals via PROGRESS_STALE_SECONDS.
        }
    }

    // ─── Phase 15 — Per-job MySQL named locks ───────────────────────────

    /**
     * Acquire the per-job advisory lock. Non-blocking (timeout 0): if
     * another process already holds it, returns false immediately so the
     * caller can skip rather than queue.
     *
     * @return bool true if the lock was acquired by THIS connection.
     */
    private function acquireJobLock($jobName)
    {
        try {
            $row = Capsule::selectOne(
                'SELECT GET_LOCK(?, 0) AS got',
                [$this->jobLockName($jobName)]
            );
            return !empty($row) && (int) $row->got === 1;
        } catch (\Throwable $e) {
            // If the lock subsystem is unavailable, fail CLOSED — do not
            // run the job, to avoid the overlap this lock exists to prevent.
            return false;
        }
    }

    private function releaseJobLock($jobName)
    {
        try {
            Capsule::statement('DO RELEASE_LOCK(?)', [$this->jobLockName($jobName)]);
        } catch (\Throwable $e) {
            // Best effort — a named lock auto-releases when the DB
            // connection (the CLI process) terminates.
        }
    }

    /**
     * Build a collision-safe lock name.
     *
     * MySQL GET_LOCK names are SERVER-wide, not per-schema, so two WHMCS
     * installs sharing one MySQL server would otherwise contend for the
     * same lock. We namespace by a short hash of the current database
     * name. Result stays well under MySQL's 64-char lock-name limit.
     */
    private function jobLockName($jobName)
    {
        if ($this->dbHash === null) {
            try {
                $row = Capsule::selectOne('SELECT DATABASE() AS db');
                $db = ($row && !empty($row->db)) ? (string) $row->db : 'default';
            } catch (\Throwable $e) {
                $db = 'default';
            }
            $this->dbHash = substr(md5($db), 0, 8);
        }
        return 'lylock_' . $this->dbHash . '_' . $jobName;
    }

    /**
     * Memoized check for the duration_ms column (migration 0025). One
     * schema query per scheduler instance.
     */
    private function hasDurationColumn()
    {
        if ($this->durationColumn === null) {
            try {
                $this->durationColumn = Capsule::schema()->hasColumn(self::TABLE, 'duration_ms');
            } catch (\Throwable $e) {
                $this->durationColumn = false;
            }
        }
        return $this->durationColumn;
    }

    /**
     * Best-effort headline number for the cron_runs.affected_count column.
     */
    private function affectedCount(array $stats)
    {
        foreach (['evaluated', 'expired', 'flagged', 'processed', 'count'] as $key) {
            if (isset($stats[$key]) && is_numeric($stats[$key])) {
                return (int) $stats[$key];
            }
        }
        return null;
    }
}
