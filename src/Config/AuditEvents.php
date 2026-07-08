<?php

namespace LoyaltySystem\Config;

/**
 * Phase 11.3 — Controlled vocabulary for audit event types.
 *
 * Every `AuditLogger::record()` call must use one of the constants below.
 * Adding a new event type means adding a constant here AND adding the
 * raw string to {@see self::all()} so the admin UI's filter dropdown
 * can offer it.
 *
 * ─── Naming convention ──────────────────────────────────────────────
 *
 *   <domain>.<verb_past_tense>
 *
 *   domain      → credit | tier | discount_code | notification |
 *                 invoice | rollout | cron | exception
 *   verb        → past-tense indicative of what completed
 *                 (NOT "earn_attempt" — only completed transitions)
 *
 * ─── Naming discipline ──────────────────────────────────────────────
 *
 * Each event must be a STATE TRANSITION or COMPLETED I/O. Not a
 * progress checkpoint, not "entered method X", not "about to do Y".
 * If the audit log would still be useful with this row absent, the
 * row shouldn't be written.
 *
 * @see \LoyaltySystem\Services\AuditLogger
 */
class AuditEvents
{
    // ─── Credit ledger ────────────────────────────────────────────
    /** Points awarded on a paid invoice. amount = points awarded. */
    const CREDIT_EARNED   = 'credit.earned';
    /** Credit applied to an invoice. amount = amount applied. */
    const CREDIT_SPENT    = 'credit.spent';
    /** Invoice cancelled/refunded → credit restored. amount = refund. */
    const CREDIT_REFUNDED = 'credit.refunded';
    /** Bucket auto-expired by the sweep cron. amount = expired amount. */
    const CREDIT_EXPIRED  = 'credit.expired';
    /** Admin-side manual credit adjustment (Manage Credit page). */
    const CREDIT_ADJUSTED = 'credit.adjusted';
    /** Admin converted WHMCS Wallet balance to Loyalty Credit. */
    const CREDIT_CONVERTED_FROM_WALLET = 'credit.converted_from_wallet';

    // ─── Tier engine ──────────────────────────────────────────────
    /** Per-client evaluation completed with NO change. severity=info. Written rarely — primarily for failed evals. */
    const TIER_EVALUATED        = 'tier.evaluated';
    /**
     * Tier moved up. RETAINED in the vocabulary so pre-existing historical
     * rows stay valid (isKnown) and filterable in the admin UI, but NO LONGER
     * WRITTEN: emission was removed to stop cron/bulk sweeps flooding the log.
     * The per-client change trail lives in mod_loyalty_tier_history.
     */
    const TIER_PROMOTED         = 'tier.promoted';
    /** Tier moved down. RETAINED for historical rows; no longer written (see TIER_PROMOTED). */
    const TIER_DEMOTED          = 'tier.demoted';
    /** "You'll lose this tier in N days" warning was queued/sent. */
    const TIER_DOWNGRADE_WARNED = 'tier.downgrade_warned';

    // ─── Discount codes ───────────────────────────────────────────
    /** Client converted loyalty credit into a coupon. */
    const DISCOUNT_CODE_ISSUED  = 'discount_code.issued';
    /** Coupon was redeemed on a paid invoice. */
    const DISCOUNT_CODE_USED    = 'discount_code.used';
    /** Cron / admin revoked an active code. */
    const DISCOUNT_CODE_REVOKED = 'discount_code.revoked';
    /** Cron sweep marked a code expired (past valid_until). */
    const DISCOUNT_CODE_EXPIRED = 'discount_code.expired';

    // ─── Notifications (one row per dispatch) ─────────────────────
    const NOTIFICATION_EMAIL_SENT   = 'notification.email_sent';
    const NOTIFICATION_EMAIL_FAILED = 'notification.email_failed';
    const NOTIFICATION_SMS_SENT     = 'notification.sms_sent';
    const NOTIFICATION_SMS_FAILED   = 'notification.sms_failed';

    // ─── Invoice settlement ───────────────────────────────────────
    /** Loyalty credit fully settled an invoice → Paid via mod_loyaltysystem gateway. */
    const INVOICE_LOYALTY_SETTLED = 'invoice.loyalty_settled';

