<?php

namespace LoyaltySystem\Support;

/**
 * Phase 15 — Client-facing digit localization.
 *
 * Converts ASCII digits (0-9) to Eastern-Arabic / Persian digits (۰-۹)
 * for the Persian (farsi) client experience. Used ONLY on the
 * client-facing loyalty surfaces (dashboard, gamification widget) and
 * applied to DISPLAY strings exclusively.
 *
 * ─── IMPORTANT: never localize machine-read numbers ─────────────────
 *
 * Persian digits MUST NOT be applied to values that are consumed by the
 * browser or server as numbers/identifiers, because the resulting glyphs
 * are not valid in those contexts:
 *   • CSS values   — `style="width: ۵۷%"` breaks layout.
 *   • URL params   — `?page=۲` breaks pagination links.
 *   • data-* attrs — anything later parsed by JS as a number.
 *   • form input   — submitted values must stay ASCII.
 *
 * That is why this is applied surgically at the display "choke points"
 * (the controllers' fmtLoyalty()/daysUntil() helpers and the widget's
 * visible percentage text) rather than as a blanket Smarty output filter.
 */
class DigitLocalizer
{
    /** ASCII → Persian digit map. */
    const MAP = [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ];

    /**
     * Replace every ASCII digit in $value with its Persian equivalent.
     * Non-digit characters (separators, currency suffix, %, -, /, :) are
     * left untouched, so "1,200 تومان" → "۱٬۲۰۰ تومان" cleanly.
     */
    public static function toPersian($value)
    {
        return strtr((string) $value, self::MAP);
    }

    /**
     * Conditional convenience wrapper: localize only when $isFarsi is true,
     * otherwise return the value unchanged. Keeps call sites terse:
     *
     *   return DigitLocalizer::localize($formatted, $this->faDigits);
     */
    public static function localize($value, $isFarsi)
    {
        return $isFarsi ? self::toPersian($value) : (string) $value;
    }

    /**
     * Whether a resolved language code should use Persian digits.
     * Accepts the value returned by Lang::currentLanguage() (already
     * normalized: 'persian' → 'farsi').
     */
    public static function isFarsi($langCode)
    {
        return in_array((string) $langCode, ['farsi', 'persian', 'fa'], true);
    }
}
