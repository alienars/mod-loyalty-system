<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\DiscountCodeException;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 7 — Issues a one-time, fixed-amount, client-locked discount
 * code backed by the client's loyalty credit.
 *
 *   issue($clientId, $amount):
 *     1. Validate amount range against settings
 *     2. Validate amount ≤ available balance
 *     3. Atomic in one DB transaction:
 *        a. CreditEngine::consume() — FIFO + locked
 *        b. Generate unique {clientId}-XXXXXX code
 *        c. INSERT into tblpromotions (WHMCS native)
 *        d. INSERT into mod_loyalty_discount_codes (our log)
 *
 *   Code format: {clientId}-{6 uppercase alphanum}
 *   Promotion shape:
 *     type=Fixed Amount, applyonce=on, maxuses=1, existingclient=on,
 *     appliesto=<settings whitelist>, expirationdate=NOW()+lifetime
 *
 *   Client locking is enforced via:
 *     - existingclient=on (only logged-in clients can redeem)
 *     - {clientId}- prefix + ShoppingCartValidatePromotionHook
 *       which compares cart-session client to code's client_id
 */
class DiscountCodeIssuer
{
    const MAX_CODE_GEN_ATTEMPTS = 20;

    /** @var CreditEngine */
    private $engine;
    /** @var ConfigRepository */
    private $config;
    /** @var DiscountCodeRepository */
    private $codes;
    /** @var AuditLogger */
    private $audit;
    /** @var NotificationService|null Optional — wired in Phase 8. */
    private $notifications;

    public function __construct(
        CreditEngine $engine,
        ConfigRepository $config,
        DiscountCodeRepository $codes,
        AuditLogger $audit,
        NotificationService $notifications = null
    ) {
        $this->engine = $engine;
        $this->config = $config;
        $this->codes = $codes;
        $this->audit = $audit;
        $this->notifications = $notifications;
    }

    /**
     * @return object {id, code, promotion_id, amount, valid_until, eligible_product_ids}
     *
     * @throws DiscountCodeException        configuration / validation failure
     * @throws InsufficientCreditException  balance below requested amount
     */
    public function issue($clientId, $amount)
    {
        $clientId = (int) $clientId;
        $amount = round((float) $amount, 2);

        if (!is_numeric($amount) || $amount <= 0) {
            throw new DiscountCodeException('amount_invalid');
        }

        $min = (float) $this->config->getFloat(ConfigKeys::DISCOUNT_CODE_MIN_AMOUNT, 0);
        if ($amount < $min) {
            throw new DiscountCodeException('amount_too_low');
        }

        $balance = $this->engine->availableBalance($clientId);
        if ($amount > $balance) {
            throw new InsufficientCreditException(
                sprintf('Need %.2f, have %.2f.', $amount, $balance),
                $amount,
                $balance
            );
        }

        $eligibleProducts = $this->eligibleProductIds();
        if (empty($eligibleProducts)) {
            throw new DiscountCodeException('no_products_configured');
        }

        $lifetimeDays = max(1, (int) $this->config->getInt(ConfigKeys::DISCOUNT_CODE_LIFETIME_DAYS, 30));

        $result = Capsule::connection()->transaction(function () use ($clientId, $amount, $eligibleProducts, $lifetimeDays) {
            // 1. FIFO consume
            $spendTxId = $this->engine->consume(
                $clientId,
                $amount,
                'discount_code',
                null,
                'Discount code generation'
            );

            // 2. Unique code
            $code = $this->generateUniqueCode($clientId);

            // 3. WHMCS promotion
            // Phase 9.4.1 — Two hard lessons from UAT on this host:
            //
            //  (a) SCHEMA: this WHMCS install's tblpromotions does NOT
            //      have requires/requireslength/requiresperiod/upgradeconfig
            //      columns. WHMCS schema drifts between versions, so we
            //      now only write the columns that are universal across
            //      every modern WHMCS release for a Fixed Amount, one-shot,
            //      existing-client coupon. We never ALTER core WHMCS tables.
            //
            //  (b) DATES: the previous attempt produced a Jalali payload
            //      (۱۴۰۵/۰۳/۱۲) because some host-level locale hook was
            //      reinterpreting any "date-like" string. MySQL only
            //      accepts pure-Gregorian YYYY-MM-DD with ASCII digits and
            //      "-" separators. We sidestep every WHMCS / Carbon /
            //      locale path by building the strings with gmdate() — a
            //      pure C function with no locale awareness — fed by
            //      integer Unix timestamps.
            $startTs   = time();
            $expiryTs  = $startTs + (max(1, (int) $lifetimeDays) * 86400);
            $startDate = gmdate('Y-m-d', $startTs);
            $expiryDate = gmdate('Y-m-d', $expiryTs);

            $promoData = [
                'code'           => (string) $code,
                'type'           => 'Fixed Amount',
                'value'          => number_format((float) $amount, 2, '.', ''),
                'appliesto'      => (string) implode(',', array_map('intval', $eligibleProducts)),
                'startdate'      => $startDate,
                'expirationdate' => $expiryDate,
                'maxuses'        => 1,
                'uses'           => 0,
                'applyonce'      => 'on',
                'existingclient' => 'on',
                'notes'          => "Loyalty discount code for client #{$clientId} (one-time, transferable gift code)",
            ];

            try {
                $promotionId = (int) Capsule::table('tblpromotions')->insertGetId($promoData);
            } catch (\Throwable $e) {
                $this->audit->exception($e, [
                    'client_id' => $clientId,
                    'amount'    => $amount,
                    'code'      => $code,
                    'stage'     => 'tblpromotions_insert',
                ]);
                throw $e;
            }

            // 4. Our log
            $validUntil = $expiryDate . ' 23:59:59';
            $now = date('Y-m-d H:i:s');
            $codeId = $this->codes->insert([
                'client_id'             => $clientId,
                'promotion_id'          => $promotionId,
                'code'                  => $code,
                'amount'                => $amount,
                'spend_transaction_id'  => $spendTxId,
                'valid_until'           => $validUntil,
                'eligible_product_ids'  => json_encode($eligibleProducts),
                'status'                => DiscountCodeRepository::STATUS_ACTIVE,
                'used_at'               => null,
                'created_at'            => $now,
            ]);

            $this->audit->record(AuditEvents::DISCOUNT_CODE_ISSUED, [
                'client_id'    => $clientId,
                'amount'       => $amount,
                'related_type' => 'discount_code',
                'related_id'   => $codeId,
                'code'         => $code,
                'promotion_id' => $promotionId,
                'valid_until'  => $validUntil,
            ]);

            return (object) [
                'id'                   => $codeId,
                'code'                 => $code,
                'promotion_id'         => $promotionId,
                'amount'               => $amount,
                'valid_until'          => $validUntil,
                'eligible_product_ids' => $eligibleProducts,
                'spend_transaction_id' => $spendTxId,
            ];
        });

        // Phase 8: fire notification AFTER commit so the email/SMS only
        // goes out for a successfully-issued code.
        if ($this->notifications && $result) {
            try {
                $this->notifications->discountCodeIssued((int) $clientId, $result);
            } catch (\Throwable $e) {
                $this->audit->exception($e, [
                    'related_type' => 'discount_code',
                    'related_id'   => (int) $result->id,
                    'stage'        => 'discount_code_notification',
                ]);
            }
        }

        return $result;
    }