    // ─── Rollout admin actions ────────────────────────────────────
    /** Admin changed rollout_mode. context: from, to. */
    const ROLLOUT_MODE_CHANGED  = 'rollout.mode_changed';
    /** Admin edited the specific-clients or client-groups list. */
    const ROLLOUT_SCOPE_CHANGED = 'rollout.scope_changed';

    // ─── Cron lifecycle ───────────────────────────────────────────
    /** One row per scheduled job per run. context: stats, duration_ms. */
    const CRON_JOB_COMPLETED = 'cron.job_completed';
    /** A scheduled job threw — usually paired with exception.unhandled. */
    const CRON_JOB_FAILED    = 'cron.job_failed';
    /** Standalone cron.php dispatcher finished a tick. context: jobs_run, duration_ms, results. */
    const CRON_DISPATCH_COMPLETED = 'cron.dispatch_completed';
    /** Standalone cron.php dispatcher crashed before/while running jobs. */
    const CRON_DISPATCH_FAILED    = 'cron.dispatch_failed';

    // ─── Audit log self-administration ────────────────────────────
    /**
     * A Full Administrator truncated the entire audit log via the
     * "Clear All" button. context: admin_id, deleted_count. severity
     * = warning. Written AFTER the truncate (it is the first row of
     * the freshly-cleared table) and bypasses the master switch so a
     * destructive admin action is never untraceable.
     */
    const AUDIT_LOG_CLEARED = 'audit.log_cleared';

    // ─── Catch-all for unhandled exceptions ───────────────────────
    /**
     * Any catch (\Throwable) bubble that should be admin-visible.
     * context: error, file, line, trace_summary.
     */
    const EXCEPTION_UNHANDLED = 'exception.unhandled';

    // ─── Phase 12 — Marketing segmentation & export ───────────────
    /**
     * A marketing segment was exported to CSV. context: filter
     * payload, row count, admin_id, file_path (for background jobs)
     * or 'streamed' for immediate downloads. Critical for GDPR
     * data-subject-access requests and internal accountability.
     */
    const MARKETING_SEGMENT_EXPORTED = 'marketing.segment_exported';

    // ─── Phase 13 — RBAC ──────────────────────────────────────────
    /**
     * An admin granted or revoked scopes on a role / specific admin.
     * context: subject_type ('role'|'admin'), subject_id, scopes_added,
     * scopes_removed, admin_id (the actor).
     */
    const RBAC_PERMISSIONS_CHANGED = 'rbac.permissions_changed';
    /**
     * An admin attempted to reach a controller/action without the
     * required scope. context: admin_id, attempted_action,
     * required_scope, role_id. severity = warning.
     */
    const RBAC_ACCESS_DENIED = 'rbac.access_denied';

    /**
     * @return string[] All known event-type strings, for the admin UI
     *                  filter dropdown + validator.
     */
    public static function all()
    {
        return [
            self::CREDIT_EARNED,
            self::CREDIT_SPENT,
            self::CREDIT_REFUNDED,
            self::CREDIT_EXPIRED,
            self::CREDIT_ADJUSTED,
            self::CREDIT_CONVERTED_FROM_WALLET,
            self::TIER_EVALUATED,
            self::TIER_PROMOTED,
            self::TIER_DEMOTED,
            self::TIER_DOWNGRADE_WARNED,
            self::DISCOUNT_CODE_ISSUED,
            self::DISCOUNT_CODE_USED,
            self::DISCOUNT_CODE_REVOKED,
            self::DISCOUNT_CODE_EXPIRED,
            self::NOTIFICATION_EMAIL_SENT,
            self::NOTIFICATION_EMAIL_FAILED,
            self::NOTIFICATION_SMS_SENT,
            self::NOTIFICATION_SMS_FAILED,
            self::INVOICE_LOYALTY_SETTLED,
            self::ROLLOUT_MODE_CHANGED,
            self::ROLLOUT_SCOPE_CHANGED,
            self::CRON_JOB_COMPLETED,
            self::CRON_JOB_FAILED,
            self::CRON_DISPATCH_COMPLETED,
            self::CRON_DISPATCH_FAILED,
            self::AUDIT_LOG_CLEARED,
            self::EXCEPTION_UNHANDLED,
            self::MARKETING_SEGMENT_EXPORTED,
            self::RBAC_PERMISSIONS_CHANGED,
            self::RBAC_ACCESS_DENIED,
        ];
    }

