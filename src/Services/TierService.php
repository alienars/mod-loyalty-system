<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Exceptions\TierConfigurationException;
use LoyaltySystem\Repositories\EarnRateMatrixRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

class TierService
{
    /** @var TierRepository */
    private $tiers;
    /** @var EarnRateMatrixRepository */
    private $matrix;
    /** @var AuditLogger */
    private $audit;

    public function __construct(TierRepository $tiers, EarnRateMatrixRepository $matrix, AuditLogger $audit)
    {
        $this->tiers = $tiers;
        $this->matrix = $matrix;
        $this->audit = $audit;
    }

    /**
     * Create a tier and (if appropriate) trigger one-shot backfill
     * of every existing WHMCS client to the new lowest active tier.
     */
    public function create(array $data)
    {
        $data = $this->normalise($data);
        $this->assertSlugUnique($data['slug']);

        $tierId = null;

        Capsule::connection()->transaction(function () use ($data, &$tierId) {
            $tierId = $this->tiers->create($data);
            // Phase 11.3 — Tier-config CRUD is low-signal noise (admin
            // can verify via the Tiers page itself). No audit row.
            $this->maybeBackfillClients();
        });

        return $tierId;
    }

    public function update($id, array $data)
    {
        $existing = $this->tiers->find($id);
        if (!$existing) {
            throw new TierConfigurationException("Tier #{$id} not found.");
        }

        $data = $this->normalise($data, $existing);
        $this->assertSlugUnique($data['slug'], $id);

        Capsule::connection()->transaction(function () use ($id, $data) {
            $this->tiers->update($id, $data);
        });
    }

    public function delete($id)
    {
        $existing = $this->tiers->find($id);
        if (!$existing) {
            throw new TierConfigurationException("Tier #{$id} not found.");
        }

        $count = $this->tiers->clientCount($id);
        if ($count > 0) {
            throw new TierConfigurationException(
                "Cannot delete tier '{$existing->name}': {$count} client(s) are currently assigned to it. Deactivate instead, or reassign clients first."
            );
        }

        Capsule::connection()->transaction(function () use ($id) {
            $this->matrix->deleteAllForTier($id);
            $this->tiers->delete($id);
        });
    }

    public function toggleActive($id)
    {
        $existing = $this->tiers->find($id);
        if (!$existing) {
            throw new TierConfigurationException("Tier #{$id} not found.");
        }
        $this->tiers->setActive($id, !((int) $existing->is_active));
    }

    public function move($id, $direction)
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new \InvalidArgumentException("Invalid direction: {$direction}");
        }
        $this->tiers->swapWithNeighbour($id, $direction);
    }

    // ────────────────────────────────────────────────────────────────

    private function normalise(array $data, $existing = null)
    {
        $name = trim((string) ($data['name'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = $this->slugify($name);
        } else {
            $slug = $this->slugify($slug);
        }

        $sortOrder = isset($data['sort_order']) && $data['sort_order'] !== ''
            ? (int) $data['sort_order']
            : ($existing ? (int) $existing->sort_order : $this->tiers->nextSortOrder());

        $maxUsd = (isset($data['max_purchase_usd']) && $data['max_purchase_usd'] !== '')
            ? (float) $data['max_purchase_usd']
            : null;

        // earn_rate_per_currency_unit was dropped from mod_loyalty_tiers in
        // migration 0022 (Phase 14). Phase 15 also removed the global earn
        // rate entirely — earn rates now come solely from the product-group
        // Earn Rate matrix. Do not include the removed column in any
        // INSERT or UPDATE payload.
        // NOTE: hysteresis re-anchoring on an admin threshold edit is handled
        // in TierEngine::refreshEffectiveThresholds(), which detects a changed
        // min/max_purchase_usd against the stored state and re-snaps live — so
        // this method stays free of any hysteresis concern.
        return [
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sortOrder,
            'color' => trim((string) ($data['color'] ?? '')) ?: null,
            'icon' => trim((string) ($data['icon'] ?? '')) ?: null,
            'min_purchase_usd' => max(0, (float) ($data['min_purchase_usd'] ?? 0)),
            'max_purchase_usd' => $maxUsd,
            'allow_wallet_shortcut' => !empty($data['allow_wallet_shortcut']) ? 1 : 0,
            'is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ];
    }

    private function assertSlugUnique($slug, $excludeId = null)
    {
        if ($this->tiers->slugExists($slug, $excludeId)) {
            throw new TierConfigurationException("Slug '{$slug}' is already in use. Pick a different name.");
        }
    }

    private function slugify($input)
    {
        $input = strtolower(trim((string) $input));
        $input = preg_replace('/[^a-z0-9]+/u', '-', $input);
        $input = trim($input, '-');
        return $input !== '' ? substr($input, 0, 80) : 'tier-' . substr(md5(uniqid('', true)), 0, 6);
    }

    /**
     * If at least one active tier now exists and clients haven't been
     * backfilled yet, assign every WHMCS client to the lowest active tier.
     * Idempotent — guarded by NOT EXISTS check.
     */
    private function maybeBackfillClients()
    {
        $hasAnyAssignment = Capsule::table('mod_loyalty_client_tiers')->limit(1)->exists();
        if ($hasAnyAssignment) {
            return;
        }

        $lowest = $this->tiers->lowestActive();
        if (!$lowest) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $inserted = Capsule::connection()->affectingStatement(
            'INSERT IGNORE INTO mod_loyalty_client_tiers
                (client_id, tier_id, assigned_at, evaluation_method, next_evaluation_at)
             SELECT c.id, ?, ?, ?, ?
               FROM tblclients c
              WHERE NOT EXISTS (
                  SELECT 1 FROM mod_loyalty_client_tiers ct WHERE ct.client_id = c.id
              )',
            [$lowest->id, $now, 'manual', $now]
        );
        // Backfill is a one-shot bootstrap; no audit row needed.
    }
}
