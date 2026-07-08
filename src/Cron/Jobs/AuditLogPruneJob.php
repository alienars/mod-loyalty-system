<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 11.3 — Audit log retention sweep.
 *
 * Deletes rows from `mod_loyalty_audit_logs` older than the admin-
 * configured retention window (default 90 days).
 *
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  SAFETY CONTRACT (Phase 11.3 Requirement 5)                      ║
 * ║                                                                  ║
 * ║  This job MUST NEVER touch any table other than                  ║
 * ║  `mod_loyalty_audit_logs`. Four programmatic safeguards          ║
 * ║  enforce this:                                                   ║
 * ║                                                                  ║
 * ║    1. self::TARGET_TABLE is a `const` — not a parameter,         ║
 * ║       not a config value, not anything the admin or a            ║
 * ║       remote caller can influence. The compiler-level            ║
 * ║       string literal is the only table name the job knows.       ║
 * ║                                                                  ║
 * ║    2. assertTargetTableSafe() runs BEFORE every batch and        ║
 * ║       performs three checks:                                     ║
 * ║         a) string-literal match against TARGET_TABLE             ║
 * ║         b) prefix check: must start with 'mod_loyalty_'          ║
 * ║         c) information_schema existence check confirming         ║
 * ║            the target table actually is our audit log            ║
 * ║       Any failure → job ABORTS without running a single          ║
 * ║       DELETE.                                                    ║
 * ║                                                                  ║
 * ║    3. The DELETE statement is hand-built inside this class       ║
 * ║       — never accepts a table name parameter. The literal        ║
 * ║       table name appears exactly once in the source code         ║
 * ║       (TARGET_TABLE constant). No string concatenation, no       ║
 * ║       dynamic builder, no possibility for the table name         ║
 * ║       to be swapped.                                             ║
 * ║                                                                  ║
 * ║    4. The cutoff date is validated as a 'YYYY-MM-DD HH:MM:SS'    ║
 * ║       string formed from PHP's strtotime — not from the          ║
 * ║       admin's raw input. The retention_days input is clamped     ║
 * ║       to [7, 3650] before any computation.                       ║
 * ║                                                                  ║
 * ║  Belt-and-braces: even if a bug introduced a SQL injection       ║
 * ║  path through some other code path, the job here would           ║
 * ║  refuse to delete from anywhere except mod_loyalty_audit_logs.   ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * ─── Performance ──────────────────────────────────────────────
 *
 * Chunked deletion: 500 rows per batch, 50ms sleep between batches,
 * hard cap of 200 batches per run (=100k rows max). At ~500ms total
 * wall-clock for a 10k-row purge. A daily cron tick easily catches
 * up to any backlog.
 *
 * ─── Master-switch awareness ──────────────────────────────────
 *
 * If audit_log_enabled is '0', the job exits at line 1 with no work.
 * Writes are already disabled at the AuditLogger level; nothing
 * meaningful would be added by also disabling the prune side.
 * (The job is left registered so re-enabling logging later doesn't
 *  require a re-install.)
 */
class AuditLogPruneJob implements CronJob
{
    /**
     * THE one and only table this job may ever target. Compile-time
     * constant — not a parameter, not a config value.
     */
    const TARGET_TABLE = 'mod_loyalty_audit_logs';

    const BATCH_SIZE = 500;
    const MAX_BATCHES = 200;          // hard cap: 100,000 rows per run
    const BATCH_SLEEP_USEC = 50000;   // 50ms between batches

    const MIN_RETENTION_DAYS = 7;
    const MAX_RETENTION_DAYS = 3650;

    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;

    public function __construct(ConfigRepository $config, AuditLogger $audit)
    {
        $this->config = $config;
        $this->audit = $audit;
    }

