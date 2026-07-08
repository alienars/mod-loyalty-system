<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class DiscountCodeRepository
{
    const TABLE = 'mod_loyalty_discount_codes';

    const STATUS_ACTIVE = 'active';
    const STATUS_USED = 'used';
    const STATUS_EXPIRED = 'expired';
    const STATUS_REVOKED = 'revoked';

    public function find($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->first();
    }

    public function findByCode($code)
    {
        return Capsule::table(self::TABLE)->where('code', (string) $code)->first();
    }

    /**
     * Phase 10.8 — Reverse lookup by the WHMCS promotion id we persisted
     * at issuance time. Used by LoyaltyCodeUsedHook to flip ACTIVE → USED
     * the moment the invoice carrying the promo gets paid.
     */
    public function findByPromotionId($promotionId)
    {
        $promotionId = (int) $promotionId;
        if ($promotionId <= 0) {
            return null;
        }
        return Capsule::table(self::TABLE)
            ->where('promotion_id', $promotionId)
            ->first();
    }

    public function codeExists($code)
    {
        return Capsule::table(self::TABLE)->where('code', (string) $code)->exists();
    }

    public function insert(array $data)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($data);
    }

    public function updateStatus($id, $status, array $extra = [])
    {
        $update = array_merge(['status' => $status], $extra);
        return Capsule::table(self::TABLE)->where('id', (int) $id)->update($update);
    }

    /**
     * Codes belonging to a client, optionally filtered by status,
     * newest first.
     */
    public function forClient($clientId, $status = null, $limit = 50, $offset = 0)
    {
        $q = Capsule::table(self::TABLE)->where('client_id', (int) $clientId);
        if ($status !== null && $status !== '') {
            $q->where('status', $status);
        }
        return $q->orderBy('id', 'desc')
            ->limit((int) $limit)
            ->offset((int) $offset)
            ->get()
            ->all();
    }

    public function countForClient($clientId, $status = null)
    {
        $q = Capsule::table(self::TABLE)->where('client_id', (int) $clientId);
        if ($status !== null && $status !== '') {
            $q->where('status', $status);
        }
        return (int) $q->count();
    }

    /**
     * Admin-side listing: across all clients, with optional filters.
     * @param array{status?: string, search?: string} $filters
     * @return array{rows: object[], total: int}
     */
    public function search(array $filters = [], $limit = 50, $offset = 0)
    {
        $base = Capsule::table(self::TABLE . ' AS d')
            ->leftJoin('tblclients AS c', 'c.id', '=', 'd.client_id')
            ->select(
                'd.*',
                'c.firstname AS client_firstname',
                'c.lastname AS client_lastname',
                'c.email AS client_email'
            );

        if (!empty($filters['status'])) {
            $base->where('d.status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $base->where(function ($q) use ($term) {
                $q->where('d.code', 'LIKE', '%' . $term . '%');
                if (ctype_digit($term)) {
                    $q->orWhere('d.client_id', (int) $term);
                }
            });
        }

        $countQ = clone $base;
        $total = (int) $countQ->count();

        $rows = $base
            ->orderBy('d.id', 'desc')
            ->limit((int) $limit)
            ->offset((int) $offset)
            ->get()
            ->all();

        return ['rows' => $rows, 'total' => $total];
    }

    public function counts()
    {
        try {
            $rows = Capsule::table(self::TABLE)
                ->select('status', Capsule::raw('COUNT(*) AS total'))
                ->groupBy('status')
                ->get();
        } catch (\Throwable $e) {
            return ['total' => 0, 'active' => 0, 'used' => 0, 'expired' => 0, 'revoked' => 0];
        }

        $out = ['total' => 0, 'active' => 0, 'used' => 0, 'expired' => 0, 'revoked' => 0];
        foreach ($rows as $r) {
            $status = (string) $r->status;
            $count = (int) $r->total;
            $out['total'] += $count;
            if (isset($out[$status])) {
                $out[$status] = $count;
            }
        }
        return $out;
    }

    /**
     * Used by cron cleanup — find active codes whose validity has passed.
     */
    public function findActiveExpired($limit = 500)
    {
        return Capsule::table(self::TABLE)
            ->where('status', self::STATUS_ACTIVE)
            ->where('valid_until', '<', date('Y-m-d H:i:s'))
            ->orderBy('id')
            ->limit((int) $limit)
            ->get()
            ->all();
    }

    /**
     * Used by cron cleanup — find active codes whose backing WHMCS
     * promotion has been redeemed at least once.
     */
    public function findActiveUsed($limit = 500)
    {
        return Capsule::table(self::TABLE . ' AS d')
            ->join('tblpromotions AS p', 'p.id', '=', 'd.promotion_id')
            ->where('d.status', self::STATUS_ACTIVE)
            ->where('p.uses', '>', 0)
            ->select('d.id', 'd.code', 'd.client_id')
            ->orderBy('d.id')
            ->limit((int) $limit)
            ->get()
            ->all();
    }
}
