<?php

use WHMCS\Database\Capsule;

return [
    'name' => '0006_create_product_group_items_table',
    'up' => function () {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `mod_loyalty_product_group_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `product_group_id` INT UNSIGNED NOT NULL,
                `item_type` ENUM("product","addon","domain_tld") NOT NULL,
                `item_id` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_item` (`product_group_id`, `item_type`, `item_id`),
                KEY `idx_lookup` (`item_type`, `item_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    },
    'down' => function () {
        Capsule::statement('DROP TABLE IF EXISTS `mod_loyalty_product_group_items`');
    },
];
