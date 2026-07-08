<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class EarnRateMatrixRepository
{
    const TABLE = 'mod_loyalty_product_group_earn_rates';

    /**
     * @return array<int,object> indexed by tier_id
     */
    public function matrixForGroup($groupId)
    {
        $rows = Capsule::table(self::TABLE)
            ->where('product_group_id', (int) $groupId)
            ->get()
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->tier_id] = $row;
        }
        return $map;
    }

    /**
     * Replace the group's matrix entirely in a single transaction.
     *
     * @param int $groupId
     * @param array<int,array{new:float,renewal:float}> $rows indexed by tier_id
     */
    public function saveMatrix($groupId, array $rows)
    {
        Capsule::connection()->transaction(function () use ($groupId, $rows) {
            Capsule::table(self::TABLE)
                ->where('product_group_id', (int) $groupId)
                ->delete();

            $insert = [];
            foreach ($rows as $tierId => $values) {
                $new = (float) ($values['new'] ?? 0);
                $renewal = (float) ($values['renewal'] ?? 0);

                // Skip zero-zero rows to keep the table lean.
                if ($new == 0.0 && $renewal == 0.0) {
                    continue;
                }

                $insert[] = [
                    'product_group_id' => (int) $groupId,
                    'tier_id' => (int) $tierId,
                    'buy_earn_rate' => $new,
                    'renew_earn_rate' => $renewal,
                ];
            }

            if (!empty($insert)) {
                Capsule::table(self::TABLE)->insert($insert);
            }
        });
    }

    public function deleteAllForGroup($groupId)
    {
        return Capsule::table(self::TABLE)
            ->where('product_group_id', (int) $groupId)
            ->delete();
    }

    public function deleteAllForTier($tierId)
    {
        return Capsule::table(self::TABLE)
            ->where('tier_id', (int) $tierId)
            ->delete();
    }
}
