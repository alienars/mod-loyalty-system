<?php

use WHMCS\Database\Capsule;

/**
 * Migration 0024: Add icon_path column to mod_loyalty_tiers
 *
 * Stores the relative web path (assets/tier-icons/filename.ext) for
 * per-tier uploaded icons. Fully idempotent — safe to run multiple times.
 */
return [
    'id' => '0024_add_tier_icon_path',
    'up' => function () {
        if (!Capsule::schema()->hasColumn('mod_loyalty_tiers', 'icon_path')) {
            Capsule::statement(
                "ALTER TABLE `mod_loyalty_tiers` ADD COLUMN `icon_path` VARCHAR(255) NULL DEFAULT NULL AFTER `icon`"
            );
        }
    },
];
