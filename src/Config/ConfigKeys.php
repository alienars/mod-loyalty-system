<?php

namespace LoyaltySystem\Config;

/**
 * Single source of truth for every setting key used by the module.
 * Defaults are seeded on activate; unknown keys are rejected by writes.
 */
class ConfigKeys
{
    // ─── General ──────────────────────────────────────────────────────────
    const MODULE_VERSION              = 'module_version';
    const KEEP_DATA_ON_UNINSTALL      = 'keep_data_on_uninstall';
    const DEBUG_MODE                  = 'debug_mode';
    const BASE_CURRENCY_ID            = 'base_currency_id';
    const ADMIN_LANGUAGE              = 'admin_language'; // 'english' | 'farsi' | 'auto'
    // Phase 15 — Master on/off switch for the standalone cron.php. When
    // OFF, cron.php exits immediately without running any job — lets an
    // admin pause all background work from the WHMCS UI without editing
    // the cPanel cron. Read with a default of TRUE so an existing install
    // that has no row yet keeps running until the admin chooses otherwise.
    const CRON_ENABLED                = 'cron_enabled';
    // Phase 16 — Background queue flag for admin-triggered Force Run requests.
    // When '1', the next cron.php tick calls CronScheduler::runAll() (which
    // invokes executeForced() on every job, widening scope) and then resets
    // this flag to '0'. This prevents heavy synchronous execution inside the
    // admin HTTP request, eliminating PHP timeout risk on large datasets.
    // Both "Force Run All" and per-job "Force Run" buttons set this flag.
    const FORCE_RUN_QUEUED            = 'force_run_queued';
    // Phase 9.11 — admin-configurable unit suffix for ALL loyalty amount
    // displays (widget, dashboard, reports, manage credit). Empty = bare
    // number; any string = appended after the number (e.g. "Credit").
    const UNIT_NAME                   = 'unit_name';

    // ─── Phase 9.4: Live USD rate cache ───────────────────────────────
    const CACHED_USD_RATE              = 'cached_usd_rate';
    const CACHED_USD_RATE_FETCHED_AT   = 'cached_usd_rate_fetched_at';
    const USD_RATE_CACHE_TTL_MINUTES   = 'usd_rate_cache_ttl_minutes';
    // Latest feed-attempt outcome, for the admin health banner. JSON:
    //   {"state":"ok|unreachable|rejected","at":<unixts>,"value":<rejected rate>}
    const USD_RATE_FEED_STATUS         = 'usd_rate_feed_status';

    // ─── USD rate source (averaging period) ───────────────────────────
    // Which series the pars.host feed returns (its `source=` query value).
    // One of CurrencyService::ALLOWED_SOURCES. Default 'ma30' preserves the
    // original hard-coded 30-day moving average, so an existing install sees
    // no behaviour change until the admin picks a different period.
    const USD_RATE_SOURCE              = 'usd_rate_source';
    // Derived cache tag: the source that produced the current CACHED_USD_RATE.
    // When it differs from USD_RATE_SOURCE the cache is treated as stale so a
    // source switch takes effect on the next resolve — and the 30% deviation
    // guard is skipped for that first fetch, since the baseline belongs to a
    // different series (a large legitimate delta is expected, not bad data).
    const CACHED_USD_RATE_SOURCE       = 'cached_usd_rate_source';

    // ─── Earn Rules ───────────────────────────────────────────────────────
    // Phase 15 — `earn_enabled` and `earn_rate_global` were removed:
    //   • Earning now natively respects the global rollout state (a client
    //     in the active rollout earns automatically). No separate toggle.
    //   • Earn rates come exclusively from the product-group Earn Rate
    //     matrix. An item with no matrix entry earns 0 — there is no
    //     global fallback rate, so the global setting was obsolete.
    // POINTS_LIFETIME_DAYS accepts fractional days (e.g. 0.005) so QA can
    // set a few-minute expiry to verify the expiration lifecycle.
    const POINTS_LIFETIME_DAYS        = 'points_lifetime_days';
    const POINTS_NEVER_EXPIRE         = 'points_never_expire';

