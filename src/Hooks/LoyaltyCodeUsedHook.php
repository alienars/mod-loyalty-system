<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 10.8 / Phase 22 hotfix — Mark loyalty discount codes as USED when the
 * invoice they were applied to gets paid.
 *
 * ╔══════════════════════════════════════════════════════════════════════╗
 * ║  WHY THIS HOOK EXISTS                                                ║
 * ║                                                                      ║
 * ║  DiscountCodeIssuer creates every loyalty promotion with             ║
 * ║  `maxuses = 1, uses = 0, applyonce = 'on'`. WHMCS natively rejects   ║
 * ║  any further apply once `uses >= maxuses` — but it only increments   ║
 * ║  `tblpromotions.uses` at completion, leaving a race window where the ║
 * ║  same code can be pasted onto a second unpaid invoice before the     ║
 * ║  first one settles. This hook closes that window: the moment the     ║
 * ║  FIRST invoice carrying our code is paid, we flip the loyalty code   ║
 * ║  to STATUS_USED, and ShoppingCartValidatePromotionHook then rejects  ║
 * ║  any later apply attempt on the sibling invoice.                     ║
 * ╚══════════════════════════════════════════════════════════════════════╝
 *
 * ── Multi-channel detection (Phase 22) ──────────────────────────────────
 * A loyalty code may reach an invoice through TWO independent channels:
 *
 *   (A) Standard shopping-cart checkout — WHMCS records the applied code as
 *       a STRING in `tblorders.promocode` (NOT an integer `promoid`; that
 *       column does not exist in the native schema — this was the SQL bug).
 *
 *   (B) Direct-to-invoice application via a separate custom addon — no order
 *       row exists, so the code only appears inside `tblinvoiceitems`
 *       descriptions. We extract code-shaped tokens ("{clientId}-XXXX") from
 *       those descriptions and resolve them against our own table.
 *
 * Loyalty codes are globally usable (any client may redeem another client's
 * code), so detection must resolve the code STRING directly via
 * findByCode() rather than scoping to the paying client.
 *
 * Safety: ALL WHMCS core tables (tblorders, tblinvoices, tblinvoiceitems) are
 * queried READ-ONLY. The only writes target mod_loyalty_discount_codes. Every
 * error path swallows + logs — a status-flip failure must NEVER block a
 * customer's invoice payment. The ACTIVE → USED transition is idempotent.
 */
class LoyaltyCodeUsedHook
{
    /** @var DiscountCodeRepository */
    private $codes;
    /** @var AuditLogger */
    private $audit;

    /**
     * Loyalty codes are issued as "{clientId}-{token}" (see DiscountCodeIssuer).
     * This pattern extracts such tokens from free-text invoice-item descriptions.
     */
    const CODE_TOKEN_PATTERN = '/\b(\d+-[A-Za-z0-9]{4,})\b/';

    public function __construct(DiscountCodeRepository $codes, AuditLogger $audit)
    {
        $this->codes = $codes;
        $this->audit = $audit;
    }

    /**
     * @param array $vars  WHMCS InvoicePaid payload — `invoiceid` is the
     *                     only key we care about.
     */
    public function handle(array $vars)
    {
        $invoiceId = isset($vars['invoiceid']) ? (int) $vars['invoiceid'] : 0;
        if ($invoiceId <= 0) {
            return;
        }

        try {
            // 1. Confirm the invoice exists (read-only).
            $invoiceExists = Capsule::table('tblinvoices')
                ->where('id', $invoiceId)
                ->exists();
            if (!$invoiceExists) {
                return;
            }

            // 2. Collect candidate promo-code STRINGS from both channels.
            $candidates = $this->collectCandidateCodes($invoiceId);
            if (empty($candidates)) {
                return; // no promo code anywhere on this invoice — nothing to flip
            }

            // 3. Resolve each candidate against our own table and flip ACTIVE → USED.
            foreach ($candidates as $code) {
                $this->redeemIfOurs($code, $invoiceId);
            }
        } catch (\Throwable $e) {
            // NEVER propagate — a state-flip failure must not break the
            // customer's invoice payment.
            $this->audit->exception($e, [
                'related_type' => 'invoice',
                'related_id'   => $invoiceId,
                'hook'         => 'LoyaltyCodeUsedHook',
            ]);
        }
    }

    /**
     * Gather every distinct promo-code string that could be attached to this
     * invoice, across both the cart and direct-to-invoice channels.
     *
     * All queries here are strictly READ-ONLY against native WHMCS tables.
     *
     * @return string[]  deduplicated candidate code strings
     */
    private function collectCandidateCodes($invoiceId)
    {
        $candidates = [];

        // ── Channel A: standard shopping-cart order ──────────────────────
        // `tblorders.promocode` holds the applied code as a STRING. There may
        // be more than one order tied to an invoice; pull them all.
        $orderCodes = Capsule::table('tblorders')
            ->where('invoiceid', $invoiceId)
            ->whereNotNull('promocode')
            ->where('promocode', '!=', '')
            ->pluck('promocode')
            ->all();
        foreach ($orderCodes as $c) {
            $candidates[] = (string) $c;
        }

        // ── Channel B: direct-to-invoice application (custom addon) ──────
        // No order row exists in this path; the code only survives inside the
        // invoice-item descriptions. Extract code-shaped tokens and resolve
        // them by string. Bounded to this invoice's line items.
        $descriptions = Capsule::table('tblinvoiceitems')
            ->where('invoiceid', $invoiceId)
            ->pluck('description')
            ->all();
        foreach ($descriptions as $desc) {
            if ($desc === null || $desc === '') {
                continue;
            }
            if (preg_match_all(self::CODE_TOKEN_PATTERN, (string) $desc, $m)) {
                foreach ($m[1] as $token) {
                    $candidates[] = (string) $token;
                }
            }
        }

        // Dedupe while preserving order; trim stray whitespace.
        $seen = [];
        $out = [];
        foreach ($candidates as $c) {
            $c = trim($c);
            if ($c === '' || isset($seen[$c])) {
                continue;
            }
            $seen[$c] = true;
            $out[] = $c;
        }
        return $out;
    }

    /**
     * If the given code string belongs to us and is currently ACTIVE,
     * transition it to USED and record the audit event. Idempotent: codes
     * that are not ours, or already used/revoked, are left untouched.
     */
    private function redeemIfOurs($code, $invoiceId)
    {
        $codeRow = $this->codes->findByCode($code);
        if (!$codeRow) {
            return; // not issued by us — leave it alone
        }
        if ((string) $codeRow->status !== DiscountCodeRepository::STATUS_ACTIVE) {
            return; // already used or revoked — idempotent no-op
        }

        // Transition ACTIVE → USED. used_at backs the "consumed YYYY-MM-DD"
        // line on the customer-facing history page.
        $this->codes->updateStatus(
            (int) $codeRow->id,
            DiscountCodeRepository::STATUS_USED,
            ['used_at' => date('Y-m-d H:i:s')]
        );

        $this->audit->record(AuditEvents::DISCOUNT_CODE_USED, [
            'client_id'    => isset($codeRow->client_id) ? (int) $codeRow->client_id : null,
            'related_type' => 'invoice',
            'related_id'   => $invoiceId,
            'code'         => (string) $codeRow->code,
            'code_id'      => (int) $codeRow->id,
            'promotion_id' => isset($codeRow->promotion_id) ? (int) $codeRow->promotion_id : null,
        ]);
    }
}
