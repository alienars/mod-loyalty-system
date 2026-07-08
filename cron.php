<?php

// ════════════════════════════════════════════════════════════════════
//  Loyalty System — Standalone Cron Dispatcher (Phase 15)
// ════════════════════════════════════════════════════════════════════
//
//  Management mandate: the module's background jobs must NOT rely on the
//  native WHMCS cron (no AfterCronJob / DailyCronJob hooks). This file is
//  the SINGLE entry point you register directly in cPanel → Cron Jobs.
//
//  Recommended schedule — run every 5 minutes:
//
//      */5 * * * *  /usr/local/bin/php \
//        /home/<user>/public_html/modules/addons/loyaltySystem/cron.php
//
//  Even though cPanel may fire this every 5 minutes, each internal job
//  still runs ONLY when its own configured interval has elapsed — the
//  scheduling logic lives in CronScheduler::runDue(), which reads each
//  job's interval (Settings → Tier Evaluation → Cron Job Intervals) and
//  the run history in mod_loyalty_cron_runs. This file is purely the
//  trigger.
//
//  ─── Security ─────────────────────────────────────────────────────
//
//  This file sits inside the web root and is therefore HTTP-reachable by
//  default. The FIRST statement below refuses any non-CLI invocation, so
//  a browser/curl request dies before WHMCS or the database is touched.
//  cPanel cron runs via the PHP CLI binary, so legitimate runs pass.
//  Defense in depth: the bundled .htaccess also denies HTTP access to
//  this file.
//
//  ─── Concurrency ──────────────────────────────────────────────────
//
//  Per-job MySQL named locks inside CronScheduler ensure a heavy job
//  (e.g. marketing_export) that runs longer than the cPanel interval
//  never overlaps itself AND never blocks unrelated jobs. Overlapping
//  ticks cooperate automatically.
//
//  ─── Output ───────────────────────────────────────────────────────
//
//  Writes a human-readable run report to STDOUT (captured + emailed by
//  cPanel) and a cron.dispatch_completed / cron.dispatch_failed row to
//  the audit log. Per-job duration (ms) is recorded in
//  mod_loyalty_cron_runs and the audit log by the scheduler.
// ════════════════════════════════════════════════════════════════════

// ─── 1. CLI-only guard — BEFORE loading anything ──────────────────────
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Forbidden — the Loyalty System cron dispatcher is CLI-only.\n";
    exit(1);
}

// ─── 2. Bootstrap the WHMCS environment ───────────────────────────────
// The module lives at <whmcs_root>/modules/addons/loyaltySystem, so the
// WHMCS root is three directories up. init.php boots Capsule, decrypted
// config, constants — exactly as a normal page load would.
$whmcsRoot = dirname(__DIR__, 3);
$whmcsInit = $whmcsRoot . '/init.php';
if (!is_file($whmcsInit)) {
    fwrite(STDERR, "FATAL: WHMCS init.php not found at {$whmcsInit}\n");
    exit(1);
}
require_once $whmcsInit;

// ─── 3. Register the module autoloader ────────────────────────────────
require_once __DIR__ . '/src/Bootstrap/Autoloader.php';
\LoyaltySystem\Bootstrap\Autoloader::register();

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronScheduler;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Services\RolloutGate;

$t0 = microtime(true);
$stamp = date('Y-m-d H:i:s');
fwrite(STDOUT, "[{$stamp}] Loyalty System cron dispatcher — starting.\n");

