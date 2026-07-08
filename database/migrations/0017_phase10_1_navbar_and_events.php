<?php

use WHMCS\Database\Capsule;

/**
 * Phase 10.1 — Seed five new settings on existing installs:
 *   - navbar_balance_enabled               (default: '0' off)
 *   - notify_event_tier_promoted           (default: '1')
 *   - notify_event_downgrade_warning       (default: '1')
 *   - notify_event_expiring_soon           (default: '1')
 *   - notify_event_discount_code_issued    (default: '1')
 *
 * The event toggles default ON so a pre-10.1 install upgrades with
 * zero behavioural change. The navbar widget defaults OFF — admins
 * must opt in (so it doesn't surprise existing sites with a new UI
 * element on every page).
 *
 * Required because ConfigRepository::set() rejects writes to unknown
 * keys; the keys must exist in mod_loyalty_settings before the admin
 * can save them via the settings form.
 */
return [
    'name' => '0017_phase10_1_navbar_and_events',
    'up' => function () {
        $seeds = [
            'navbar_balance_enabled'             => '0',
            'notify_event_tier_promoted'         => '1',
            'notify_event_downgrade_warning'     => '1',
            'notify_event_expiring_soon'         => '1',
            'notify_event_discount_code_issued'  => '1',
        ];
        try {
            foreach ($seeds as $k => $default) {
                $exists = Capsule::table('mod_loyalty_settings')
                    ->where('setting_key', $k)
                    ->exists();
                if (!$exists) {
                    Capsule::table('mod_loyalty_settings')->insert([
                        'setting_key'   => $k,
                        'setting_value' => $default,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // mod_loyalty_settings missing — installer seeder will catch up.
        }
    },
    'down' => function () {
        try {
            Capsule::table('mod_loyalty_settings')
                ->whereIn('setting_key', [
                    'navbar_balance_enabled',
                    'notify_event_tier_promoted',
                    'notify_event_downgrade_warning',
                    'notify_event_expiring_soon',
                    'notify_event_discount_code_issued',
                ])
                ->delete();
        } catch (\Throwable $e) {
            // ignore
        }
    },
];
