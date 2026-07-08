<?php

use WHMCS\Database\Capsule;

/**
 * Phase 10.3 — Audit + idempotency tracker for tier-based renewal
 * discounts injected into WHMCS invoices.
 *
 * Every time InvoiceCreationPreEmail fires and we add a negative line
 * item for a tier-discounted renewal, we INSERT a row here keyed on
 * (invoice_id, source_type, source_id). A UNIQUE constraint on that
 * tuple makes the hook re-runnable: if WHMCS regenerates the invoice
 * (rare but possible), the hook bails before double-discounting.
 *
 * `applied_amount` records the absolute discount amount in the
 * invoice currency at the moment of application — used by the admin
 * audit panel and to back out the discount if needed via revert().
 *
 * INTENTIONAL DESIGN DECISION: we do NOT track new-order pricing
 * overrides here. Those run via OrderProductPricingOverride at order-
 * creation time, BEFORE any invoice exists; the price the customer
 * sees in the cart is already the discounted one. There is nothing
 * to "revert" — the order was placed at the discounted price.
 */
return [
    'name' => '0018_create_invoice_discount_applications_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_invoice_discount_applications` (
                `id`                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `invoice_id`               INT UNSIGNED NOT NULL,
                `client_id`                INT UNSIGNED NOT NULL,
                `tier_id`                  INT UNSIGNED NOT NULL,
                `loyalty_group_id`         INT UNSIGNED NOT NULL,
                `source_type`              VARCHAR(20) NOT NULL,
                `source_id`                INT UNSIGNED NOT NULL,
                `whmcs_product_id`         INT UNSIGNED NULL,
                `original_amount`          DECIMAL(15,4) NOT NULL,
                `discount_percent`         DECIMAL(5,2) NOT NULL,
                `applied_amount`           DECIMAL(15,4) NOT NULL,
                `invoice_item_id`          INT UNSIGNED NULL,
                `created_at`               DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_app` (`invoice_id`, `source_type`, `source_id`),
                KEY `idx_client_tier` (`client_id`, `tier_id`),
                KEY `idx_invoice` (`invoice_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_invoice_discount_applications`');
    },
];
