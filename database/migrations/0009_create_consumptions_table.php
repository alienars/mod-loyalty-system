<?php

use WHMCS\Database\Capsule;

/**
 * Link table connecting every spend transaction back to the
 * earn buckets it consumed (one-to-many). This makes FIFO
 * auditable and enables precise refunds when invoices are cancelled.
 */
return [
    'name' => '0009_create_consumptions_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_consumptions` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `spend_transaction_id` BIGINT UNSIGNED NOT NULL,
                `source_transaction_id` BIGINT UNSIGNED NOT NULL,
                `amount` DECIMAL(15,2) NOT NULL COMMENT "Positive; portion of bucket consumed by this spend",
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_link` (`spend_transaction_id`, `source_transaction_id`),
                KEY `idx_source` (`source_transaction_id`),
                KEY `idx_spend` (`spend_transaction_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_consumptions`');
    },
];