try {
    // ─── 4. Master enable switch (UI toggle — no cPanel access needed) ─
    // Admin can pause ALL standalone cron work from Settings → General
    // ("Enable Standalone Cron") without touching the cPanel cron entry.
    // Default TRUE so an existing install with no row yet keeps running.
    /** @var ConfigRepository $cfg */
    $cfg = ServiceContainer::resolve(ConfigRepository::class);
    if (!$cfg->getBool(ConfigKeys::CRON_ENABLED, true)) {
        fwrite(STDOUT, "Standalone cron is disabled in module settings — exiting.\n");
        exit(0);
    }

    // ─── 4b. Global rollout gate (mirrors the old AfterCronJob check) ──
    // When rollout_mode = 'disabled', the module is dormant: skip ALL
    // loyalty cron work in a single check.
    /** @var RolloutGate $gate */
    $gate = ServiceContainer::resolve(RolloutGate::class);
    if (!$gate->isEnabledGlobally()) {
        fwrite(STDOUT, "Rollout mode is 'disabled' — no jobs run.\n");
        exit(0);
    }

    // ─── 5. Resolve the scheduler ─────────────────────────────────────
    /** @var CronScheduler $scheduler */
    $scheduler = ServiceContainer::resolve(CronScheduler::class);

    // ─── 5a. Consume admin-queued force run (Phase 16) ────────────────
    // When an admin clicks "Force Run" in the UI, the action writes
    // force_run_queued = '1' to settings instead of executing the heavy
    // logic synchronously (which risks PHP timeout on large datasets).
    // We clear the flag BEFORE calling runAll() so that a second admin
    // click during a long run re-queues for the NEXT tick rather than
    // being silently dropped (per-job MySQL locks still prevent any
    // actual double-execution overlap).
    $forceQueued = $cfg->getBool(ConfigKeys::FORCE_RUN_QUEUED, false);
    if ($forceQueued) {
        $cfg->set(ConfigKeys::FORCE_RUN_QUEUED, '0');
        fwrite(STDOUT, "Force-run queue consumed — running all jobs with widened scope (executeForced).\n");
        $results = $scheduler->runAll();
    } else {
        // ─── 5b. Normal scheduled dispatch ────────────────────────────
        // Each job runs only when its configured interval has elapsed;
        // per-job locks prevent concurrent overlaps across cPanel ticks.
        $results = $scheduler->runDue();
    }

    // ─── 6. Human-readable report → STDOUT (cPanel emails this) ───────
    if (empty($results)) {
        fwrite(STDOUT, $forceQueued ? "Force run produced no results.\n" : "No jobs were due this tick.\n");
    } else {
        foreach ($results as $name => $r) {
            $status = isset($r['status']) ? $r['status'] : 'unknown';
            $dur    = isset($r['duration_ms']) ? ($r['duration_ms'] . 'ms') : '—';
            $extra  = '';
            if ($status === 'failed' && isset($r['error'])) {
                $extra = ' | error: ' . substr($r['error'], 0, 160);
            } elseif (isset($r['stats']) && is_array($r['stats'])) {
                $extra = ' | ' . json_encode($r['stats'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            fwrite(STDOUT, sprintf("  • %-28s %-18s %10s%s\n", $name, $status, $dur, $extra));
        }
    }

    $elapsed = (int) round((microtime(true) - $t0) * 1000);
    fwrite(STDOUT, "Dispatch finished in {$elapsed}ms.\n");

    // ─── 7. Dispatcher-level audit trail ──────────────────────────────
    // Only write a dispatch record when at least one job actually ran.
    // Idle ticks (all jobs returned 'idle', 'skipped_locked', or
    // 'skipped_not_due') are intentionally silent — no audit noise.
    $executedStatuses = ['success', 'failed'];
    $anyRan = !empty(array_filter($results, static function ($r) use ($executedStatuses) {
        return in_array(isset($r['status']) ? $r['status'] : '', $executedStatuses, true);
    }));

    if ($anyRan) {
        try {
            /** @var AuditLogger $audit */
            $audit = ServiceContainer::resolve(AuditLogger::class);
            $audit->record(AuditEvents::CRON_DISPATCH_COMPLETED, [
                'message'     => $forceQueued
                    ? 'Standalone cron dispatch completed (admin-queued force run).'
                    : 'Standalone cron dispatch completed.',
                'forced'      => $forceQueued,
                'jobs_run'    => count($results),
                'duration_ms' => $elapsed,
                'results'     => array_map(static function ($r) {
                    return isset($r['status']) ? $r['status'] : 'unknown';
                }, $results),
            ]);
        } catch (\Throwable $e) {
            // Audit failure must never affect the dispatch exit status.
        }
    }

    exit(0);
} catch (\Throwable $e) {
    // Top-level safety net: nothing below the bootstrap should escape
    // without being logged to both STDERR (cPanel email) and the audit log.
    $msg = $e->getMessage();
    fwrite(STDERR, "FATAL dispatcher error: {$msg}\n");
    try {
        /** @var AuditLogger $audit */
        $audit = ServiceContainer::resolve(AuditLogger::class);
        $audit->record(AuditEvents::CRON_DISPATCH_FAILED, [
            'severity' => 'error',
            'message'  => 'Standalone cron dispatch crashed: ' . substr($msg, 0, 200),
        ]);
    } catch (\Throwable $e2) {
        // Swallow — we already reported to STDERR.
    }
    exit(1);
}
