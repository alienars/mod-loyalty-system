<?php

namespace LoyaltySystem\Support;

/**
 * Phase 10.4 — Hardened money math.
 *
 * Every monetary calculation in the discount engine routes through
 * here. Two goals:
 *
 *   1. PRECISION — IEEE-754 floats accumulate errors that, summed
 *      across thousands of invoice line items, can produce 0.01
 *      drifts that diff humans love to escalate. We use bcmath at
 *      4-decimal internal scale whenever the extension is loaded
 *      and fall back to `round(..., 2, PHP_ROUND_HALF_UP)` only
 *      when bcmath is genuinely unavailable. PHP_ROUND_HALF_UP
 *      matches the banker-friendly default WHMCS itself uses
 *      throughout its invoice totals.
 *
 *   2. DETERMINISM — every method is pure. Same inputs → same
 *      output, byte for byte, every run. No locale, no timezone,
 *      no global state. Auditable in a unit test.
 *
 * Two-decimal output is the contract for everything the customer
 * sees on an invoice. Internal accumulation is 4-decimal to keep
 * the rounding error well below the half-cent boundary.
 */
class MoneyMath
{
    /** Internal precision for bcmath ops (keeps rounding error << half-cent). */
    const INTERNAL_SCALE = 6;
    /** Display / persistence precision (matches tblinvoiceitems.amount). */
    const DISPLAY_SCALE = 2;

    /**
     * Compute `$base * ($percent / 100)` and round to 2dp.
     *
     * Cap: the result is always min($base, computed) — a misconfigured
     * 100%+ row physically cannot wipe out the line below zero.
     */
    public static function percentOf($base, $percent)
    {
        $base = self::normalize($base);
        $percent = self::normalize($percent);
        if ((float) $base <= 0 || (float) $percent <= 0) {
            return 0.0;
        }
        if (function_exists('bcdiv') && function_exists('bcmul')) {
            $factor = bcdiv($percent, '100', self::INTERNAL_SCALE);
            $raw    = bcmul($base, $factor, self::INTERNAL_SCALE);
        } else {
            $raw = (string) ((float) $base * ((float) $percent / 100.0));
        }
        $rounded = self::round($raw);
        $baseRounded = self::round($base);
        return min($rounded, $baseRounded);
    }

    /**
     * Safely add two money values without floating-point drift.
     */
    public static function add($a, $b)
    {
        $a = self::normalize($a);
        $b = self::normalize($b);
        if (function_exists('bcadd')) {
            return (float) bcadd($a, $b, self::INTERNAL_SCALE);
        }
        return (float) $a + (float) $b;
    }

    /**
     * Safely subtract: `$a - $b`.
     */
    public static function sub($a, $b)
    {
        $a = self::normalize($a);
        $b = self::normalize($b);
        if (function_exists('bcsub')) {
            return (float) bcsub($a, $b, self::INTERNAL_SCALE);
        }
        return (float) $a - (float) $b;
    }

    /**
     * Round to 2dp using PHP_ROUND_HALF_UP. WHMCS itself rounds
     * invoice totals this way, so we match it to avoid 1-cent
     * disagreements between the discount line and the subtotal.
     */
    public static function round($value)
    {
        return round((float) $value, self::DISPLAY_SCALE, PHP_ROUND_HALF_UP);
    }

    /**
     * Cap a candidate amount at the remaining-balance ceiling.
     * Used by wallet/credit application paths so a customer applying
     * loyalty credit cannot drive an invoice total negative.
     *
     * Returns 0 when $remaining <= 0 (over-paid invoice — no room
     * for further credit application).
     */
    public static function capAtRemaining($candidate, $remaining)
    {
        $candidate = self::round(self::normalize($candidate));
        $remaining = self::round(self::normalize($remaining));
        if ($remaining <= 0) {
            return 0.0;
        }
        if ($candidate <= 0) {
            return 0.0;
        }
        return min($candidate, $remaining);
    }

    /**
     * Format a percentage trimmed of trailing zeros for display.
     * 5.00 → "5", 5.50 → "5.5", 5.55 → "5.55".
     */
    public static function trimPercent($pct)
    {
        $formatted = number_format((float) $pct, 2, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');
        return $trimmed === '' ? '0' : $trimmed;
    }

    private static function normalize($value)
    {
        if (is_string($value)) {
            return trim($value);
        }
        return (string) (float) $value;
    }
}
