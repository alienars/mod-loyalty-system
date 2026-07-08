<?php

use WHMCS\Database\Capsule;

/**
 * Phase 9.11 — Seed the `unit_name` setting on existing installs.
 *
 * The setting was added to ConfigKeys::defaults() so fresh installs get
 * it via the seeder. For sites already running an earlier version we
 * INSERT IGNORE (relying on the existing PRIMARY/UNIQUE on
 * mod_loyalty_settings.setting_key) so we don't disturb anything an
 * admin may have already saved.
 *
 * No schema changes — settings table already accepts arbitrary string
 * values.
 */
return [
    'name' => '0015_phase9_11_unit_name_setting',
    'up' => function () {
        try {
            $exists = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'unit_name')
                ->exists();
            if (!$exists) {
                Capsule::table('mod_loyalty_settings')->insert([
                    'setting_key'   => 'unit_name',
                    'setting_value' => '',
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
                ->where('setting_key', 'unit_name')
                ->delete();
        } catch (\Throwable $e) {
            // ignore
        }
    },
];
