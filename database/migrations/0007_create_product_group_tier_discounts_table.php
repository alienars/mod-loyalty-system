<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0007_create_product_group_tier_discounts_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_product_group_tier_discounts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `product_group_id` INT UNSIGNED NOT NULL,
                `tier_id` INT UNSIGNED NOT NULL,
                `new_order_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                `renewal_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_pair` (`product_group_id`, `tier_id`),
                KEY `idx_tier` (`tier_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_product_group_tier_discounts`');
    },
];
