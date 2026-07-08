<?php

use WHMCS\Database\Capsule;

/**
 * Migration 0023: Phase 22 — Earn Rate Column Name Hotfix
 *
 * Ensures mod_loyalty_product_group_earn_rates has the canonical
 * column names: buy_earn_rate and renew_earn_rate.
 *
 * Handles ALL possible legacy states idempotently:
 *   A) Table does not exist yet          → create it fresh with correct columns.
 *   B) Table exists, old columns present  → rename them correctly.
 *   C) Table exists, correct columns     → no-op (fully idempotent).
 *   D) Table exists, mixed state         → normalise whatever is present.
 *
 * This migration is safe to run multiple times without side effects.
 */
return [
    'id' => '0023_phase22_earn_rate_columns_hotfix',
    'up' => function () {
        $table = 'mod_loyalty_product_group_earn_rates';
        $schema = Capsule::schema();

        // ── Case A: Table doesn't exist at all ──────────────────────
        // This handles completely fresh environments where migration 0007
        // created the tier_discounts table but 0022 never renamed it.
        if (!$schema->hasTable($table)) {
            // Try to rename from old name if it still exists
            if ($schema->hasTable('mod_loyalty_product_group_tier_discounts')) {
                $schema->rename('mod_loyalty_product_group_tier_discounts', $table);
            } else {
                // Truly fresh: create from scratch with correct names
                Capsule::statement("
                    CREATE TABLE IF NOT EXISTS `{$table}` (
                        `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `product_group_id` INT UNSIGNED NOT NULL,
                        `tier_id`          INT UNSIGNED NOT NULL,
                        `buy_earn_rate`    DECIMAL(8,4) NOT NULL DEFAULT '0.0000',
                        `renew_earn_rate`  DECIMAL(8,4) NOT NULL DEFAULT '0.0000',
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uniq_pair` (`product_group_id`, `tier_id`),
                        KEY `idx_tier` (`tier_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
                return; // Done — table created fresh
            }
        }

        // ── Cases B & D: Table exists, check each old column name ────

        // Legacy name from migration 0007 + 0022 rename target mismatch.
        // 0007 created: new_order_discount_percent, renewal_discount_percent
        // 0022 attempted: CHANGE to buy_earn_rate, renew_earn_rate
        // If 0022 ran but didn't stick, columns may still be old names.

        $alterParts = [];

        // Handle the "buy" column — may be named any of these:
        if ($schema->hasColumn($table, 'new_order_discount_percent')) {
            $alterParts[] = "CHANGE `new_order_discount_percent` `buy_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        } elseif ($schema->hasColumn($table, 'new_order_earn_percent')) {
            $alterParts[] = "CHANGE `new_order_earn_percent` `buy_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        } elseif ($schema->hasColumn($table, 'new_order_pct')) {
            $alterParts[] = "CHANGE `new_order_pct` `buy_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        }
        // If buy_earn_rate already exists: no action needed

        // Handle the "renew" column — may be named any of these:
        if ($schema->hasColumn($table, 'renewal_discount_percent')) {
            $alterParts[] = "CHANGE `renewal_discount_percent` `renew_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        } elseif ($schema->hasColumn($table, 'renewal_earn_percent')) {
            $alterParts[] = "CHANGE `renewal_earn_percent` `renew_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        } elseif ($schema->hasColumn($table, 'renewal_pct')) {
            $alterParts[] = "CHANGE `renewal_pct` `renew_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000'";
        }
        // If renew_earn_rate already exists: no action needed

        if (!empty($alterParts)) {
            Capsule::statement("ALTER TABLE `{$table}` " . implode(', ', $alterParts));
        }

        // ── Final safety: ensure correct columns exist after all operations ──
        // If somehow neither old nor new column name exists, add it.
        if (!$schema->hasColumn($table, 'buy_earn_rate')) {
            Capsule::statement("ALTER TABLE `{$table}` ADD COLUMN `buy_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000' AFTER `tier_id`");
        }
        if (!$schema->hasColumn($table, 'renew_earn_rate')) {
            Capsule::statement("ALTER TABLE `{$table}` ADD COLUMN `renew_earn_rate` DECIMAL(8,4) NOT NULL DEFAULT '0.0000' AFTER `buy_earn_rate`");
        }
    },
];
