<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0001_create_settings_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_settings` (
                `setting_key` VARCHAR(100) NOT NULL,
                `setting_value` LONGTEXT NULL,
                `updated_at` DATETIME NULL,
                PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_settings`');
    },
];
