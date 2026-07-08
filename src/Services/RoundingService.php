<?php

namespace LoyaltySystem\Services;

/**
 * Magnitude-aware smart rounding.
 *
 * Matches the spec examples:
 *     8,000,000   →   10,000,000   (8M  → 10M)
 *   170,000,000   →  150,000,000   (170M → 150M)
 *   180,000,000   →  200,000,000   (180M → 200M)
 *
 * Algorithm: snap the value to the nearest multiple of 5 in a
 * normalised range where the leading digits sit in [5, 50).
 * That keeps the rounding step ≈ 10% of the value, which feels
 * natural at every order of magnitude.
 */
class RoundingService
{
    /**
     * @param float|int $value
     * @return float
     */
    public function smartRound($value)
    {
        $value = (float) $value;
        if ($value <= 0) {
            return 0.0;
        }

        // Normalise so that $reduced ∈ [5, 50).
        $reduced = $value;
        $exponent = 0;

        while ($reduced >= 50) {
            $reduced /= 10;
            $exponent++;
        }
        while ($reduced < 5) {
            $reduced *= 10;
            $exponent--;
        }

        // Snap to nearest multiple of 5.
        $snapped = round($reduced / 5) * 5;

        return $snapped * pow(10, $exponent);
    }

    /**
     * Period-model rounding: a fine, fixed-step round to the nearest 1,000
     * (i.e. the last three digits become zero). Unlike smartRound(), the step
     * does NOT scale with magnitude — every value snaps to a 1,000 grid. This
     * is the rounding used by the 'period' calculation model, where smoothing
     * comes from the chosen averaging period rather than from coarse snapping
     * or a hysteresis hold.
     *
     * @param float|int $value
     * @return float
     */
    public function periodRound($value)
    {
        $value = (float) $value;
        if ($value <= 0) {
            return 0.0;
        }
        return round($value / 1000) * 1000;
    }

    /**
     * Boundary analysis for the smart-rounding step function.
     *
     * Returns [snapped, lower, upper]: the smart-rounded value plus the
     * half-open RAW interval [lower, upper) that maps to it. A raw value
     * < lower would round to the next-lower snap; a raw value ≥ upper would
     * round to the next-higher snap. Used to drive the hysteresis dead-band.
     *
     * @param float|int $value
     * @return array{0:float,1:float,2:float}
     */
    public function snapBounds($value)
    {
        $value = (float) $value;
        if ($value <= 0) {
            return [0.0, 0.0, 0.0];
        }

        $reduced = $value;
        $exponent = 0;
        while ($reduced >= 50) { $reduced /= 10; $exponent++; }
        while ($reduced < 5)  { $reduced *= 10; $exponent--; }

        $snappedReduced = round($reduced / 5) * 5;
        $scale = pow(10, $exponent);

        return [
            $snappedReduced * $scale,           // snapped value
            ($snappedReduced - 2.5) * $scale,   // lower boundary (inclusive)
            ($snappedReduced + 2.5) * $scale,   // upper boundary (exclusive)
        ];
    }

    /**
     * Schmitt-trigger (hysteresis) stabilisation of a smart-rounded
     * threshold against quantizer chatter.
     *
     * Given the previously published threshold and a freshly converted raw
     * value (min_purchase_usd × current rate), the threshold is HELD while
     * the raw value stays inside a dead-band around the previous threshold's
     * natural snap interval, widened by ±$marginPct. It only re-snaps once
     * the raw value clears the boundary by the margin — so a rate that
     * merely hovers on a snap edge no longer flips the threshold.
     *
     * @param float      $raw       min_purchase_usd × current usd rate
     * @param float|null $previous  last published smart-rounded threshold
     *                              (null/≤0 → first publication, snap live)
     * @param float      $marginPct hysteresis band in percent (e.g. 2.0)
     * @return float
     */
    public function stabilize($raw, $previous, $marginPct)
    {
        $raw = (float) $raw;
        if ($raw <= 0) {
            return 0.0;
        }

        // No history yet → publish the live smart-rounded value.
        if ($previous === null || (float) $previous <= 0) {
            return $this->smartRound($raw);
        }

        $m = max(0.0, (float) $marginPct) / 100.0;
        list($snap, $lo, $hi) = $this->snapBounds((float) $previous);

        // Inside the widened dead-band → hold the previous threshold.
        // (Returning $snap also normalises any stored rounding drift.)
        if ($raw >= $lo * (1.0 - $m) && $raw < $hi * (1.0 + $m)) {
            return $snap;
        }

        // Cleared the boundary by the margin → re-snap to the new level.
        return $this->smartRound($raw);
    }

    /**
     * Format a number with thousands separator and no decimals.
     */
    public function format($value)
    {
        return number_format((float) $value, 0, '.', ',');
    }
}
