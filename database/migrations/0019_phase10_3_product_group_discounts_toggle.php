<?php

use WHMCS\Database\Capsule;

/**
 * Phase 10.3 — Seed the product-group-discounts master toggle on
 * existing installs. Default '0' (off) so an upgrade never starts
 * silently discounting orders until the admin opts in.
 *
 * Required because ConfigRepository::set() rejects unknown keys.
 */
return [
    'name' => '0019_phase10_3_product_group_discounts_toggle',
    'up' => function () {
        try {
            $exists = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'product_group_discounts_enabled')
                ->exists();
            if (!$exists) {
                Capsule::table('mod_loyalty_settings')->insert([
                    'setting_key'   => 'product_group_discounts_enabled',
                    'setting_value' => '0',
                ]);
            }
        } catch (\Throwable $e) {
            // mod_loyalty_settings missing — installer seeder will catch up.
        }
    },
    'down' => function () {
        try {
            Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'product_group_discounts_enabled')
                ->delete();
        } catch (\Throwable $e) {
            // ignore
        }
    },
];
