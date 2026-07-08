<?php

use WHMCS\Database\Capsule;

/**
 * Customer-built discount codes backed by loyalty credit.
 * Each row mirrors a row in tblpromotions (Fixed Amount only, never %).
 * Code format: "{clientId}-{XXXXXX}".
 */
return [
    'name' => '0011_create_discount_codes_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_discount_codes` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `client_id` INT UNSIGNED NOT NULL,
                `promotion_id` INT UNSIGNED NOT NULL COMMENT "FK tblpromotions.id",
                `code` VARCHAR(80) NOT NULL,
                `amount` DECIMAL(15,2) NOT NULL,
                `spend_transaction_id` BIGINT UNSIGNED NOT NULL,
                `valid_until` DATETIME NOT NULL,
                `eligible_product_ids` TEXT NULL COMMENT "JSON array",
                `status` ENUM("active","used","expired","revoked") NOT NULL DEFAULT "active",
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_code` (`code`),
                KEY `idx_client_status` (`client_id`, `status`),
                KEY `idx_valid_until` (`valid_until`, `status`),
                KEY `idx_promotion` (`promotion_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_discount_codes`');
    },
];
