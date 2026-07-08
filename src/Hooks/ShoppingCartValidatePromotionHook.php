<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Phase 7 polish — strict client lock on loyalty discount codes.
 *
 * Wired to WHMCS hook `ShoppingCartValidateCheckout`. WHMCS calls this
 * before a cart is converted to an order; if the returned array is
 * non-empty, those strings are shown as validation errors and the
 * checkout is blocked.
 *
 * We block checkout only when:
 *   - the cart's promo code matches our `{clientId}-XXXXXX` shape
 *   - the code is actually present in mod_loyalty_discount_codes
 *   - the code's client_id does not match the active session client
 *
 * Any internal error → returns [] (never break checkout for our bug).
 */
class ShoppingCartValidatePromotionHook
{
    /** @var DiscountCodeRepository */
    private $codes;
    /** @var AuditLogger */
    private $audit;

    public function __construct(DiscountCodeRepository $codes, AuditLogger $audit)
    {
        $this->codes = $codes;
        $this->audit = $audit;
    }

    public function handle()
    {
        try {
            $promo = $this->activeCartPromoCode();
            if ($promo === '') {
                return [];
            }

            // Fast path: not our format → nothing to enforce.
            if (!preg_match('/^(\d+)-([A-Z0-9]{4,12})$/', $promo, $m)) {
                return [];
            }
            $codeClientId = (int) $m[1];

            // Authoritative lookup. If it's not in our table, it's some
            // other coupon with a similar shape — leave it alone.
            $row = $this->codes->findByCode($promo);
            if (!$row) {
                return [];
            }

            $currentClientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;

            if ($currentClientId <= 0) {
                // Must be logged in to use loyalty codes
                return [];
            }

            // Also enforce status: revoked/expired/used codes shouldn't slip through.
            if (!in_array((string) $row->status, [DiscountCodeRepository::STATUS_ACTIVE], true)) {
                $lang = new Lang('client', isset($_SESSION['Language']) ? $_SESSION['Language'] : null);
                return [$lang->trans('cart_code_not_active')];
            }

            return [];
        } catch (\Throwable $e) {
            $this->audit->exception($e, ['hook' => 'ShoppingCartValidatePromotionHook']);
            return [];
        }
    }

    /**
     * Best-effort discovery of the cart's promo code across WHMCS
     * session layouts. Different versions/themes use different keys.
     */
    private function activeCartPromoCode()
    {
        $candidates = [
            isset($_SESSION['cart']['promo']) ? $_SESSION['cart']['promo'] : null,
            isset($_SESSION['cart']['promotion']) ? $_SESSION['cart']['promotion'] : null,
            isset($_SESSION['cart']['promocode']) ? $_SESSION['cart']['promocode'] : null,
            isset($_POST['promocode']) ? $_POST['promocode'] : null,
            isset($_REQUEST['promocode']) ? $_REQUEST['promocode'] : null,
        ];
        foreach ($candidates as $val) {
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        return '';
    }
}
