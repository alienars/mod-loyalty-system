<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0004_create_tier_history_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_tier_history` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `client_id` INT UNSIGNED NOT NULL,
                `from_tier_id` INT UNSIGNED NULL,
                `to_tier_id` INT UNSIGNED NULL,
                `reason` VARCHAR(120) NULL,
                `changed_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_client_changed` (`client_id`, `changed_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_tier_history`');
    },
];