    // ─── Discount Codes ──────────────────────────────────────────────────
    const DISCOUNT_CODE_MIN_AMOUNT          = 'discount_code_min_amount';
    const DISCOUNT_CODE_LIFETIME_DAYS       = 'discount_code_lifetime_days';
    const DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS = 'discount_code_eligible_product_ids'; // JSON

    // ─── Tier Qualification Window (global) ─────────────────────────────
    // Accepts fractional days (e.g. 0.005 ≈ 7 min) for QA, like POINTS_LIFETIME_DAYS.
    const TIER_QUALIFICATION_WINDOW_DAYS = 'tier_qualification_window_days';

    // ─── Threshold Hysteresis (Schmitt trigger) ─────────────────────────
    // Dead-band, in PERCENT, applied around each tier's smart-rounded
    // base-currency threshold. The threshold (= smartRound(min_usd × rate))
    // only moves once the converted value clears its snap boundary by this
    // margin — eliminating the "boundary chatter" where a USD rate hovering
    // on a snap edge flips the threshold (e.g. 100M ⇄ 150M) day after day.
    // 2% is the standard financial-smoothing default: wide enough to absorb
    // moving-average residual noise, far narrower than smartRound's natural
    // ~25–50% snap intervals so it never overshoots a non-adjacent band.
    const TIER_THRESHOLD_HYSTERESIS_PERCENT = 'tier_threshold_hysteresis_percent';

    // ─── Tier threshold calculation model ─────────────────────────────
    // Selects HOW the converted (USD × rate) threshold is turned into the
    // published base-currency figure:
    //   'smart'  → magnitude-aware smart-round + hysteresis dead-band. The
    //              threshold snaps to a clean, magnitude-scaled figure and is
    //              HELD steady until the rate clears the snap boundary by the
    //              margin. (default)
    //   'period' → fine rounding to the nearest 1,000 (RoundingService::periodRound)
    //              with NO hysteresis, so the threshold closely tracks the
    //              selected averaging period and updates as it moves.
    // Grace periods (demotion protection) stay active in BOTH models — the
    // models differ only in rounding granularity and the hysteresis hold.
    // See TierEngine::refreshEffectiveThresholds().
    const TIER_CALC_MODEL          = 'tier_calc_model';
    const TIER_CALC_MODEL_SMART    = 'smart';
    const TIER_CALC_MODEL_PERIOD   = 'period';

    // Derived hysteresis state — the published, stabilised base-currency
    // threshold per tier. Stored as a JSON object keyed by tier id so the
    // feature needs NO schema change (no migration, no Addon-Modules visit):
    //   { "<tierId>": {"min_usd":..,"max_usd":..|null,"min":..,"max":..|null,
    //                  "rate":<usd→base rate at publish>,"ts":"Y-m-d H:i:s"} }
    // `min_usd`/`max_usd` mirror the tier's source thresholds so the engine
    // can detect an admin edit and re-anchor immediately. This is derived
    // cache state, not core domain data — a settings blob is the right home.
    const TIER_THRESHOLD_STATE = 'tier_threshold_state';

    // ─── Tier Evaluation (cron) ──────────────────────────────────────────
    const TIER_RECHECK_HOURS          = 'tier_recheck_hours';
    const EXPIRATION_SWEEP_HOURS      = 'expiration_sweep_hours';
    const DOWNGRADE_WARNING_DAYS_AHEAD = 'downgrade_warning_days_ahead';
    const EXPIRING_SOON_WARNING_DAYS  = 'expiring_soon_warning_days';

    // ─── Phase 15 — Standalone cron dispatcher: per-job intervals ─────────
    // These make the previously-hardcoded job intervals fully admin-
    // configurable from Settings → Tier Evaluation (Cron). Each job reads
    // its own key and clamps to a safe minimum. The marketing export key
    // is in MINUTES because it is sub-hourly (default 5 min); all others
    // are in HOURS.
    const DOWNGRADE_WARNING_HOURS          = 'downgrade_warning_hours';
    const DISCOUNT_CODE_CLEANUP_HOURS      = 'discount_code_cleanup_hours';
    const EXPIRING_SOON_NOTIFICATION_HOURS = 'expiring_soon_notification_hours';
    const AUDIT_LOG_PRUNE_HOURS            = 'audit_log_prune_hours';
    const MARKETING_EXPORT_MINUTES         = 'marketing_export_minutes';

