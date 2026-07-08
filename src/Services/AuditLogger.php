<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use WHMCS\Database\Capsule;

/**
 * Phase 11.3 — Unified audit logger.
 *
 * Single source of truth for every state-transition / completed-I/O
 * event the module cares about. Replaces the deprecated file-based
 * Logger (src/Support/Logger.php) wholesale.
 *
 * ─── Two write surfaces ─────────────────────────────────────────
 *
 *   record($eventType, $args)
 *       The primary API. $eventType must be a constant from
 *       AuditEvents (validated). $args is a structured payload
 *       with recognised keys (client_id, related_type, related_id,
 *       amount, message, severity) plus any extra keys which go
 *       into the JSON context column.
 *
 *   exception($throwable, $args)
 *       Convenience wrapper for catch blocks. Records an
 *       'exception.unhandled' event with file/line/trace summary
 *       extracted from the throwable.
 *
 * ─── Master switch ──────────────────────────────────────────────
 *
 * `audit_log_enabled` setting (false → record() short-circuits at
 * line 1 before any DB I/O). Re-checked once per request through a
 * memoised flag so per-call cost stays at one bool comparison.
 *
 * ─── Fail-safe write semantics ──────────────────────────────────
 *
 * Each record() is a single INSERT. No transaction wrap. If the
 * write fails (table locked, DB down, malformed payload), the
 * exception is swallowed — audit failures MUST NOT propagate to
 * business logic. A broken audit log is a degraded state; a broken
 * payment is a refund-worthy bug.
 *
 * ─── Context budget ─────────────────────────────────────────────
 *
 * softTruncateContext() caps the encoded JSON at ~1 KB by dropping
 * '_debug' / '_raw' keys and trimming long strings. The convention
 * is to keep 4–6 high-signal keys per row; this helper enforces it
 * for callers who didn't read the convention.
 */
class AuditLogger
{
    const TABLE = 'mod_loyalty_audit_logs';

    /** Recognised top-level keys in record()'s $args — everything
     *  else is routed into the JSON context column. */
    const STRUCTURED_KEYS = [
        'client_id',
        'related_type',
        'related_id',
        'amount',
        'message',
        'severity',
    ];

    /** Soft cap for the JSON context column. */
    const CONTEXT_MAX_BYTES = 1024;

    /** @var ConfigRepository */
    private $config;

    /** @var bool|null  Memoised master-switch state (per request). */
    private $enabled = null;

    /** @var bool|null  Memoised Debug-Mode state (per request). Phase 15. */
    private $debug = null;

    public function __construct(ConfigRepository $config)
    {
        $this->config = $config;
    }

    // ─── Primary API ──────────────────────────────────────────────

    /**
     * Record a state-transition / completed-I/O event.
     *
     * Master switch off → bails at line 1 with zero DB I/O.
     * Unknown event type → silently dropped (never throws).
     * DB write failure → silently swallowed (never throws).
     *
     * @param string $eventType  A constant from AuditEvents.
     * @param array  $args       Recognised keys: client_id,
     *                           related_type, related_id, amount,
     *                           message, severity. Any other keys
     *                           go into the JSON context column.
     */
    public function record($eventType, array $args = [])
    {
        if (!$this->isEnabled()) {
            return;
        }
        if (!AuditEvents::isKnown($eventType)) {
            // Unknown event types are dropped silently rather than
            // throwing — typo in a caller MUST NOT break the call
            // site. The dropped event is invisible by design; if
            // diagnostics are needed, use the controlled vocabulary.
            return;
        }

        // Phase 15 — Two-tier gate. DEBUG-tier events are written only
        // when Debug Mode is on. Absolute override: any severity=error
        // row is ALWAYS written (failures must never be suppressed),
        // regardless of tier or Debug Mode.
        if (AuditEvents::tierFor($eventType) === 'debug' && !$this->isDebug()) {
            $severity = isset($args['severity']) ? (string) $args['severity'] : 'info';
            if ($severity !== 'error') {
                return;
            }
        }

        try {
            $row = $this->buildRow($eventType, $args);
            Capsule::table(self::TABLE)->insert($row);
        } catch (\Throwable $e) {
            // Audit log failure MUST NOT propagate. Swallow.
            // (No fallback file write — Phase 11.3 requirement is
            // one single clean source of truth.)
        }
    }

    /**
     * Phase 15 — Write a row UNCONDITIONALLY, bypassing both the master
     * switch and the two-tier gate. Reserved for deliberate, audited
     * admin actions that must always leave a trace even when audit
     * logging is otherwise disabled — specifically the "Clear All Logs"
     * marker. Still fail-safe: a write error is swallowed, never thrown.
     */
    public function recordForced($eventType, array $args = [])
    {
        if (!AuditEvents::isKnown($eventType)) {
            return;
        }
        try {
            $row = $this->buildRow($eventType, $args);
            Capsule::table(self::TABLE)->insert($row);
        } catch (\Throwable $e) {
            // Never propagate — same fail-safe contract as record().
        }
    }