    /**
     * Revoke a previously-issued code: delete the WHMCS promotion +
     * flip our record to 'revoked'. The originally-consumed credit is
     * NOT restored (per the non-refundability rule).
     *
     * @return bool true on success, false if already revoked/used.
     */
    public function revoke($codeId, $reason = null)
    {
        return Capsule::connection()->transaction(function () use ($codeId, $reason) {
            $row = $this->codes->find($codeId);
            if (!$row) {
                throw new DiscountCodeException('not_found');
            }
            if (in_array($row->status, [DiscountCodeRepository::STATUS_REVOKED, DiscountCodeRepository::STATUS_USED], true)) {
                return false;
            }

            // Delete the WHMCS promotion so it can no longer be redeemed.
            Capsule::table('tblpromotions')
                ->where('id', (int) $row->promotion_id)
                ->delete();

            $this->codes->updateStatus(
                (int) $row->id,
                DiscountCodeRepository::STATUS_REVOKED,
                ['used_at' => null]
            );

            $this->audit->record(AuditEvents::DISCOUNT_CODE_REVOKED, [
                'client_id'    => isset($row->client_id) ? (int) $row->client_id : null,
                'related_type' => 'discount_code',
                'related_id'   => (int) $row->id,
                'code'         => $row->code,
                'reason'       => $reason,
            ]);
            return true;
        });
    }

    // ────────────────────────────────────────────────────────────────────

    private function eligibleProductIds()
    {
        // Phase 9.1: format-agnostic reader (handles both legacy JSON and
        // the new comma-separated string emitted by the select2 UI).
        return $this->config->getIdList(ConfigKeys::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS, []);
    }

    private function generateUniqueCode($clientId)
    {
        for ($attempt = 0; $attempt < self::MAX_CODE_GEN_ATTEMPTS; $attempt++) {
            $suffix = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            $code = $clientId . '-' . $suffix;

            $existsInOurs = $this->codes->codeExists($code);
            $existsInWhmcs = Capsule::table('tblpromotions')->where('code', $code)->exists();
            if (!$existsInOurs && !$existsInWhmcs) {
                return $code;
            }
        }
        throw new DiscountCodeException('code_generation_failed');
    }
}
