<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class TierRepository
{
    const TABLE = 'mod_loyalty_tiers';

    public function all()
    {
        return Capsule::table(self::TABLE)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function activeOrdered()
    {
        return Capsule::table(self::TABLE)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Active tiers ordered by purchase threshold DESCending — the
     * semantic order for tier resolution (highest tier first).
     * Ties broken by sort_order desc, then id desc.
     */
    public function activeOrderedByThreshold()
    {
        return Capsule::table(self::TABLE)
            ->where('is_active', 1)
            ->orderBy('min_purchase_usd', 'desc')
            ->orderBy('sort_order', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->all();
    }

    /**
     * Active tiers ordered by purchase threshold ASCending — used by
     * "progress to next tier" computations.
     */
    public function activeOrderedByThresholdAsc()
    {
        return Capsule::table(self::TABLE)
            ->where('is_active', 1)
            ->orderBy('min_purchase_usd', 'asc')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->all();
    }

    public function find($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->first();
    }

    public function findBySlug($slug)
    {
        return Capsule::table(self::TABLE)->where('slug', $slug)->first();
    }

    public function slugExists($slug, $excludeId = null)
    {
        $q = Capsule::table(self::TABLE)->where('slug', $slug);
        if ($excludeId !== null) {
            $q->where('id', '!=', (int) $excludeId);
        }
        return $q->exists();
    }

    public function create(array $data)
    {
        $now = date('Y-m-d H:i:s');
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        return (int) Capsule::table(self::TABLE)->insertGetId($data);
    }

    public function update($id, array $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return Capsule::table(self::TABLE)->where('id', (int) $id)->update($data);
    }

    public function delete($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->delete();
    }

    public function setActive($id, $active)
    {
        return $this->update($id, ['is_active' => $active ? 1 : 0]);
    }

    public function nextSortOrder()
    {
        $max = Capsule::table(self::TABLE)->max('sort_order');
        return ((int) $max) + 1;
    }

    /**
     * Swap sort_order with the neighbour in the requested direction.
     * Returns true if a swap occurred.
     */
    public function swapWithNeighbour($id, $direction)
    {
        $tier = $this->find($id);
        if (!$tier) {
            return false;
        }

        $op = $direction === 'up' ? '<' : '>';
        $order = $direction === 'up' ? 'desc' : 'asc';

        $neighbour = Capsule::table(self::TABLE)
            ->where('sort_order', $op, (int) $tier->sort_order)
            ->orderBy('sort_order', $order)
            ->orderBy('id', $order)
            ->first();

        // Fallback: same sort_order, neighbour by id
        if (!$neighbour) {
            $opId = $direction === 'up' ? '<' : '>';
            $neighbour = Capsule::table(self::TABLE)
                ->where('sort_order', (int) $tier->sort_order)
                ->where('id', $opId, (int) $tier->id)
                ->orderBy('id', $order)
                ->first();
        }

        if (!$neighbour) {
            return false;
        }

        Capsule::connection()->transaction(function () use ($tier, $neighbour) {
            $tmp = (int) $tier->sort_order;
            $this->update($tier->id, ['sort_order' => (int) $neighbour->sort_order]);
            $this->update($neighbour->id, ['sort_order' => $tmp]);

            // If they were equal, force them apart by ±1.
            if ((int) $tier->sort_order === (int) $neighbour->sort_order) {
                $this->update($neighbour->id, ['sort_order' => (int) $tier->sort_order - 1]);
            }
        });

        return true;
    }

    public function clientCount($tierId)
    {
        // Phase 9.5: join tblclients filtered to status='Active' so the
        // admin Tiers list reflects only real, active members (matches
        // StatisticsService::tierDistribution()). Prevents "Diamond: 2"
        // when both holders are actually closed accounts.
        return (int) Capsule::table('mod_loyalty_client_tiers AS ct')
            ->join('tblclients AS c', 'c.id', '=', 'ct.client_id')
            ->where('ct.tier_id', (int) $tierId)
            ->where('c.status', 'Active')
            ->count();
    }

    public function lowestActive()
    {
        return Capsule::table(self::TABLE)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    public function countAll()
    {
        return (int) Capsule::table(self::TABLE)->count();
    }
}
