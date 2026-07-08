<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use WHMCS\Database\Capsule;

/**
 * Reads currency state from WHMCS tblcurrencies.
 *
 * Conversion model: every currency stores `rate` relative to the
 * WHMCS default currency (default has rate = 1.000000). To convert
 * X USD into base currency: X × USD.rate.
 *
 * Phase 9.4: getUsdRate() now prefers a LIVE feed
 * (https://billing.pars.host/hosting/feeds/usd.php) which returns
 * { "base_rate": 176350 } JSON. The response is cached in our
 * mod_loyalty_settings table for `usd_rate_cache_ttl_minutes` minutes
 * (default 60) to avoid hammering the upstream endpoint. On feed
 * failure we fall back, in order, to: stale cache → WHMCS configured
 * tblcurrencies.rate → exception.
 */
class CurrencyService
{
    /** Base feed endpoint; the `source=` series is appended per request. */
    const USD_FEED_BASE = 'https://lab.pars.host/usdman/api/rate.php';

    /** Fallback series used when the configured source is missing/invalid. */
    const DEFAULT_SOURCE = 'ma30';

    /**
     * Whitelisted feed sources the admin may select. Mirrors
     * ConfigKeys::usdRateSourceOptions() — keep the two in sync. A value not
     * in this list is never sent to the feed (falls back to DEFAULT_SOURCE),
     * which also keeps the URL injection-safe.
     */
    const ALLOWED_SOURCES = ['latest', 'ma3', 'ma7', 'ma15', 'ma30', 'ma60'];

    /**
     * Sanity guard: a freshly fetched rate that differs from the last stored
     * value by more than this percent (either direction) is treated as bad
     * data — it is ignored, the last good value keeps being used, and the
     * admin is shown a warning. Change this number to adjust the tolerance.
     */
    const MAX_RATE_DEVIATION_PERCENT = 30;

    /** @var ConfigRepository */
    private $config;
    /** @var \stdClass|null */
    private $cachedBase;
    /** @var \stdClass|null */
    private $cachedUsd;
    /** @var float|null Per-request memoisation of the resolved rate */
    private $rateMemo;

    public function __construct(ConfigRepository $config)
    {
        $this->config = $config;
    }

    public function getBaseCurrency()
    {
        if ($this->cachedBase !== null) {
            return $this->cachedBase;
        }

        $configuredId = $this->config->getInt(ConfigKeys::BASE_CURRENCY_ID, 0);
        if ($configuredId > 0) {
            $row = Capsule::table('tblcurrencies')->where('id', $configuredId)->first();
            if ($row) {
                return $this->cachedBase = $row;
            }
        }

        $default = Capsule::table('tblcurrencies')->where('default', 1)->first();
        if ($default) {
            return $this->cachedBase = $default;
        }

        return $this->cachedBase = Capsule::table('tblcurrencies')->orderBy('id')->first();
    }

    public function getUsdCurrency()
    {
        if ($this->cachedUsd !== null) {
            return $this->cachedUsd;
        }
        return $this->cachedUsd = Capsule::table('tblcurrencies')->where('code', 'USD')->first();
    }

    /**
     * @return float Rate of 1 USD expressed in the base currency.
     * @throws \RuntimeException only when no source (live feed, cache, or
     *                           WHMCS configuration) can produce a rate.
     */
    public function getUsdRate()
    {
        if ($this->rateMemo !== null) {
            return $this->rateMemo;
        }

        // 1. Live feed (or fresh cache from a recent fetch)
        $fromFeed = $this->fetchOrReadCachedRate();
        if ($fromFeed !== null && $fromFeed > 0) {
            return $this->rateMemo = $fromFeed;
        }

        // 2. Fall back to WHMCS configured rate
        $usd = $this->getUsdCurrency();
        $base = $this->getBaseCurrency();
        if (!$usd || !$base) {
            throw new \RuntimeException(
                'USD rate unavailable: live feed unreachable AND USD/base currency not configured in WHMCS.'
            );
        }
        if ((int) $usd->id === (int) $base->id) {
            return $this->rateMemo = 1.0;
        }
        return $this->rateMemo = (float) $usd->rate;
    }

