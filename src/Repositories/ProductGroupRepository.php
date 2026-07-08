<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class ProductGroupRepository
{
    const TABLE = 'mod_loyalty_product_groups';

    public function all()
    {
        return Capsule::table(self::TABLE)
            ->orderBy('name')
            ->get()
            ->all();
    }

    public function find($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->first();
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

    public function itemCount($groupId)
    {
        return (int) Capsule::table('mod_loyalty_product_group_items')
            ->where('product_group_id', (int) $groupId)
            ->count();
    }

    public function itemCountsByGroup()
    {
        $rows = Capsule::table('mod_loyalty_product_group_items')
            ->select('product_group_id', Capsule::raw('COUNT(*) AS total'))
            ->groupBy('product_group_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->product_group_id] = (int) $row->total;
        }
        return $map;
    }
}
