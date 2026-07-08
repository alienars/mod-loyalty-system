<?php

use WHMCS\Database\Capsule;

/**
 * Phase 9.16 — Seed Generic URL SMS driver settings on existing installs.
 *
 * Idempotent: skips rows that already exist. Required because
 * ConfigRepository::set() validates against ConfigKeys::allKeys() and
 * would reject writes to these keys if they aren't already present.
 */
return [
    'name' => '0016_phase9_16_url_sms_settings',
    'up' => function () {
        $keys = [
            'sms_url_template' => '',
            'sms_url_username' => '',
            'sms_url_password' => '',
            'sms_url_apikey'   => '',
        ];
        try {
            foreach ($keys as $k => $default) {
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
            // Settings table missing — installer seeder will catch up.
        }
    },
    'down' => function () {
        try {
            Capsule::table('mod_loyalty_settings')
                ->whereIn('setting_key', [
                    'sms_url_template',
                    'sms_url_username',
                    'sms_url_password',
                    'sms_url_apikey',
                ])
                ->delete();
        } catch (\Throwable $e) {
            // ignore
        }
    },
];
