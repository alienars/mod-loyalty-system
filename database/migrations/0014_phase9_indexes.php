<?php

use WHMCS\Database\Capsule;

/**
 * Phase 9 — Performance indexes for reports + analytical queries.
 *
 * Each ADD INDEX is guarded by an information_schema lookup so the
 * migration is fully idempotent on re-runs and on databases where
 * earlier upgrade attempts partially landed.
 *
 *   mod_loyalty_transactions:
 *     idx_type_created (type, created_at)
 *         → speeds up 30-day redemption-pattern aggregations
 *         (WHERE type IN (consume,expire,earn) AND created_at >= NOW()-30d)
 *
 *   mod_loyalty_discount_codes:
 *     idx_status_valid_until (status, valid_until)
 *         → speeds up DiscountCodeCleanupJob's "active AND past expiry" scan
 *     idx_status (status)
 *         → speeds up admin counts() GROUP BY status
 *
 *   mod_loyalty_tier_history:
 *     idx_changed_at (changed_at)
 *         → speeds up time-windowed reports (promotions/demotions per day)
 */
return [
    'name' => '0014_phase9_indexes',
    'up' => function () {
        $addIndex = function ($table, $indexName, array $columns) {
            $exists = (bool) Capsule::selectOne(
                'SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND INDEX_NAME = ?
                 LIMIT 1',
                [$table, $indexName]
            );
            if ($exists) {
                return;
            }
            $cols = implode(',', array_map(function ($c) { return '`' . $c . '`'; }, $columns));
            Capsule::statement("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$cols})");
        };

        $addIndex('mod_loyalty_transactions', 'idx_type_created', ['type', 'created_at']);
        $addIndex('mod_loyalty_discount_codes', 'idx_status_valid_until', ['status', 'valid_until']);
        $addIndex('mod_loyalty_discount_codes', 'idx_status', ['status']);
        $addIndex('mod_loyalty_tier_history', 'idx_changed_at', ['changed_at']);
    },
    'down' => function () {
        $dropIndex = function ($table, $indexName) {
            $exists = (bool) Capsule::selectOne(
                'SELECT 1 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND INDEX_NAME = ?
                 LIMIT 1',
                [$table, $indexName]
            );
            if ($exists) {
                Capsule::statement("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            }
        };

        $dropIndex('mod_loyalty_transactions', 'idx_type_created');
        $dropIndex('mod_loyalty_discount_codes', 'idx_status_valid_until');
        $dropIndex('mod_loyalty_discount_codes', 'idx_status');
        $dropIndex('mod_loyalty_tier_history', 'idx_changed_at');
    },
];
