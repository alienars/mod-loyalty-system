<?php

use WHMCS\Database\Capsule;

/**
 * Migration 0025: Add duration_ms column to mod_loyalty_cron_runs.
 *
 * Stores the wall-clock execution time (in milliseconds) of each cron
 * job run, written by CronScheduler::executeJob(). Enables performance
 * monitoring of the standalone cron dispatcher (Phase 15).
 *
 * Fully idempotent — safe to run multiple times.
 */
return [
    'id' => '0025_add_cron_runs_duration',
    'up' => function () {
        if (!Capsule::schema()->hasColumn('mod_loyalty_cron_runs', 'duration_ms')) {
            Capsule::statement(
                "ALTER TABLE `mod_loyalty_cron_runs`
                 ADD COLUMN `duration_ms` INT UNSIGNED NULL DEFAULT NULL AFTER `affected_count`"
            );
        }
    },
    'down' => function () {
        if (Capsule::schema()->hasColumn('mod_loyalty_cron_runs', 'duration_ms')) {
            Capsule::statement("ALTER TABLE `mod_loyalty_cron_runs` DROP COLUMN `duration_ms`");
        }
    },
];
