<?php

use WHMCS\Database\Capsule;

/**
 * Records every invoice that consumed loyalty credit.
 *   UNIQUE(invoice_id) makes "did this invoice already use credit?"
 *   an atomic, race-free check at InvoicePaid time.
 *
 *   earn_blocked=1 is the no-double-dip flag: if true, the InvoicePaid
 *   hook skips point awarding entirely for this invoice.
 */
return [
    'name' => '0010_create_invoice_usage_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_invoice_usage` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `invoice_id` INT UNSIGNED NOT NULL,
                `client_id` INT UNSIGNED NOT NULL,
                `credit_used` DECIMAL(15,2) NOT NULL,
                `invoice_item_id` INT UNSIGNED NULL,
                `spend_transaction_id` BIGINT UNSIGNED NOT NULL,
                `earn_blocked` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_invoice` (`invoice_id`),
                KEY `idx_client` (`client_id`),
                KEY `idx_spend` (`spend_transaction_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_invoice_usage`');
    },
];
