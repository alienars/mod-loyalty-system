<?php

use WHMCS\Database\Capsule;

/**
 * Phase 12 — Marketing segment export jobs queue.
 *
 * Tracks background-processed CSV exports of marketing segments.
 *
 * ─── Lifecycle of a row ────────────────────────────────────────────
 *
 *   1. Admin clicks Export on a segment whose row count exceeds the
 *      streaming threshold (10k by default). Controller inserts a row
 *      with status='pending'.
 *
 *   2. MarketingExportJob (cron, runs every 5 min) picks up the
 *      oldest pending row, flips it to 'running', generates the CSV,
 *      writes it to storage/exports/, flips to 'complete' with
 *      file_path + row_count + finished_at populated.
 *
 *   3. Admin downloads via a controller endpoint that validates the
 *      requesting admin can access the job.
 *
 *   4. Same cron's retention sweep deletes files (and rows) older
 *      than 7 days, regardless of status.
 *
 * ─── Why this is a queue table and not just "run the export" ──────
 *
 * Marketing exports of 50k+ rows can run for tens of seconds. Doing
 * that synchronously in a web request is brittle — the marketer's
 * browser may time out, the PHP process may hit max_execution_time,
 * and a slow tab is a bad UX. A queue table + cron processor pattern
 * decouples the request from the work. Same pattern the audit log
 * prune uses.
 *
 * ─── Columns ───────────────────────────────────────────────────────
 *
 *   filter_payload  — the FULL filter spec the marketer submitted,
 *                     stored as JSON. We re-compile to SQL at run time
 *                     so a saved query is portable across schema
 *                     changes to the compiler.
 *
 *   admin_id        — WHMCS staff id that requested the export. Used
 *                     for access control on download AND for the audit
 *                     row written when the export completes.
 *
 *   row_count       — populated at completion. The pre-completion
 *                     value is the estimate the marketer saw on the
 *                     preview screen; the post-completion value is the
 *                     authoritative count from the actual CSV.
 *
 *   error_message   — populated on failure. NULL on success. Truncated
 *                     to 1000 chars to avoid bloat from huge stack
 *                     traces.
 *
 *   file_path       — absolute path to the generated CSV. NULL until
 *                     the job completes. Deleted by retention sweep at
 *                     7d.
 */
return [
    'name' => '0021_phase12_create_export_jobs_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_export_jobs` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `admin_id` INT UNSIGNED NOT NULL,
                `status` ENUM("pending","running","complete","failed") NOT NULL DEFAULT "pending",
                `filter_payload` JSON NOT NULL,
                `row_count` INT UNSIGNED NULL,
                `file_path` VARCHAR(500) NULL,
                `error_message` VARCHAR(1000) NULL,
                `created_at` DATETIME NOT NULL,
                `started_at` DATETIME NULL,
                `finished_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `idx_status_created` (`status`, `created_at`),
                KEY `idx_admin_created` (`admin_id`, `created_at`),
                KEY `idx_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_export_jobs`');
    },
];
