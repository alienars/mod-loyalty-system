<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Repositories\ProductGroupItemRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Support\MoneyMath;
use WHMCS\Database\Capsule;

/**
 * Phase 10.3 — Single resolver for the tier-based product-group
 * discount matrix.
 *
 * The matrix is fully editable in the admin UI (Phase 2.5):
 *   mod_loyalty_product_groups               (custom group definitions)
 *   mod_loyalty_product_group_items          (group → WHMCS item map)
 *   mod_loyalty_product_group_tier_discounts (group × tier matrix)
 *
 * This service answers exactly one question — "given a client and a
 * WHMCS item (product / addon / TLD), what discount applies for a
 * NEW order vs. a RENEWAL?" — and caches the result per request.
 *
 * `lookupForClient($clientId, $itemType, $itemId)` returns either:
 *   - null when no matrix entry applies (no group / inactive / 0%)
 *   - object { loyalty_group_id, tier_id, buy_earn_rate, renew_earn_rate }
 *
 * Hooks call this. The service itself never mutates anything.
 */
class ProductGroupEarnRateService
{
    /** @var AuditLogger */
    private $audit;
    /** @var array<string, mixed> per-request lookup memo */
    private $memo = [];
    /** @var array<int, ?int> clientId → tier_id cache */
    private $tierMemo = [];

    public function __construct(AuditLogger $audit)
    {
        $this->audit = $audit;
    }

    /**
     * @param int    $clientId
     * @param string $itemType  one of ProductGroupItemRepository::TYPE_*
     * @param int    $itemId    WHMCS pid / addonid / tldid
     * @return object|null      {loyalty_group_id, tier_id, buy_earn_rate, renew_earn_rate}
     */
    public function lookupForClient($clientId, $itemType, $itemId)
    {
        $clientId = (int) $clientId;
        $itemId   = (int) $itemId;
        $itemType = (string) $itemType;
        if ($clientId <= 0 || $itemId <= 0 || $itemType === '') {
            return null;
        }

        $key = $clientId . '|' . $itemType . '|' . $itemId;
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        try {
            $tierId = $this->resolveTier($clientId);
            if ($tierId === null) {
                return $this->memo[$key] = null;
            }

            // Fetch ALL matching rows for this (item, tier) combination.
            // A product may belong to multiple active groups with different
            // rates — per spec (Rule 3) we MUST apply the LOWER rate.
            // Using ->get() instead of ->first() to collect all candidates.
            $rows = Capsule::table('mod_loyalty_product_group_items AS i')
                ->join('mod_loyalty_product_groups AS g', 'g.id', '=', 'i.product_group_id')
                ->join('mod_loyalty_product_group_earn_rates AS d', function ($join) use ($tierId) {
                    $join->on('d.product_group_id', '=', 'g.id')
                         ->where('d.tier_id', '=', (int) $tierId);
                })
                ->where('i.item_type', $itemType)
                ->where('i.item_id', $itemId)
                ->where('g.is_active', 1)
                ->select(
                    'g.id AS loyalty_group_id',
                    'd.buy_earn_rate',
                    'd.renew_earn_rate'
                )
                ->get();

            // Rule 2: no matrix entry at all → null signals "not in any group".
            // Phase 15: there is NO global fallback rate — the InvoicePaidHook
            // treats null as a 0 rate, so an item outside every product group
            // earns nothing. The matrix is the sole source of earn rates.
            if ($rows->isEmpty()) {
                return $this->memo[$key] = null;
            }

            // Rule 3 — Collision resolution: pick the minimum of each rate column
            // independently across all matching groups.
            $buyMin   = null;
            $renewMin = null;
            $bestGroup = null;

            foreach ($rows as $row) {
                $buy   = (float) $row->buy_earn_rate;
                $renew = (float) $row->renew_earn_rate;

                if ($buyMin === null || $buy < $buyMin) {
                    $buyMin    = $buy;
                    $bestGroup = (int) $row->loyalty_group_id;
                }
                if ($renewMin === null || $renew < $renewMin) {
                    $renewMin = $renew;
                }
            }

            // Both rates are explicitly zero in the matrix: the item IS in a group
            // but earns 0 points. Return a zero-rate object (not null) so the hook
            // does NOT fall back to the global earn rate — Rule 2 guarantees 0.
            return $this->memo[$key] = (object) [
                'loyalty_group_id' => $bestGroup,
                'tier_id'          => $tierId,
                'buy_earn_rate'    => (float) $buyMin,
                'renew_earn_rate'  => (float) $renewMin,
            ];
        } catch (\Throwable $e) {
            $this->audit->exception($e, [
                'client_id' => $clientId,
                'item_type' => $itemType,
                'item_id'   => $itemId,
                'service'   => 'ProductGroupEarnRateService',
            ]);
            return $this->memo[$key] = null;
        }
    }



    /**
     * Find the client's current loyalty tier id (or null when they
     * have no tier assignment). Cached per request because hooks may
     * call into this method many times per order.
     */
    private function resolveTier($clientId)
    {
        if (array_key_exists($clientId, $this->tierMemo)) {
            return $this->tierMemo[$clientId];
        }
        try {
            $row = Capsule::table('mod_loyalty_client_tiers')
                ->where('client_id', $clientId)
                ->first(['tier_id']);
            return $this->tierMemo[$clientId] = $row ? (int) $row->tier_id : null;
        } catch (\Throwable $e) {
            return $this->tierMemo[$clientId] = null;
        }
    }
}