    // ─── Optional per-job schedule anchors ───────────────────────────────
    // Empty string = the job keeps its default RELATIVE behaviour: it runs
    // whenever its interval has elapsed since the last successful run.
    //
    // A "HH:MM" value switches the job to an ANCHORED schedule: it runs at
    // fixed wall-clock slots aligned to the local day — anchor, anchor+N,
    // anchor+2N, … where N is the job's interval. Examples:
    //   interval 24h + anchor 00:00 → once a day at 12:00 AM
    //   interval  6h + anchor 06:00 → 00:00 / 06:00 / 12:00 / 18:00
    //   interval  3h + anchor 03:00 → 00:00 / 03:00 / 06:00 / …
    // A slot that fully elapses while the server is down is SKIPPED — the
    // scheduler continues from the next slot (no catch-up). The scheduling
    // logic lives in CronScheduler::isDue(). Marketing export is a sub-hourly
    // drain loop and intentionally has no anchor.
    const TIER_RECHECK_ANCHOR               = 'tier_recheck_anchor';
    const EXPIRATION_SWEEP_ANCHOR           = 'expiration_sweep_anchor';
    const DOWNGRADE_WARNING_ANCHOR          = 'downgrade_warning_anchor';
    const DISCOUNT_CODE_CLEANUP_ANCHOR      = 'discount_code_cleanup_anchor';
    const EXPIRING_SOON_NOTIFICATION_ANCHOR = 'expiring_soon_notification_anchor';
    const AUDIT_LOG_PRUNE_ANCHOR            = 'audit_log_prune_anchor';

    // ─── Phase 15 — Client dashboard display toggles ─────────────────────
    // Show/hide the "Active Credits (FIFO)" buckets table on the client
    // loyalty dashboard. Hidden by default ('0').
    const SHOW_ACTIVE_CREDITS = 'show_active_credits';

    // ─── Notifications ───────────────────────────────────────────────────
    const NOTIFY_EMAIL_ENABLED        = 'notify_email_enabled';
    const NOTIFY_SMS_ENABLED          = 'notify_sms_enabled';
    // Global recipient-scope switch (email + SMS, every event). When '1'
    // (default) notifications are sent ONLY to clients whose WHMCS status
    // is 'Active'; when '0' they also reach Inactive/Closed clients.
    // Enforced centrally in NotificationService::dispatch().
    const NOTIFY_ACTIVE_CLIENTS_ONLY  = 'notify_active_clients_only';
    // Phase 10.1 — per-event toggles. Gate dispatch on TOP of the channel
    // master switch above. Default '1' (on) for every event so existing
    // installs see no behavior change after the seeder runs.
    const NOTIFY_EVENT_TIER_PROMOTED        = 'notify_event_tier_promoted';
    const NOTIFY_EVENT_DOWNGRADE_WARNING    = 'notify_event_downgrade_warning';
    const NOTIFY_EVENT_EXPIRING_SOON        = 'notify_event_expiring_soon';
    const NOTIFY_EVENT_DISCOUNT_CODE_ISSUED = 'notify_event_discount_code_issued';

    // Per-event SMS channel toggles. The NOTIFY_EVENT_* keys above now act
    // as the EMAIL column; these are the matching SMS column. This lets an
    // admin route each event independently to email and/or SMS instead of
    // the previous single toggle that gated both channels at once. Default
    // '0' (off) so SMS is opt-in per event even after the SMS master is on.
    const NOTIFY_SMS_EVENT_TIER_PROMOTED        = 'notify_sms_event_tier_promoted';
    const NOTIFY_SMS_EVENT_DOWNGRADE_WARNING    = 'notify_sms_event_downgrade_warning';
    const NOTIFY_SMS_EVENT_EXPIRING_SOON        = 'notify_sms_event_expiring_soon';
    const NOTIFY_SMS_EVENT_DISCOUNT_CODE_ISSUED = 'notify_sms_event_discount_code_issued';

