<?php

use WHMCS\Database\Capsule;

/**
 * The FIFO ledger — core financial table.
 *
 *   Positive types (buckets):   earn, manual_credit, refund
 *   Negative types (spends):    consume, expire, manual_debit
 *
 * Bucket rows carry `remaining_amount` > 0 until consumed/expired.
 * Spend rows link back to source buckets via mod_loyalty_consumptions
 * (migration 0009) for full FIFO traceability and refund correctness.
 */
return [
    'name' => '0008_create_transactions_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_transactions` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `client_id` INT UNSIGNED NOT NULL,
                `type` ENUM("earn","manual_credit","refund","consume","expire","manual_debit") NOT NULL,
                `amount` DECIMAL(15,2) NOT NULL COMMENT "Signed: + for buckets, - for spends",
                `remaining_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT "FIFO remainder on bucket rows; always 0 on spend rows",
                `expires_at` DATETIME NULL COMMENT "NULL = never expires",
                `expired_at` DATETIME NULL,
                `source_type` ENUM("invoice","manual","expiration","discount_code","refund","migration") NOT NULL,
                `source_id` BIGINT UNSIGNED NULL,
                `description` VARCHAR(255) NULL,
                `admin_id` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_fifo` (`client_id`, `type`, `expires_at`, `remaining_amount`),
                KEY `idx_source` (`source_type`, `source_id`),
                KEY `idx_client_created` (`client_id`, `created_at`),
                KEY `idx_expiring` (`expires_at`, `remaining_amount`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_transactions`');
    },
];
