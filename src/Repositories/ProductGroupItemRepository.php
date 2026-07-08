<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class ProductGroupItemRepository
{
    const TABLE = 'mod_loyalty_product_group_items';

    const TYPE_PRODUCT = 'product';
    const TYPE_ADDON = 'addon';
    const TYPE_DOMAIN_TLD = 'domain_tld';

    public function forGroup($groupId)
    {
        return Capsule::table(self::TABLE)
            ->where('product_group_id', (int) $groupId)
            ->get()
            ->all();
    }

    /**
     * @return array<string,array<int,true>>  e.g. ['product' => [1=>true, 2=>true], 'addon' => [...]]
     */
    public function selectionMap($groupId)
    {
        $rows = $this->forGroup($groupId);
        $map = ['product' => [], 'addon' => [], 'domain_tld' => []];
        foreach ($rows as $row) {
            $map[$row->item_type][(int) $row->item_id] = true;
        }
        return $map;
    }

    /**
     * Replace the group's items with the supplied selection in one transaction.
     *
     * @param int $groupId
     * @param array<string,int[]> $selection ['product' => [1,2], 'addon' => [3], 'domain_tld' => [4]]
     */
    public function syncItems($groupId, array $selection)
    {
        $allowedTypes = [self::TYPE_PRODUCT, self::TYPE_ADDON, self::TYPE_DOMAIN_TLD];

        Capsule::connection()->transaction(function () use ($groupId, $selection, $allowedTypes) {
            Capsule::table(self::TABLE)
                ->where('product_group_id', (int) $groupId)
                ->delete();

            $insert = [];
            foreach ($allowedTypes as $type) {
                if (!isset($selection[$type]) || !is_array($selection[$type])) {
                    continue;
                }
                foreach (array_unique(array_map('intval', $selection[$type])) as $itemId) {
                    if ($itemId <= 0) {
                        continue;
                    }
                    $insert[] = [
                        'product_group_id' => (int) $groupId,
                        'item_type' => $type,
                        'item_id' => $itemId,
                    ];
                }
            }
            if (!empty($insert)) {
                // Chunk inserts to stay well under MySQL packet limits.
                foreach (array_chunk($insert, 200) as $batch) {
                    Capsule::table(self::TABLE)->insert($batch);
                }
            }
        });
    }

    public function deleteAllForGroup($groupId)
    {
        return Capsule::table(self::TABLE)
            ->where('product_group_id', (int) $groupId)
            ->delete();
    }

    /**
     * Read WHMCS catalog: products, addons, domain TLDs.
     * Cached per-request via static memoisation.
     */
    public function availableCatalog()
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $products = $this->fetchProducts();
        $addons = $this->fetchAddons();
        $tlds = $this->fetchTlds();

        return $cache = [
            'product' => $products,
            'addon' => $addons,
            'domain_tld' => $tlds,
        ];
    }

    private function fetchProducts()
    {
        try {
            return Capsule::table('tblproducts AS p')
                ->leftJoin('tblproductgroups AS g', 'g.id', '=', 'p.gid')
                ->select('p.id', 'p.name', 'g.name AS group_name')
                ->where('p.hidden', 0)
                ->where(function ($q) {
                    $q->whereNull('g.hidden')->orWhere('g.hidden', 0);
                })
                ->orderBy('g.order')
                ->orderBy('g.name')
                ->orderBy('p.order')
                ->orderBy('p.name')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function fetchAddons()
    {
        try {
            return Capsule::table('tbladdons')
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function fetchTlds()
    {
        try {
            return Capsule::table('tbldomainpricing')
                ->select('id', 'extension')
                ->orderBy('extension')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
