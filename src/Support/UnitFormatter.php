<?php

namespace LoyaltySystem\Support;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;

/**
 * Phase 9.11 — single source of truth for loyalty-amount formatting.
 *
 * Replaces the per-controller fmtLoyalty() helpers that each had their
 * own copy of "round → number_format → append currency suffix" logic.
 * Now every surface (client widget, client dashboard, admin reports,
 * admin manage credit, admin tier paths) calls UnitFormatter::format()
 * and gets the same output, controlled by ONE admin setting:
 *
 *   ConfigKeys::UNIT_NAME  (default: '')
 *     - empty   → "100"
 *     - "Credit" → "100 Credit"
 *     - "تومان"  → "100 تومان"
 *
 * Behavior contract:
 *   - Always integer-rounded (loyalty amounts are conceptually points).
 *   - Always `number_format($n, 0)` with thousands separators.
 *   - Single trailing space before the unit, only when unit is non-empty.
 *   - Trims defensively so leading/trailing whitespace on the setting
 *     value (an easy admin mistake) doesn't leak into the UI.
 */
class UnitFormatter
{
    /** @var string|null In-memory cached unit name per request. */
    private static $cachedUnit;

    /**
     * Format a loyalty amount using the admin-configured unit suffix.
     *
     * @param mixed $amount   Numeric value (float|int|string-numeric).
     * @param ConfigRepository|null $config  Optional — when omitted we
     *                                       reuse the per-request cache,
     *                                       which must have been primed
     *                                       by at least one earlier call
     *                                       passing $config. If neither
     *                                       is available the unit is '' .
     */
    public static function format($amount, ConfigRepository $config = null)
    {
        $unit = self::resolveUnit($config);
        $rounded = (int) round((float) $amount);
        $formatted = number_format($rounded, 0);
        return $unit !== '' ? $formatted . ' ' . $unit : $formatted;
    }

    /**
     * Direct accessor for the unit string (used by views that need the
     * raw suffix without rendering an amount, e.g. table column heads).
     */
    public static function unit(ConfigRepository $config = null)
    {
        return self::resolveUnit($config);
    }

    /** Reset the per-request cache (test hook / settings save). */
    public static function clearCache()
    {
        self::$cachedUnit = null;
    }

    private static function resolveUnit(ConfigRepository $config = null)
    {
        if (self::$cachedUnit !== null) {
            return self::$cachedUnit;
        }
        if ($config === null) {
            return ''; // No source yet — bare number is safer than wrong suffix.
        }
        $raw = (string) $config->getString(ConfigKeys::UNIT_NAME, '');
        return self::$cachedUnit = trim($raw);
    }
}
