<?php

use WHMCS\Database\Capsule;

/**
 * Notification dedupe log. payload_hash UNIQUE(channel) prevents
 * accidental double-sends across cron runs.
 */
return [
    'name' => '0012_create_notifications_log_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_notifications_log` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `client_id` INT UNSIGNED NOT NULL,
                `event_type` VARCHAR(80) NOT NULL,
                `channel` ENUM("email","sms") NOT NULL,
                `related_id` BIGINT UNSIGNED NULL,
                `sent_at` DATETIME NOT NULL,
                `payload_hash` CHAR(40) NULL,
                PRIMARY KEY (`id`),
                KEY `idx_client_event` (`client_id`, `event_type`, `sent_at`),
                UNIQUE KEY `uniq_payload` (`payload_hash`, `channel`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_notifications_log`');
    },
];
