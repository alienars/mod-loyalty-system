<?php

namespace LoyaltySystem\Bootstrap;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Notifications\EmailTemplateSeeder;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Migration runner and lifecycle manager.
 *
 * Discovers ordered migration files in database/migrations/,
 * tracks applied migrations in mod_loyalty_migrations,
 * uses a MySQL advisory lock to guard against concurrent installs.
 */
class Installer
{
    const MIGRATIONS_TABLE = 'mod_loyalty_migrations';
    const ADVISORY_LOCK = 'mod_loyalty_migrate';
    const LOCK_TIMEOUT = 30;

    /** @var string */
    private $migrationsDir;
    /** @var AuditLogger */
    private $audit;
    /** @var ConfigRepository */
    private $config;

    /** @var string[] */
    private $applied = [];
    /** @var string[] */
    private $skipped = [];
    /** @var string[] */
    private $failed = [];

    public function __construct($migrationsDir, AuditLogger $audit, ConfigRepository $config)
    {
        $this->migrationsDir = rtrim($migrationsDir, '/\\') . DIRECTORY_SEPARATOR;
        $this->audit = $audit;
        $this->config = $config;
    }

    public function install()
    {
        $this->acquireLock();
        try {
            $this->ensureMigrationsTable();
            $this->runMigrations();
            $this->config->refresh();
            $this->seedDefaultSettings();
            // Phase 15 — install-time baseline tier backfill REMOVED.
            // Tier assignment is now handled exclusively by the cron
            // (TierRecalculationJob → recalcDueClients), which is rollout-
            // gated. Activation therefore performs ZERO tier writes and
            // never touches out-of-rollout clients.
            $this->seedEmailTemplates();
        } finally {
            $this->releaseLock();
        }
        return $this;
    }

    /**
     * Idempotently seed loyalty email templates into tblemailtemplates.
     * Never overwrites templates the admin has customised.
     */
    private function seedEmailTemplates()
    {
        try {
            $seeder = new EmailTemplateSeeder($this->audit);
            $seeder->seed();
        } catch (\Throwable $e) {
            // Non-fatal — install still succeeds, admin can re-trigger later.
            $this->audit->exception($e, ['stage' => 'email_template_seed']);
        }
    }

    public function uninstall()
    {
        $this->config->refresh();
        $keepData = $this->config->getBool(ConfigKeys::KEEP_DATA_ON_UNINSTALL, true);

        if ($keepData) {
            return $this;
        }

        $this->dropAllTables();
        return $this;
    }

    public function summary()
    {
        $base = sprintf(
            'Applied: %d, Skipped: %d, Failed: %d',
            count($this->applied),
            count($this->skipped),
            count($this->failed)
        );

        // Phase 11.2 — Always surface the current rollout state in the
        // activation banner so an admin can't miss whether the module
        // is live or dormant. Re-read from DB (not config cache) so the
        // returned value reflects what the seeder just wrote.
        try {
            $row = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', ConfigKeys::ROLLOUT_MODE)
                ->first(['setting_value']);
            $mode = $row ? (string) $row->setting_value : ConfigKeys::ROLLOUT_MODE_DISABLED;

            $modeLabel = [
                ConfigKeys::ROLLOUT_MODE_DISABLED         => 'DISABLED — module dormant for every client',
                ConfigKeys::ROLLOUT_MODE_SPECIFIC_CLIENTS => 'SPECIFIC CLIENTS — only listed accounts see loyalty features',
                ConfigKeys::ROLLOUT_MODE_CLIENT_GROUPS    => 'CLIENT GROUPS — only members of selected groups see loyalty features',
                ConfigKeys::ROLLOUT_MODE_GLOBAL           => 'GLOBAL — every client sees loyalty features',
            ];
            $line = isset($modeLabel[$mode]) ? $modeLabel[$mode] : ('UNKNOWN (' . $mode . ')');
            $base .= ' | Rollout: ' . $line . '. Open Settings → Rollout to manage staging.';
        } catch (\Throwable $e) {
            // Banner is decorative — never let it break the activate
            // result; just append a hint.
            $base .= ' | Rollout state unavailable — open Settings → Rollout to verify.';
        }

        return $base;
    }

    // ───────────────────────────────────────────────────────────────

