<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0002_create_tiers_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_tiers` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(80) NOT NULL,
                `slug` VARCHAR(80) NOT NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `color` VARCHAR(20) NULL,
                `icon` VARCHAR(50) NULL,
                `evaluation_window_days` INT NOT NULL DEFAULT 365,
                `min_purchase_usd` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                `max_purchase_usd` DECIMAL(15,2) NULL,
                `allow_wallet_shortcut` TINYINT(1) NOT NULL DEFAULT 0,
                `earn_rate_per_currency_unit` DECIMAL(10,4) NULL COMMENT "NULL = use global rate from settings",
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_slug` (`slug`),
                KEY `idx_active_sort` (`is_active`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_tiers`');
    },
];
