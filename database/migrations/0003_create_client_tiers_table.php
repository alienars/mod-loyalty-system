<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0003_create_client_tiers_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_client_tiers` (
                `client_id` INT UNSIGNED NOT NULL,
                `tier_id` INT UNSIGNED NOT NULL,
                `assigned_at` DATETIME NOT NULL,
                `qualifying_purchase_amount` DECIMAL(15,2) NULL,
                `qualifying_wallet_balance` DECIMAL(15,2) NULL,
                `evaluation_method` ENUM("purchase","wallet_shortcut","manual") NOT NULL DEFAULT "manual",
                `next_evaluation_at` DATETIME NULL,
                `downgrade_warning_sent_at` DATETIME NULL,
                PRIMARY KEY (`client_id`),
                KEY `idx_tier` (`tier_id`),
                KEY `idx_next_eval` (`next_evaluation_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_client_tiers`');
    },
];