    private function acquireLock()
    {
        $row = Capsule::selectOne('SELECT GET_LOCK(?, ?) AS got', [self::ADVISORY_LOCK, self::LOCK_TIMEOUT]);
        if (empty($row) || empty($row->got)) {
            throw new \RuntimeException('Could not acquire migration lock — another process may be running migrations.');
        }
    }

    private function releaseLock()
    {
        try {
            Capsule::statement('SELECT RELEASE_LOCK(?)', [self::ADVISORY_LOCK]);
        } catch (\Throwable $e) {
            // Best effort; lock auto-releases when the connection closes.
        }
    }

    private function ensureMigrationsTable()
    {
        Capsule::statement('
            CREATE TABLE IF NOT EXISTS `' . self::MIGRATIONS_TABLE . '` (
                `migration` VARCHAR(191) NOT NULL PRIMARY KEY,
                `applied_at` DATETIME NOT NULL,
                `batch` INT UNSIGNED NOT NULL DEFAULT 1
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    private function runMigrations()
    {
        $applied = $this->loadAppliedMigrations();
        $files = $this->discoverMigrationFiles();
        $batch = $this->nextBatchNumber();

        foreach ($files as $name => $path) {
            if (isset($applied[$name])) {
                $this->skipped[] = $name;
                continue;
            }

            $migration = require $path;
            if (!is_array($migration) || !isset($migration['up']) || !is_callable($migration['up'])) {
                throw new \RuntimeException("Migration {$name} must return an array with a callable 'up' key.");
            }

            try {
                ($migration['up'])();
                Capsule::table(self::MIGRATIONS_TABLE)->insert([
                    'migration' => $name,
                    'applied_at' => date('Y-m-d H:i:s'),
                    'batch' => $batch,
                ]);
                $this->applied[] = $name;
            } catch (\Throwable $e) {
                $this->failed[] = $name;
                $this->audit->exception($e, ['stage' => 'migration', 'migration' => $name]);
                throw $e;
            }
        }
    }

    /**
     * @return array<string,string> name => absolute path
     */
    private function discoverMigrationFiles()
    {
        $pattern = $this->migrationsDir . '*.php';
        $files = glob($pattern);
        if (!is_array($files)) {
            return [];
        }
        sort($files, SORT_STRING);

        $map = [];
        foreach ($files as $f) {
            $map[basename($f, '.php')] = $f;
        }
        return $map;
    }

    /**
     * @return array<string,true>
     */
    private function loadAppliedMigrations()
    {
        $rows = Capsule::table(self::MIGRATIONS_TABLE)->pluck('migration');
        if (method_exists($rows, 'all')) {
            $rows = $rows->all();
        } else {
            $rows = (array) $rows;
        }
        return array_flip($rows);
    }

    private function nextBatchNumber()
    {
        $max = Capsule::table(self::MIGRATIONS_TABLE)->max('batch');
        return ((int) $max) + 1;
    }

    private function seedDefaultSettings()
    {
        $defaults = ConfigKeys::defaults();
        $now = date('Y-m-d H:i:s');

        // Phase 11.2 — Upgrade-safe rollout seeding.
        //
        // Fresh installs get rollout_mode = 'disabled' from the
        // default array — dormant until the admin consciously stages
        // the rollout. Production-safe by default.
        //
        // Existing installs upgrading INTO 11.2 (customer activity
        // exists, but rollout_mode never seeded) get rollout_mode =
        // 'global' instead. This preserves the customer-visible
        // behaviour they had before the upgrade — without this branch
        // an upgrade would silently disable the module for every
        // customer the moment they ran the upgrader.
        //
        // Phase 11.6 post-release fix — the detection signal was
        // changed from "any rows in mod_loyalty_settings" to "any rows
        // in mod_loyalty_transactions". The prior signal incorrectly
        // fired on fresh installs because seed migrations (0015, 0016,
        // 0017, 0019) insert rows into mod_loyalty_settings before this
        // function runs — so a fresh install was misdetected as an
        // upgrade and got rollout_mode='global' instead of 'disabled'.
        // The credit ledger is the right signal: it is empty on every
        // fresh install (migration 0008 just created the table) and
        // only has rows when real customers have actually used the
        // module — i.e. when "preserve existing behaviour" actually
        // matters.
        $hasExistingCustomerActivity = false;
        try {
            $hasExistingCustomerActivity = Capsule::table('mod_loyalty_transactions')->exists();
        } catch (\Throwable $e) {
            // Table missing → first-ever install path.
            $hasExistingCustomerActivity = false;
        }
        $rolloutModeAlreadySeeded = false;
        try {
            $rolloutModeAlreadySeeded = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', ConfigKeys::ROLLOUT_MODE)
                ->exists();
        } catch (\Throwable $e) {
            $rolloutModeAlreadySeeded = false;
        }
        if ($hasExistingCustomerActivity && !$rolloutModeAlreadySeeded) {
            $defaults[ConfigKeys::ROLLOUT_MODE] = ConfigKeys::ROLLOUT_MODE_GLOBAL;
            // Phase 11.2 upgrade marker — recorded so an admin can confirm
            // post-upgrade that the global default was applied intentionally.
            $this->audit->record(AuditEvents::ROLLOUT_MODE_CHANGED, [
                'message' => 'Phase 11.2 upgrade: rollout_mode seeded as global (pre-existing customer activity detected)',
                'from'    => '(unset)',
                'to'      => ConfigKeys::ROLLOUT_MODE_GLOBAL,
            ]);
        }

        foreach ($defaults as $key => $value) {
            $exists = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', $key)
                ->exists();

            if ($exists) {
                continue;
            }

            $stored = is_scalar($value)
                ? (string) $value
                : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            Capsule::table('mod_loyalty_settings')->insert([
                'setting_key' => $key,
                'setting_value' => $stored,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Phase 15 — backfillExistingClients() REMOVED (Option C).
     *
     * Previously, on every activate/upgrade, if any active tier existed
     * this assigned a baseline lowest-tier row to EVERY WHMCS client via
     * an ungated INSERT...SELECT. That caused mass DB writes for out-of-
     * rollout users and ran heavy work during install. It is gone:
     * tier assignment is now performed solely by the rollout-gated cron
     * (TierRecalculationJob), so no client gets a tier row until they are
     * both in the active rollout scope AND evaluated by the cron.
     */

    /**
     * Hard-uninstall table drop list.
     *
     * Order matters when foreign keys are enforced — we drop in reverse
     * dependency order — but FOREIGN_KEY_CHECKS is disabled around the
     * loop as a belt-and-braces guard so the order is more for
     * readability than correctness.
     *
     * ─── Phase 11.6 housekeeping fix ─────────────────────────────
     * Pre-11.6 this list covered only the original 14 tables created
     * by migrations 0001–0013. Two later tables were never added:
     *
     *   • mod_loyalty_invoice_discount_applications  (migration 0018, Phase 10.3)
     *   • mod_loyalty_audit_logs                     (migration 0020, Phase 11.3)
     *
     * A hard uninstall (keep_data_on_uninstall = '0') therefore left
     * those two tables behind as orphans. Both are now included so
     * the uninstall is fully clean. Listing convention: newest-table-
     * first matches the existing reverse-dependency order.
     */
    private function dropAllTables()
    {
        $tables = [
            // Phase 12 — marketing export job queue.
            'mod_loyalty_export_jobs',
            // Phase 11.3 — audit log, no FK dependencies.
            'mod_loyalty_audit_logs',
            // Phase 10.3 — tier-discount line-item audit trail.
            'mod_loyalty_invoice_discount_applications',
            // Phase 9 — marketing segment saved filters (migration 0011).
            'mod_loyalty_marketing_segments',
            // Original 14 tables, reverse dependency order.
            'mod_loyalty_cron_runs',
            'mod_loyalty_notifications_log',
            'mod_loyalty_discount_codes',
            'mod_loyalty_invoice_usage',
            'mod_loyalty_consumptions',
            'mod_loyalty_transactions',
            'mod_loyalty_product_group_earn_rates',      // Renamed in migration 0022 from tier_discounts
            'mod_loyalty_product_group_tier_discounts',   // Legacy name — drop if it still exists
            'mod_loyalty_product_group_items',
            'mod_loyalty_product_groups',
            'mod_loyalty_tier_history',
            'mod_loyalty_client_tiers',
            'mod_loyalty_tiers',
            'mod_loyalty_settings',
            self::MIGRATIONS_TABLE,
        ];

        Capsule::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $t) {
                Capsule::statement("DROP TABLE IF EXISTS `{$t}`");
            }
        } finally {
            Capsule::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