    // Editable per-event SMS message templates. Empty by default → the
    // built-in localized text (lang `sms_*`) is used, preserving today's
    // bilingual behavior. When non-empty, the admin's text is rendered with
    // {placeholder} tokens drawn from the same variables as the email
    // template for that event (see NotificationService event methods).
    const SMS_TEMPLATE_TIER_PROMOTED        = 'sms_template_tier_promoted';
    const SMS_TEMPLATE_DOWNGRADE_WARNING    = 'sms_template_downgrade_warning';
    const SMS_TEMPLATE_EXPIRING_SOON        = 'sms_template_expiring_soon';
    const SMS_TEMPLATE_DISCOUNT_CODE_ISSUED = 'sms_template_discount_code_issued';

    // ─── Client-facing UI master switch (repurposed Phase 10.1 toggle) ─
    // When '0', EVERY client-facing surface is suppressed — navbar
    // pill/card, dashboard widget, invoice-sidebar panel, and the
    // loyalty page (index.php?m=loyaltySystem) itself — while ALL
    // background work (credit earning, tier calculation, cron jobs)
    // keeps running untouched. This lets an admin roll the module out
    // (even globally, via RolloutGate) and verify it silently before
    // any client sees a single loyalty element.
    //
    // The stored setting key is intentionally kept as the legacy
    // 'navbar_balance_enabled' string so repurposing needs NO migration
    // and NO module reactivation. This flag is ORTHOGONAL to RolloutGate:
    // RolloutGate decides WHICH clients are in scope (and thus who earns
    // / is tiered); this flag decides WHETHER any of them see UI at all.
    const CLIENT_UI_ENABLED           = 'navbar_balance_enabled';



    // ─── Phase 11.2 — Production rollout gating ───────────────────────
    // The Gatekeeper triad. ONE source of truth consulted at every
    // integration seam (client hooks, business hooks, cron iterators,
    // client-area UI). All four modes documented in RolloutGate.
    //
    //   rollout_mode      : 'disabled' | 'specific_clients' | 'client_groups' | 'global'
    //   rollout_client_ids: CSV of WHMCS client ids   (used only in specific_clients)
    //   rollout_group_ids : CSV of tblclientgroups ids (used only in client_groups)
    //
    // Fresh installs default to 'disabled' — zero customer-visible
    // behaviour until the admin explicitly stages the rollout. Existing
    // installs that pre-date Phase 11.2 are detected by the Installer
    // and seeded as 'global' to preserve their current behaviour.
    const ROLLOUT_MODE       = 'rollout_mode';
    const ROLLOUT_CLIENT_IDS = 'rollout_client_ids';
    const ROLLOUT_GROUP_IDS  = 'rollout_group_ids';

    // Phase 11.2 — Named constants for the four modes so PHP never
    // compares against raw strings outside of one canonical list.
    const ROLLOUT_MODE_DISABLED         = 'disabled';
    const ROLLOUT_MODE_SPECIFIC_CLIENTS = 'specific_clients';
    const ROLLOUT_MODE_CLIENT_GROUPS    = 'client_groups';
    const ROLLOUT_MODE_GLOBAL           = 'global';

    // ─── Phase 11.3 — Audit logging ──────────────────────────────────
    // Master switch + retention window for the new DB-backed audit log.
    // AUDIT_LOG_ENABLED is a true kill switch: when '0', AuditLogger
    // short-circuits at the FIRST line of record() before any DB I/O,
    // and the prune cron job also bails early. The retention setting
    // is in DAYS; the prune cron deletes rows with created_at older
    // than (now - retention_days). Bounded [7, 3650] in the form.
    const AUDIT_LOG_ENABLED        = 'audit_log_enabled';
    const AUDIT_LOG_RETENTION_DAYS = 'audit_log_retention_days';

    // ─── Phase 11.6 — Custom menu alias for WHMCS Addons dropdown ───
    // When non-empty, overrides the module's display name in the
    // staff-side Addons dropdown (via the AdminAreaNav hook). Empty
    // → fall back to the WHMCS-registered name. The actual addon
    // URL / module slug is NEVER touched — only the label changes.
    const MENU_ALIAS = 'menu_alias';

