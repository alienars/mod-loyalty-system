<?php

use WHMCS\Database\Capsule;

/**
 * Migration 0022: Phase 14 - Structural Correction & The Great Deletion
 *
 * 1. Drops the invoice discount applications table.
 * 2. Renames the tier discounts matrix to earn rates matrix and renames columns.
 * 3. Drops the earn rate override from tiers.
 */
return [
    'id' => '0022_phase14_structural_correction',
    'up' => function () {
        $schema = Capsule::schema();

        // 1. Drop the automatic discount applications tracking table
        $schema->dropIfExists('mod_loyalty_invoice_discount_applications');

        // 2. Rename matrix table and adjust columns
        if ($schema->hasTable('mod_loyalty_product_group_tier_discounts')) {
            // Only rename if the target doesn't already exist (idempotency safety)
            if (!$schema->hasTable('mod_loyalty_product_group_earn_rates')) {
                $schema->rename('mod_loyalty_product_group_tier_discounts', 'mod_loyalty_product_group_earn_rates');
            } else {
                // If the target already exists, drop the obsolete legacy table to prevent recreating it every time
                $schema->dropIfExists('mod_loyalty_product_group_tier_discounts');
            }
        }

        if ($schema->hasTable('mod_loyalty_product_group_earn_rates')) {
            if ($schema->hasColumn('mod_loyalty_product_group_earn_rates', 'new_order_discount_percent')) {
                Capsule::statement("ALTER TABLE mod_loyalty_product_group_earn_rates 
                                    CHANGE new_order_discount_percent buy_earn_rate DECIMAL(8,4) NOT NULL DEFAULT '0.0000',
                                    CHANGE renewal_discount_percent renew_earn_rate DECIMAL(8,4) NOT NULL DEFAULT '0.0000'");
            }
        }

        // 3. Drop earn rate override from tiers
        if ($schema->hasColumn('mod_loyalty_tiers', 'earn_rate_per_currency_unit')) {
            Capsule::statement("ALTER TABLE mod_loyalty_tiers DROP COLUMN earn_rate_per_currency_unit");
        }
    }
];
