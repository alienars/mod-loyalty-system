<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0013_create_cron_runs_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_cron_runs` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `job_name` VARCHAR(80) NOT NULL,
                `started_at` DATETIME NOT NULL,
                `finished_at` DATETIME NULL,
                `status` ENUM("running","success","failed") NOT NULL,
                `affected_count` INT NULL,
                `error_message` TEXT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_job` (`job_name`, `started_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_cron_runs`');
    },
];
