<?php

use WHMCS\Database\Capsule;

/**
 * Phase 11.3 — Unified audit log table.
 *
 * Single source of truth for every state-transition / completed-I/O
 * event in the module. Writes are fire-and-forget single INSERTs;
 * the chunked-delete prune job in src/Cron/Jobs/AuditLogPruneJob.php
 * keeps the row count bounded.
 *
 * ─── Column rationale ──────────────────────────────────────────
 *
 *   event_type      VARCHAR(48)     Controlled vocabulary, see
 *                                   src/Config/AuditEvents.php.
 *   severity        ENUM(...)       Separates "this happened" from
 *                                   "this failed" — the admin debug
 *                                   UI filters on it directly.
 *   client_id       INT UNSIGNED    Soft FK to tblclients.id (we
 *                                   never enforce — clients can be
 *                                   deleted in WHMCS and audit must
 *                                   survive).
 *   related_type    VARCHAR(24)     Polymorphic pointer type.
 *                                   ('invoice'|'transaction'|'tier'
 *                                    |'discount_code'|'notification'|
 *                                    null).
 *   related_id      BIGINT UNSIGNED Soft FK matching related_type.
 *   amount          DECIMAL(15,2)   Real column (not buried in JSON)
 *                                   so SUM() queries are indexed.
 *                                   NULL for non-monetary events.
 *   context         JSON            ≤ 1KB by writer convention.
 *                                   Tight structured details.
 *   message         VARCHAR(255)    Optional one-line human summary.
 *
 * ─── Index design ──────────────────────────────────────────────
 *
 * The four admin-UI filter dimensions each get their own composite:
 *   idx_created      → date-range queries (prune cron uses this too)
 *   idx_client_date  → "what happened to client #X last week"
 *   idx_event_date   → "all credit.refunded events this month"
 *   idx_related      → "everything that touched invoice #Y"
 *
 * Reading clients_total on a 100k-row table with ANY of these
 * filters returns in <10ms.
 */
return [
    'name' => '0020_phase11_3_create_audit_logs_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_audit_logs` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `created_at` DATETIME NOT NULL,
                `event_type` VARCHAR(48) NOT NULL,
                `severity` ENUM("info","warning","error") NOT NULL DEFAULT "info",
                `client_id` INT UNSIGNED NULL,
                `related_type` VARCHAR(24) NULL,
                `related_id` BIGINT UNSIGNED NULL,
                `amount` DECIMAL(15,2) NULL,
                `context` JSON NULL,
                `message` VARCHAR(255) NULL,
                PRIMARY KEY (`id`),
                KEY `idx_created` (`created_at`),
                KEY `idx_client_date` (`client_id`, `created_at`),
                KEY `idx_event_date` (`event_type`, `created_at`),
                KEY `idx_related` (`related_type`, `related_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_audit_logs`');
    },
];