    // ─── Phase 13 — Granular RBAC ───────────────────────────────────
    // JSON blob holding the role→scopes, admin→scopes mappings, and
    // optional auto-full-access role overrides. See RbacRepository
    // and PermissionService for the read/write contract. Default is
    // an empty assignment map; the bootstrap-mode safety net in
    // PermissionService grants '*' to any logged-in admin when the
    // map is empty (so the first admin to visit can configure RBAC
    // for everyone else).
    const RBAC_ASSIGNMENTS = 'rbac_assignments';

    // ─── SMS Gateway (generic HTTP driver) ───────────────────────────────
    const SMS_ENDPOINT_URL            = 'sms_endpoint_url';
    const SMS_HTTP_METHOD             = 'sms_http_method';            // GET|POST
    const SMS_PAYLOAD_TEMPLATE        = 'sms_payload_template';       // JSON template
    const SMS_HEADERS                 = 'sms_headers';                // JSON
    const SMS_SUCCESS_RESPONSE_CONTAINS = 'sms_success_response_contains';
    const SMS_SENDER_ID               = 'sms_sender_id';

    // Phase 9.16 — Generic URL / GET SMS driver (placeholder-based).
    const SMS_URL_TEMPLATE            = 'sms_url_template';
    const SMS_URL_USERNAME            = 'sms_url_username';
    const SMS_URL_PASSWORD            = 'sms_url_password';
    const SMS_URL_APIKEY              = 'sms_url_apikey';

    // Dedicated driver for the `send-post.php` SMS service (free-text mode):
    // POST application/x-www-form-urlencoded with APIPass + reciver + text.
    // Selected first when SMS_SENDPOST_URL is set; otherwise the generic
    // URL/HTTP drivers above remain in effect. Token stored plain-text in
    // mod_loyalty_settings (same posture as the other driver credentials).
    const SMS_SENDPOST_URL            = 'sms_sendpost_url';
    const SMS_SENDPOST_APIPASS        = 'sms_sendpost_apipass';