    /**
     * Convert USD amount → base-currency amount using today's rate.
     */
    public function usdToBase($amountUsd)
    {
        return ((float) $amountUsd) * $this->getUsdRate();
    }

    public function isUsdConfigured()
    {
        try {
            // Phase 9.4: USD is "configured" when we have ANY rate source —
            // live feed, cached value, or WHMCS native config.
            return $this->getUsdRate() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getBaseSymbol()
    {
        $base = $this->getBaseCurrency();
        return $base ? ($base->suffix ?: $base->prefix ?: $base->code) : '';
    }

    // ─── Phase 9.4: live feed + caching ─────────────────────────────────

    /**
     * Returns a fresh-or-cached USD rate from the pars.host feed.
     * Returns null only when there is no feed response AND no cached value.
     */
    private function fetchOrReadCachedRate()
    {
        $source     = $this->getRateSource();
        $cachedRate = $this->config->getFloat(ConfigKeys::CACHED_USD_RATE, 0.0);
        $cachedAt   = $this->config->getInt(ConfigKeys::CACHED_USD_RATE_FETCHED_AT, 0);
        $cachedSrc  = $this->config->getString(ConfigKeys::CACHED_USD_RATE_SOURCE, '');
        $ttlMinutes = max(1, $this->config->getInt(ConfigKeys::USD_RATE_CACHE_TTL_MINUTES, 60));
        $ttlSeconds = $ttlMinutes * 60;

        // A source switch invalidates the cache: the stored value belongs to a
        // different series, so we must refetch (and skip the deviation guard).
        $sourceChanged = ($cachedSrc !== $source);

        // Cache fresh AND same source → return without hitting the network.
        if (!$sourceChanged && $cachedRate > 0 && $cachedAt > 0 && (time() - $cachedAt) < $ttlSeconds) {
            return $cachedRate;
        }

        // Cache stale, missing, or the source changed — try the upstream feed.
        $fresh = $this->httpFetchRate($source);

        // No usable response (unreachable, non-200, or non-numeric body) →
        // keep the last stored value and flag the feed as unreachable.
        if ($fresh === null) {
            $this->recordFeedStatus('unreachable');
            return $cachedRate > 0 ? $cachedRate : null;
        }

        // Sanity guard: reject a value that differs from the last stored value
        // by more than MAX_RATE_DEVIATION_PERCENT (either direction). Keep the
        // last good value and flag it for the admin. Skipped on the first-ever
        // fetch (no baseline) AND whenever the source just changed (the baseline
        // is a different series, so a large legitimate delta is expected).
        if (!$sourceChanged && $cachedRate > 0) {
            $deviationPct = abs($fresh - $cachedRate) / $cachedRate * 100.0;
            if ($deviationPct > self::MAX_RATE_DEVIATION_PERCENT) {
                $this->recordFeedStatus('rejected', $fresh);
                return $cachedRate; // continue using the last stored value
            }
        }

        // Accept and persist as the new last-good value (tagged with its source).
        $this->writeCache($fresh, $source);
        $this->recordFeedStatus('ok');
        return $fresh;
    }

    private function writeCache($rate, $source)
    {
        try {
            $this->config->set(ConfigKeys::CACHED_USD_RATE, (string) $rate);
            $this->config->set(ConfigKeys::CACHED_USD_RATE_FETCHED_AT, (string) time());
            $this->config->set(ConfigKeys::CACHED_USD_RATE_SOURCE, (string) $source);
        } catch (\Throwable $e) {
            // Cache write failed (e.g. settings table missing during install).
            // Swallow — we still have the fresh value to return.
        }
    }

    /**
     * Persist the latest feed-attempt outcome for the admin health banner.
     * Advisory only — never lets a write failure affect rate resolution.
     *
     * @param string     $state          'ok' | 'unreachable' | 'rejected'
     * @param float|null $rejectedValue   the out-of-range value, when state='rejected'
     */
    private function recordFeedStatus($state, $rejectedValue = null)
    {
        try {
            $status = ['state' => $state, 'at' => time()];
            if ($rejectedValue !== null) {
                $status['value'] = (float) $rejectedValue;
            }
            $this->config->set(ConfigKeys::USD_RATE_FEED_STATUS, $status);
        } catch (\Throwable $e) {
            // Non-fatal — the status row is purely informational.
        }
    }

    /**
     * Admin-facing feed health snapshot:
     *   rate           — last successfully stored value (base currency per $1)
     *   fetched_at      — unix ts of that last successful store (0 = never)
     *   state           — latest attempt: 'ok' | 'unreachable' | 'rejected'
     *   state_at        — unix ts of that latest attempt
     *   rejected_value  — the out-of-range value when state='rejected', else null
     *
     * @return array
     */
    public function getFeedStatus()
    {
        $status = $this->config->getJson(ConfigKeys::USD_RATE_FEED_STATUS, []);
        if (!is_array($status)) {
            $status = [];
        }
        return [
            'rate'           => $this->config->getFloat(ConfigKeys::CACHED_USD_RATE, 0.0),
            'fetched_at'     => $this->config->getInt(ConfigKeys::CACHED_USD_RATE_FETCHED_AT, 0),
            'state'          => isset($status['state']) ? (string) $status['state'] : 'ok',
            'state_at'       => isset($status['at']) ? (int) $status['at'] : 0,
            'rejected_value' => isset($status['value']) ? (float) $status['value'] : null,
            // The averaging period currently driving the cached rate.
            'source'         => $this->getRateSource(),
        ];
    }

    /**
     * The USD-rate source (averaging period) currently in force, validated
     * against ALLOWED_SOURCES. Any unknown/missing value falls back to
     * DEFAULT_SOURCE, so a corrupt setting can never break rate resolution
     * nor inject an arbitrary `source=` into the feed URL.
     *
     * @return string
     */
    public function getRateSource()
    {
        $s = strtolower(trim($this->config->getString(ConfigKeys::USD_RATE_SOURCE, self::DEFAULT_SOURCE)));
        return in_array($s, self::ALLOWED_SOURCES, true) ? $s : self::DEFAULT_SOURCE;
    }

    /** Build the feed URL for a (already whitelisted) source. */
    private function feedUrl($source)
    {
        return self::USD_FEED_BASE . '?source=' . rawurlencode($source);
    }

    /**
     * Live, cache-bypassing fetch of a single source's current rate — used by
     * the admin preview/compare panel so the admin can see what each averaging
     * period returns before committing to one. Does NOT touch the cache, the
     * memoised rate, or the feed-status record. Returns the float rate, or null
     * when the source is invalid or the feed is unreachable.
     *
     * @param string $source
     * @return float|null
     */
    public function probeSource($source)
    {
        $source = strtolower(trim((string) $source));
        if (!in_array($source, self::ALLOWED_SOURCES, true)) {
            return null;
        }
        return $this->httpFetchRate($source);
    }

    /**
     * Single HTTP GET to the pars.host USD feed for the given source (defaults
     * to the configured one). Returns the float `base_rate` from the JSON
     * response, or null on any failure.
     *
     * @param string|null $source
     * @return float|null
     */
    private function httpFetchRate($source = null)
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $source = ($source !== null) ? $source : $this->getRateSource();
        $ch = curl_init($this->feedUrl($source));
        if (!$ch) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'LoyaltySystem/1.0 WHMCS Addon',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 2,
        ]);

        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $code !== 200 || $body === '') {
            return null;
        }

        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            return null;
        }

        // Accept top-level or nested under "data"/"result"
        $candidates = [
            isset($data['base_rate']) ? $data['base_rate'] : null,
            (isset($data['data']) && is_array($data['data']) && isset($data['data']['base_rate']))
                ? $data['data']['base_rate'] : null,
            (isset($data['result']) && is_array($data['result']) && isset($data['result']['base_rate']))
                ? $data['result']['base_rate'] : null,
        ];
        foreach ($candidates as $val) {
            // Must be a clean numeric value — reject strings with junk, arrays,
            // booleans, etc. (is_numeric rejects "176350abc", accepts "176350").
            if ($val === null || !is_numeric($val)) continue;
            $rate = (float) $val;
            if ($rate > 0) {
                return $rate;
            }
        }
        return null;
    }
}