    /**
     * Whether a given string is a known, accepted event type.
     */
    public static function isKnown($eventType)
    {
        return in_array((string) $eventType, self::all(), true);
    }

    // ─── Two-tier logging classification (Phase 15) ────────────────
    //
    // STANDARD tier  → logged whenever audit logging is enabled.
    // DEBUG tier     → logged ONLY when Debug Mode is also enabled.
    //
    // Rule of thumb: anything that moves credit, changes a tier, is an
    // admin/config/security action, or is a FAILURE stays STANDARD.
    // Only high-frequency routine "success/heartbeat" events are DEBUG.
    // (An absolute override in AuditLogger also forces any severity=error
    //  row through regardless of tier — failures are never suppressed.)

    /**
     * Event types recorded ONLY in Debug Mode. Single source of truth
     * for the tier gate in AuditLogger::record(). Everything NOT in
     * this list is STANDARD tier.
     *
     * @return string[]
     */
    public static function debugTier()
    {
        return [
            self::TIER_EVALUATED,           // per-client "evaluated, no change" — highest churn
            self::DISCOUNT_CODE_EXPIRED,    // routine automated housekeeping
            self::NOTIFICATION_EMAIL_SENT,  // routine success (failures stay STANDARD)
            self::NOTIFICATION_SMS_SENT,    // routine success (failures stay STANDARD)
            self::CRON_JOB_COMPLETED,       // routine per-job success
            self::CRON_DISPATCH_COMPLETED,  // every dispatcher tick — biggest bloat source
        ];
    }

    /**
     * Tier for a given event type: 'debug' or 'standard'.
     */
    public static function tierFor($eventType)
    {
        return in_array((string) $eventType, self::debugTier(), true) ? 'debug' : 'standard';
    }

    /**
     * @return string[] Per-domain grouping for the admin filter dropdown.
     */
    public static function groups()
    {
        return [
            'credit'        => [
                self::CREDIT_EARNED,
                self::CREDIT_SPENT,
                self::CREDIT_REFUNDED,
                self::CREDIT_EXPIRED,
                self::CREDIT_ADJUSTED,
                self::CREDIT_CONVERTED_FROM_WALLET,
            ],
            'tier'          => [
                self::TIER_EVALUATED,
                self::TIER_PROMOTED,
                self::TIER_DEMOTED,
                self::TIER_DOWNGRADE_WARNED,
            ],
            'discount_code' => [
                self::DISCOUNT_CODE_ISSUED,
                self::DISCOUNT_CODE_USED,
                self::DISCOUNT_CODE_REVOKED,
                self::DISCOUNT_CODE_EXPIRED,
            ],
            'notification'  => [
                self::NOTIFICATION_EMAIL_SENT,
                self::NOTIFICATION_EMAIL_FAILED,
                self::NOTIFICATION_SMS_SENT,
                self::NOTIFICATION_SMS_FAILED,
            ],
            'invoice'       => [
                self::INVOICE_LOYALTY_SETTLED,
            ],
            'rollout'       => [
                self::ROLLOUT_MODE_CHANGED,
                self::ROLLOUT_SCOPE_CHANGED,
            ],
            'cron'          => [
                self::CRON_JOB_COMPLETED,
                self::CRON_JOB_FAILED,
                self::CRON_DISPATCH_COMPLETED,
                self::CRON_DISPATCH_FAILED,
            ],
            'audit'         => [
                self::AUDIT_LOG_CLEARED,
            ],
            'exception'     => [
                self::EXCEPTION_UNHANDLED,
            ],
            'marketing'     => [
                self::MARKETING_SEGMENT_EXPORTED,
            ],
            'rbac'          => [
                self::RBAC_PERMISSIONS_CHANGED,
                self::RBAC_ACCESS_DENIED,
            ],
        ];
    }
}