    /**
     * All keys with their default values. Drives:
     *   - Installer::seedDefaultSettings()
     *   - SettingsController write guard (only known keys are accepted)
     */
    public static function defaults()
    {
        return [
            // Phase 11.6 — Seeded from the centralized ModuleMeta::VERSION
            // constant so a release bump touches exactly one file.
            self::MODULE_VERSION              => ModuleMeta::VERSION,
            self::KEEP_DATA_ON_UNINSTALL      => '1',
            self::DEBUG_MODE                  => '0',
            self::BASE_CURRENCY_ID            => '1',
            self::ADMIN_LANGUAGE              => 'english', // Out-of-box default: English (NOT auto)
            self::CRON_ENABLED                => '1',       // Phase 15 — standalone cron on by default
            self::FORCE_RUN_QUEUED            => '0',       // Phase 16 — no pending force run by default
            self::UNIT_NAME                   => '',        // Phase 9.11: blank = bare number, no suffix
            self::CACHED_USD_RATE              => '0',
            self::CACHED_USD_RATE_FETCHED_AT   => '0',
            self::USD_RATE_CACHE_TTL_MINUTES   => '60',
            self::USD_RATE_FEED_STATUS         => '{}',
            // Preserve the original hard-coded 30-day moving average source.
            self::USD_RATE_SOURCE              => 'ma30',
            self::CACHED_USD_RATE_SOURCE       => '',

            self::POINTS_LIFETIME_DAYS        => '365',
            self::POINTS_NEVER_EXPIRE         => '0',

            self::DISCOUNT_CODE_MIN_AMOUNT          => '50000',
            self::DISCOUNT_CODE_LIFETIME_DAYS       => '30',
            self::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS => '[]',

            self::TIER_QUALIFICATION_WINDOW_DAYS => '365',

            // 2% Schmitt-trigger dead-band — standard financial boundary
            // smoothing. Admin-tunable; clamped to a safe range on read.
            self::TIER_THRESHOLD_HYSTERESIS_PERCENT => '2',
            // Default calculation model — Smart Rounding (hysteresis on),
            // matching the module's prior single behaviour.
            self::TIER_CALC_MODEL                   => self::TIER_CALC_MODEL_SMART,
            // Derived per-tier stabilised thresholds (JSON). Empty object
            // until the first evaluation anchors each tier.
            self::TIER_THRESHOLD_STATE              => '{}',

            self::TIER_RECHECK_HOURS          => '24',
            self::EXPIRATION_SWEEP_HOURS      => '6',
            self::DOWNGRADE_WARNING_DAYS_AHEAD => '14',
            self::EXPIRING_SOON_WARNING_DAYS  => '7',

            // Phase 15 — per-job cron intervals (previously hardcoded).
            self::DOWNGRADE_WARNING_HOURS          => '24',
            self::DISCOUNT_CODE_CLEANUP_HOURS      => '24',
            self::EXPIRING_SOON_NOTIFICATION_HOURS => '24',
            self::AUDIT_LOG_PRUNE_HOURS            => '24',
            self::MARKETING_EXPORT_MINUTES         => '5',

            // Optional per-job schedule anchors. Empty = relative interval
            // (default). "HH:MM" switches the job to an anchored wall-clock
            // schedule — see the constant block above.
            self::TIER_RECHECK_ANCHOR               => '',
            self::EXPIRATION_SWEEP_ANCHOR           => '',
            self::DOWNGRADE_WARNING_ANCHOR          => '',
            self::DISCOUNT_CODE_CLEANUP_ANCHOR      => '',
            self::EXPIRING_SOON_NOTIFICATION_ANCHOR => '',
            self::AUDIT_LOG_PRUNE_ANCHOR            => '',

            // Phase 15 — client dashboard display toggles.
            self::SHOW_ACTIVE_CREDITS => '0',  // hidden by default

            // Phase 15 — ALL notifications OFF by default (fresh installs).
            // Prevents a notification storm when an admin first switches
            // rollout to Global and the historical tier assignment runs.
            // The admin opts in per-channel and per-event when ready.
            self::NOTIFY_EMAIL_ENABLED        => '0',
            self::NOTIFY_SMS_ENABLED          => '0',
            // Default: deliver notifications to Active clients only.
            self::NOTIFY_ACTIVE_CLIENTS_ONLY  => '1',
            self::NOTIFY_EVENT_TIER_PROMOTED        => '0',
            self::NOTIFY_EVENT_DOWNGRADE_WARNING    => '0',
            self::NOTIFY_EVENT_EXPIRING_SOON        => '0',
            self::NOTIFY_EVENT_DISCOUNT_CODE_ISSUED => '0',
            // Per-event SMS column — opt-in per event, off by default.
            self::NOTIFY_SMS_EVENT_TIER_PROMOTED        => '0',
            self::NOTIFY_SMS_EVENT_DOWNGRADE_WARNING    => '0',
            self::NOTIFY_SMS_EVENT_EXPIRING_SOON        => '0',
            self::NOTIFY_SMS_EVENT_DISCOUNT_CODE_ISSUED => '0',
            // Editable SMS templates — empty = use built-in localized text.
            self::SMS_TEMPLATE_TIER_PROMOTED        => '',
            self::SMS_TEMPLATE_DOWNGRADE_WARNING    => '',
            self::SMS_TEMPLATE_EXPIRING_SOON        => '',
            self::SMS_TEMPLATE_DISCOUNT_CODE_ISSUED => '',
            self::CLIENT_UI_ENABLED           => '0',

            // Phase 11.2 — Rollout defaults. The Installer overrides
            // ROLLOUT_MODE to 'global' when it detects an existing
            // install upgrading into 11.2 (preserves current behaviour).
            self::ROLLOUT_MODE       => self::ROLLOUT_MODE_DISABLED,
            self::ROLLOUT_CLIENT_IDS => '',
            self::ROLLOUT_GROUP_IDS  => '',

            // Phase 11.3 — Audit logging defaults.
            // Master switch ON by default so a fresh install actually
            // gets audit data (a forensic system that's off by default
            // would defeat the production-safety promise). 90 days
            // covers "debug last week" + "investigate last month's
            // customer complaint" comfortably without bloat.
            self::AUDIT_LOG_ENABLED        => '1',
            self::AUDIT_LOG_RETENTION_DAYS => '90',

            // Phase 11.6 — Custom menu alias. Empty by default →
            // module appears as ModuleMeta::NAME ("Loyalty System")
            // in the WHMCS Addons dropdown.
            self::MENU_ALIAS               => '',

            // Phase 13 — RBAC. Empty assignment map triggers
            // bootstrap mode (any logged-in admin can configure).
            self::RBAC_ASSIGNMENTS         => '{"version":1,"roles":{},"admins":{},"auto_full_access_role_ids":[1]}',

            self::SMS_ENDPOINT_URL            => '',
            self::SMS_HTTP_METHOD             => 'POST',
            self::SMS_PAYLOAD_TEMPLATE        => '{"to":"{recipient}","message":"{message}","from":"{sender}"}',
            self::SMS_HEADERS                 => '{"Content-Type":"application/json"}',
            self::SMS_SUCCESS_RESPONSE_CONTAINS => '"status":"success"',
            self::SMS_SENDER_ID               => '',
            // Phase 9.16 — Generic URL SMS driver defaults
            self::SMS_URL_TEMPLATE            => '',
            self::SMS_URL_USERNAME            => '',
            self::SMS_URL_PASSWORD            => '',
            self::SMS_URL_APIKEY              => '',
            // send-post.php dedicated driver
            self::SMS_SENDPOST_URL            => '',
            self::SMS_SENDPOST_APIPASS        => '',
        ];
    }

