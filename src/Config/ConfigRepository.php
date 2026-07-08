<?php

namespace LoyaltySystem\Config;

use WHMCS\Database\Capsule;

/**
 * Type-safe accessor for mod_loyalty_settings.
 * Caches all rows in-process on first read.
 */
class ConfigRepository
{
    /** @var array<string,string> */
    private $cache = [];
    /** @var bool */
    private $loaded = false;

    public function get($key, $default = null)
    {
        $this->loadAll();
        return array_key_exists($key, $this->cache) ? $this->cache[$key] : $default;
    }

    public function getString($key, $default = '')
    {
        $value = $this->get($key, null);
        return $value === null ? (string) $default : (string) $value;
    }

    public function getInt($key, $default = 0)
    {
        $value = $this->get($key, null);
        return ($value === null || $value === '') ? (int) $default : (int) $value;
    }

    public function getFloat($key, $default = 0.0)
    {
        $value = $this->get($key, null);
        return ($value === null || $value === '') ? (float) $default : (float) $value;
    }

    public function getBool($key, $default = false)
    {
        $value = $this->get($key, null);
        if ($value === null || $value === '') {
            return (bool) $default;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    public function getJson($key, $default = [])
    {
        $value = $this->get($key, null);
        if ($value === null || $value === '') {
            return $default;
        }
        $decoded = json_decode((string) $value, true);
        return $decoded === null ? $default : $decoded;
    }

    /**
     * Format-agnostic ID list reader. Accepts either:
     *   - JSON array (legacy):  '[1, 5, 7]'
     *   - CSV string  (new):    '1,5,7'
     * Returns array of positive integers (deduplicated, in original order).
     *
     * Phase 9.1: introduced for the eligible-products select2 — keeps
     * older installations that stored JSON working unchanged.
     */
    public function getIdList($key, array $default = [])
    {
        $value = $this->get($key, null);
        if ($value === null) {
            return $default;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return [];
        }

        $candidates = [];
        // JSON array detection — starts with '['.
        if ($trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $candidates = $decoded;
            }
        }
        if (empty($candidates)) {
            // Fall back to CSV.
            $candidates = explode(',', $trimmed);
        }

        $out = [];
        foreach ($candidates as $raw) {
            $id = (int) trim((string) $raw);
            if ($id > 0 && !isset($out[$id])) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }

    public function set($key, $value)
    {
        if (!ConfigKeys::isKnown($key)) {
            throw new \InvalidArgumentException("Unknown setting key: {$key}");
        }

        $stored = is_scalar($value)
            ? (string) $value
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $now = date('Y-m-d H:i:s');

        $exists = Capsule::table('mod_loyalty_settings')
            ->where('setting_key', $key)
            ->exists();

        if ($exists) {
            Capsule::table('mod_loyalty_settings')
                ->where('setting_key', $key)
                ->update(['setting_value' => $stored, 'updated_at' => $now]);
        } else {
            Capsule::table('mod_loyalty_settings')->insert([
                'setting_key' => $key,
                'setting_value' => $stored,
                'updated_at' => $now,
            ]);
        }

        $this->cache[$key] = $stored;
        return $this;
    }

    public function setMany(array $values)
    {
        Capsule::connection()->transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if (ConfigKeys::isKnown($key)) {
                    $this->set($key, $value);
                }
            }
        });
        return $this;
    }

    public function all()
    {
        $this->loadAll();
        return $this->cache;
    }

    public function refresh()
    {
        $this->cache = [];
        $this->loaded = false;
        return $this;
    }

    private function loadAll()
    {
        if ($this->loaded) {
            return;
        }

        try {
            $rows = Capsule::table('mod_loyalty_settings')
                ->get(['setting_key', 'setting_value']);
        } catch (\Throwable $e) {
            // Table may not exist yet during early activation calls.
            $this->cache = [];
            $this->loaded = false;
            return;
        }

        foreach ($rows as $row) {
            $this->cache[$row->setting_key] = $row->setting_value;
        }
        $this->loaded = true;
    }
}
