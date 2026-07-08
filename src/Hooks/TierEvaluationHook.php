<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Services\TierEngine;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Phase 9.13 — Real-time tier evaluation triggered by WHMCS credit-
 * balance changes. Closes the cron-latency exploit window where a
 * client could park funds in their WHMCS wallet just long enough for
 * the daily cron to grant them a higher tier, then immediately
 * withdraw and keep that tier for up to TIER_RECHECK_HOURS afterward.
 *
 * Triggers a `TierEngine::evaluateClient($clientId)` call inline with
 * the WHMCS event. Because the engine's evaluateClient() does NOT
 * consult `next_evaluation_at` (that gate is internal to the cron's
 * `recalcDueClients()` batch query), this call evaluates strictly
 * against live `tblclients.credit` and live in-window spend, writing
 * any tier change in the same request.
 *
 * Designed to be ultra-defensive: every failure mode is caught and
 * logged, never re-thrown — a tier-eval problem MUST NOT break the
 * underlying WHMCS payment/refund/credit flow.
 */
class TierEvaluationHook
{
    /** @var TierEngine */
    private $engine;
    /** @var AuditLogger */
    private $audit;

    public function __construct(TierEngine $engine, AuditLogger $audit)
    {
        $this->engine = $engine;
        $this->audit = $audit;
    }

    /**
     * Run an instant tier re-eval for the given client.
     *
     * @param int    $clientId  WHMCS client id.
     * @param string $trigger   Free-form label for audit (e.g. "AddCredit",
     *                          "InvoicePaid", "InvoiceRefunded").
     */
    public function handle($clientId, $trigger = 'unknown')
    {
        $clientId = (int) $clientId;
        if ($clientId <= 0) {
            return;
        }

        try {
            $result = $this->engine->evaluateClient($clientId);
            if (!empty($result['changed'])) {
                $direction = $result['direction'] ?? null;
                // tier.promoted / tier.demoted are intentionally no longer
                // recorded (removed to stop cron/bulk audit-log flooding — the
                // authoritative per-client trail lives in mod_loyalty_tier_history).
                // The rare same-rank change (direction neither 'up' nor 'down')
                // still emits its debug-tier tier.evaluated row, unchanged.
                if ($direction !== 'up' && $direction !== 'down') {
                    $this->audit->record(AuditEvents::TIER_EVALUATED, [
                        'client_id'    => $clientId,
                        'related_type' => 'tier',
                        'related_id'   => isset($result['to_tier_id']) ? (int) $result['to_tier_id'] : null,
                        'trigger'      => $trigger,
                        'from_tier_id' => $result['from_tier_id'] ?? null,
                        'to_tier_id'   => $result['to_tier_id'] ?? null,
                        'method'       => $result['method'] ?? null,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Never propagate. A tier-eval failure must not break the
            // upstream WHMCS payment/refund flow.
            $this->audit->exception($e, [
                'client_id' => $clientId,
                'trigger'   => $trigger,
                'hook'      => 'TierEvaluationHook',
            ]);
        }
    }
}