    /**
     * Default per-event SMS message text (Persian). Single source of truth
     * used BOTH to pre-fill the editable textareas on the Notifications tab
     * AND as the render-time fallback in NotificationService when the admin
     * has not stored a custom override. Placeholders match the variables the
     * matching email template receives — see the NotificationService event
     * methods. Kept separate from defaults() so the stored value can be a
     * genuine empty string (= "use this default") without ambiguity.
     */
    public static function smsTemplateDefaults()
    {
        return [
            self::SMS_TEMPLATE_TIER_PROMOTED        => 'تبریک! سطح وفاداری شما به {tier_name} ارتقا یافت.',
            self::SMS_TEMPLATE_DOWNGRADE_WARNING    => 'هشدار: سطح {tier_name} شما تا {warning_days} روز دیگر منقضی می‌شود. برای حفظ آن شارژ کنید.',
            self::SMS_TEMPLATE_EXPIRING_SOON        => 'یادآوری: اعتبار وفاداری {amount} تا {days_left} روز دیگر منقضی می‌شود. پیش از آن استفاده کنید.',
            self::SMS_TEMPLATE_DISCOUNT_CODE_ISSUED => 'کد تخفیف وفاداری {code} به مبلغ {amount} آماده استفاده است.',
        ];
    }

    /**
     * Selectable USD-rate sources (feed `source=` value → UI label). Keys
     * are the canonical whitelist mirrored by CurrencyService::ALLOWED_SOURCES;
     * keep the two in sync.
     *
     * @return array<string,string>
     */
    public static function usdRateSourceOptions()
    {
        return [
            'latest' => 'Latest (spot rate)',
            'ma3'    => '3-day average',
            'ma7'    => '7-day average',
            'ma15'   => '15-day average',
            'ma30'   => '30-day average',
            'ma60'   => '60-day average',
        ];
    }

    /**
     * Tier threshold calculation models (value → UI label).
     *
     * @return array<string,string>
     */
    public static function tierCalcModelOptions()
    {
        return [
            self::TIER_CALC_MODEL_SMART  => 'Smart Rounding (default)',
            self::TIER_CALC_MODEL_PERIOD => 'Period Rounding',
        ];
    }

    public static function allKeys()
    {
        return array_keys(self::defaults());
    }

    public static function isKnown($key)
    {
        return array_key_exists($key, self::defaults());
    }
}
