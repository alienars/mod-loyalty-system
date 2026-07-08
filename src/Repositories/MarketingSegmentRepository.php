<?php

namespace LoyaltySystem\Repositories;

use LoyaltySystem\Exceptions\DatabaseException;
use WHMCS\Database\Capsule;

class MarketingSegmentRepository
{
    /**
     * Retrieve all saved segments for a specific admin, ordered by newest first.
     */
    public function getForAdmin($adminId)
    {
        return Capsule::table('mod_loyalty_marketing_segments')
            ->where('admin_id', (int) $adminId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->all();
    }

    /**
     * Find a single segment by ID.
     */
    public function find($id)
    {
        return Capsule::table('mod_loyalty_marketing_segments')
            ->where('id', (int) $id)
            ->first();
    }

    /**
     * Save a new segment.
     */
    public function create($adminId, $name, $payloadJson)
    {
        $now = date('Y-m-d H:i:s');
        try {
            return Capsule::table('mod_loyalty_marketing_segments')->insertGetId([
                'admin_id'       => (int) $adminId,
                'name'           => $name,
                'filter_payload' => $payloadJson,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        } catch (\Exception $e) {
            throw new DatabaseException("Failed to create marketing segment: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Update an existing segment.
     */
    public function update($id, $adminId, $name, $payloadJson)
    {
        try {
            return Capsule::table('mod_loyalty_marketing_segments')
                ->where('id', (int) $id)
                ->where('admin_id', (int) $adminId)
                ->update([
                    'name'           => $name,
                    'filter_payload' => $payloadJson,
                    'updated_at'     => date('Y-m-d H:i:s'),
                ]);
        } catch (\Exception $e) {
            throw new DatabaseException("Failed to update marketing segment: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Delete a saved segment.
     */
    public function delete($id, $adminId)
    {
        try {
            return Capsule::table('mod_loyalty_marketing_segments')
                ->where('id', (int) $id)
                ->where('admin_id', (int) $adminId)
                ->delete();
        } catch (\Exception $e) {
            throw new DatabaseException("Failed to delete marketing segment: " . $e->getMessage(), 0, $e);
        }
    }
}