    /**
     * Convenience wrapper for catch blocks. Records an
     * 'exception.unhandled' row with file/line + short trace.
     *
     * Optional extra args fold into the context as usual.
     */
    public function exception(\Throwable $e, array $args = [])
    {
        $args = array_merge([
            'severity' => 'error',
            'error'    => $e->getMessage(),
            'class'    => get_class($e),
            'file'     => $this->shortenFile($e->getFile()),
            'line'     => $e->getLine(),
        ], $args);
        $this->record(AuditEvents::EXCEPTION_UNHANDLED, $args);
    }

    // ─── Internals ────────────────────────────────────────────────

    private function isEnabled()
    {
        if ($this->enabled !== null) {
            return $this->enabled;
        }
        try {
            $this->enabled = $this->config->getBool(ConfigKeys::AUDIT_LOG_ENABLED, true);
        } catch (\Throwable $e) {
            // Settings table missing during install / first request →
            // default to enabled so the install itself can be audited.
            $this->enabled = true;
        }
        return $this->enabled;
    }

    /**
     * Phase 15 — Memoised Debug-Mode state. When on, DEBUG-tier events
     * are recorded; when off, only STANDARD-tier events (plus any
     * severity=error row) are written.
     */
    private function isDebug()
    {
        if ($this->debug !== null) {
            return $this->debug;
        }
        try {
            $this->debug = $this->config->getBool(ConfigKeys::DEBUG_MODE, false);
        } catch (\Throwable $e) {
            // Settings unavailable → default to off (production-safe:
            // verbose logging stays disabled until explicitly enabled).
            $this->debug = false;
        }
        return $this->debug;
    }

    /**
     * Force a re-read of the master switch AND Debug-Mode flag on the
     * next record() call. Used by the SettingsController's
     * save-then-render flow so state reflects the just-saved values in
     * the same request.
     */
    public function flushEnabledCache()
    {
        $this->enabled = null;
        $this->debug = null;
    }

    /**
     * Build the tblaccounts-shaped row for INSERT. Splits $args
     * into structured columns + JSON context, applies the soft
     * truncation budget, validates severity.
     */
    private function buildRow($eventType, array $args)
    {
        // Severity validation — drop unknown values back to 'info'.
        $severity = isset($args['severity']) ? (string) $args['severity'] : 'info';
        if (!in_array($severity, ['info', 'warning', 'error'], true)) {
            $severity = 'info';
        }

        $clientId    = $this->intOrNull($args['client_id']    ?? null);
        $relatedType = isset($args['related_type']) ? substr((string) $args['related_type'], 0, 24) : null;
        $relatedId   = $this->intOrNull($args['related_id']   ?? null);
        $amount      = $this->floatOrNull($args['amount']     ?? null);
        $message     = isset($args['message']) ? substr((string) $args['message'], 0, 255) : null;

        // Everything not in STRUCTURED_KEYS becomes context.
        $context = $args;
        foreach (self::STRUCTURED_KEYS as $k) {
            unset($context[$k]);
        }
        $contextJson = $this->softTruncateContext($context);

        return [
            'created_at'   => date('Y-m-d H:i:s'),
            'event_type'   => substr($eventType, 0, 48),
            'severity'     => $severity,
            'client_id'    => $clientId,
            'related_type' => $relatedType,
            'related_id'   => $relatedId,
            'amount'       => $amount,
            'context'      => $contextJson,
            'message'      => $message,
        ];
    }

    /**
     * Encode + trim the context JSON to fit within the 1 KB budget.
     * Drop debug-only keys first, then trim long strings.
     */
    private function softTruncateContext(array $context)
    {
        if (empty($context)) {
            return null;
        }

        // Drop debug-only keys (anything prefixed _debug / _raw).
        foreach (array_keys($context) as $k) {
            if (strncmp((string) $k, '_debug', 6) === 0 || strncmp((string) $k, '_raw', 4) === 0) {
                unset($context[$k]);
            }
        }

        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return null;
        }
        if (strlen($json) <= self::CONTEXT_MAX_BYTES) {
            return $json;
        }

        // Over budget — trim string values to a smaller cap and retry.
        foreach ($context as $k => $v) {
            if (is_string($v) && strlen($v) > 80) {
                $context[$k] = substr($v, 0, 77) . '...';
            }
        }
        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false && strlen($json) <= self::CONTEXT_MAX_BYTES) {
            return $json;
        }

        // Still over budget — last resort: emit a marker context
        // indicating data was dropped, so the admin sees the row
        // but knows the detail is missing.
        return json_encode(['_truncated' => true, 'note' => 'Context exceeded 1KB budget'], JSON_UNESCAPED_UNICODE);
    }

    private function intOrNull($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        $i = (int) $v;
        return $i > 0 ? $i : null;
    }

    private function floatOrNull($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        return round((float) $v, 2);
    }

    /**
     * Strip the absolute module path prefix from a file path so
     * the audit log shows e.g. "src/Services/CreditEngine.php"
     * instead of the full filesystem path.
     */
    private function shortenFile($file)
    {
        $needle = DIRECTORY_SEPARATOR . 'loyaltySystem' . DIRECTORY_SEPARATOR;
        $pos = strpos((string) $file, $needle);
        if ($pos !== false) {
            return substr($file, $pos + strlen($needle));
        }
        return basename((string) $file);
    }
}