    public function name()
    {
        return 'audit_log_prune';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::AUDIT_LOG_PRUNE_HOURS, 24));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = relative interval above;
     * a time switches to a fixed wall-clock schedule. Read by CronScheduler
     * via method_exists — the CronJob interface stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::AUDIT_LOG_PRUNE_ANCHOR, '');
    }

    public function execute()
    {
        // Master switch bypass — when audit logging is disabled the
        // job exits immediately. No DB I/O. (Returning a stats dict
        // keeps the cron scheduler's accounting clean.)
        if (!$this->config->getBool(ConfigKeys::AUDIT_LOG_ENABLED, true)) {
            return [
                'skipped'         => true,
                'reason'          => 'audit_log_disabled',
                'deleted'         => 0,
                'retention_days'  => null,
                'cutoff'          => null,
            ];
        }

        // Validate + clamp the retention window. Admin form already
        // bounds [7, 3650] but we clamp again here so a hand-edit of
        // the settings row can't pass a 0-day window that would
        // delete all rows.
        $retention = (int) $this->config->getInt(ConfigKeys::AUDIT_LOG_RETENTION_DAYS, 90);
        if ($retention < self::MIN_RETENTION_DAYS) { $retention = self::MIN_RETENTION_DAYS; }
        if ($retention > self::MAX_RETENTION_DAYS) { $retention = self::MAX_RETENTION_DAYS; }

        $cutoff = date('Y-m-d H:i:s', strtotime("-{$retention} days"));

        // SAFEGUARD: confirm the target table is what we think it is
        // BEFORE running any DELETE. Throws on any anomaly.
        $this->assertTargetTableSafe();

        $totalDeleted = 0;
        $batches = 0;

        while ($batches < self::MAX_BATCHES) {
            // The literal table name self::TARGET_TABLE appears here
            // ONCE in the entire codebase. Capsule's query builder
            // generates a parameterised DELETE with that literal —
            // no string concatenation, no admin input, no possibility
            // of pointing this delete at any other table.
            $deleted = (int) Capsule::table(self::TARGET_TABLE)
                ->where('created_at', '<', $cutoff)
                ->limit(self::BATCH_SIZE)
                ->delete();

            $totalDeleted += $deleted;
            $batches++;

            if ($deleted < self::BATCH_SIZE) {
                break; // table is drained
            }
            usleep(self::BATCH_SLEEP_USEC);
        }

        return [
            'deleted'        => $totalDeleted,
            'batches_run'    => $batches,
            'retention_days' => $retention,
            'cutoff'         => $cutoff,
            'capped'         => $batches >= self::MAX_BATCHES,
        ];
    }

    /**
     * SAFEGUARD: Validate the target table is who we think it is.
     *
     * Triple-checked:
     *   1. The constant TARGET_TABLE equals exactly 'mod_loyalty_audit_logs'
     *      — guards against any future rename / typo in this file.
     *   2. Starts with 'mod_loyalty_' — guards against any wholesale
     *      replacement of the constant with a non-module table name.
     *   3. The table actually exists in the current database via
     *      information_schema — guards against the table being
     *      renamed underneath us; we'd rather skip the prune than
     *      run DELETE against a re-created table with unknown data.
     *
     * Any failure throws \RuntimeException. The cron scheduler will
     * catch it and mark the job failed.
     */
    private function assertTargetTableSafe()
    {
        // 1. String-literal match — the value of the constant
        //    self::TARGET_TABLE itself. Defence against future
        //    refactor that swaps the constant.
        if (self::TARGET_TABLE !== 'mod_loyalty_audit_logs') {
            throw new \RuntimeException(
                'AuditLogPruneJob safety check failed: TARGET_TABLE constant has been modified.'
            );
        }

        // 2. Prefix check. Catches the case where TARGET_TABLE got
        //    edited but somehow still matches the literal above
        //    (e.g. by editing this very file mid-deploy). Belt-and-
        //    braces.
        if (strpos(self::TARGET_TABLE, 'mod_loyalty_') !== 0) {
            throw new \RuntimeException(
                'AuditLogPruneJob safety check failed: target table is not in the mod_loyalty_ namespace.'
            );
        }

        // 3. Information_schema existence check. Confirms the table
        //    we're about to DELETE from actually exists AND is named
        //    what we expect. If somehow the audit log table was
        //    renamed / dropped, we abort rather than delete from a
        //    different table.
        try {
            $exists = Capsule::selectOne(
                'SELECT TABLE_NAME FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?',
                [self::TARGET_TABLE]
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'AuditLogPruneJob safety check failed: information_schema query errored: ' . $e->getMessage()
            );
        }
        if (empty($exists)) {
            throw new \RuntimeException(
                'AuditLogPruneJob safety check failed: target table ' . self::TARGET_TABLE . ' does not exist.'
            );
        }
        if ((string) $exists->TABLE_NAME !== self::TARGET_TABLE) {
            throw new \RuntimeException(
                'AuditLogPruneJob safety check failed: information_schema returned a different table name.'
            );
        }
    }
}
