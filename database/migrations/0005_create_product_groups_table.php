<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0005_create_product_groups_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_product_groups` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(120) NOT NULL,
                `description` TEXT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_product_groups`');
    },
];
