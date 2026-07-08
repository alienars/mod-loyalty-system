<?php

use WHMCS\Database\Capsule;

/**
 * Migration 0026: Seed the force_run_queued flag in mod_loyalty_settings.
 *
 * Phase 16 — Background Queue for Force Run.
 *
 * The new force_run_queued flag lets admin-triggered Force Run actions be
 * deferred to the next cPanel cron tick instead of executing synchronously
 * inside the admin HTTP request (which risks PHP timeouts on large datasets).
 *
 * The key is already present in ConfigKeys::defaults() so fresh installs
 * receive it via the seeder on activation. This migration handles sites
 * already running an earlier version that pre-date this key.
 *
 * No schema changes — mod_loyalty_settings accepts arbitrary string values.
 * Fully idempotent — safe to run multiple times.
 */
return [
    'id' => '0026_phase16_force_run_queue',
    'up' => function () {
        try {
            $exists = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'force_run_queued')
                ->exists();
            if (!$exists) {
                Capsule::table('mod_loyalty_settings')->insert([
                    'setting_key'   => 'force_run_queued',
                    'setting_value' => '0',
                ]);
            }
        } catch (\Throwable $e) {
            // Settings table missing during a partial install — the
            // installer seeder will create the row when it runs next.
        }
    },
    'down' => function () {
        try {
            Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'force_run_queued')
                ->delete();
        } catch (\Throwable $e) {
            // ignore
        }
    },
];
