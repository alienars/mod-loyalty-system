<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class TransactionRepository
{
    const TABLE = 'mod_loyalty_transactions';

    const TYPE_EARN = 'earn';
    const TYPE_MANUAL_CREDIT = 'manual_credit';
    const TYPE_REFUND = 'refund';
    const TYPE_CONSUME = 'consume';
    const TYPE_EXPIRE = 'expire';
    const TYPE_MANUAL_DEBIT = 'manual_debit';

    const BUCKET_TYPES = ['earn', 'manual_credit', 'refund'];
    const SPEND_TYPES = ['consume', 'manual_debit'];

    public function find($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->first();
    }

    public function findLocked($id)
    {
        return Capsule::table(self::TABLE)->where('id', (int) $id)->lockForUpdate()->first();
    }

    /**
     * Sum of remaining_amount across non-expired bucket rows.
     */
    public function availableBalance($clientId)
    {
        $now = date('Y-m-d H:i:s');
        return (float) Capsule::table(self::TABLE)
            ->where('client_id', (int) $clientId)
            ->whereIn('type', self::BUCKET_TYPES)
            ->where('remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->sum('remaining_amount');
    }

    /**
     * Bucket rows with positive remainder, FIFO-ordered, locked FOR UPDATE.
     * Must be called inside an open transaction.
     */
    public function lockFifoBuckets($clientId, $now = null)
    {
        $now = $now ?: date('Y-m-d H:i:s');
        return Capsule::table(self::TABLE)
            ->where('client_id', (int) $clientId)
            ->whereIn('type', self::BUCKET_TYPES)
            ->where('remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expires_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->all();
    }

    public function activeBuckets($clientId)
    {
        $now = date('Y-m-d H:i:s');
        return Capsule::table(self::TABLE)
            ->where('client_id', (int) $clientId)
            ->whereIn('type', self::BUCKET_TYPES)
            ->where('remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function listForClient($clientId, array $filters = [], $limit = 50, $offset = 0)
    {
        $q = Capsule::table(self::TABLE)->where('client_id', (int) $clientId);

        if (!empty($filters['type'])) {
            $types = is_array($filters['type']) ? $filters['type'] : [$filters['type']];
            $q->whereIn('type', $types);
        }
        if (!empty($filters['source_type'])) {
            $q->where('source_type', $filters['source_type']);
        }
        if (!empty($filters['date_from'])) {
            $q->where('created_at', '>=', $filters['date_from']);
        }
        if (!empty($filters['date_to'])) {
            $q->where('created_at', '<=', $filters['date_to']);
        }

        return $q->orderBy('id', 'desc')
            ->limit($limit)
            ->offset($offset)
            ->get()
            ->all();
    }

    public function countForClient($clientId, array $filters = [])
    {
        $q = Capsule::table(self::TABLE)->where('client_id', (int) $clientId);
        if (!empty($filters['type'])) {
            $types = is_array($filters['type']) ? $filters['type'] : [$filters['type']];
            $q->whereIn('type', $types);
        }
        return (int) $q->count();
    }

    public function insert(array $row)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($row);
    }

    public function decrementRemaining($id, $amount)
    {
        return Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->decrement('remaining_amount', (float) $amount);
    }

    public function incrementRemaining($id, $amount)
    {
        return Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->increment('remaining_amount', (float) $amount);
    }

    public function markExpired($id, $when)
    {
        return Capsule::table(self::TABLE)
            ->where('id', (int) $id)
            ->update(['remaining_amount' => 0, 'expired_at' => $when]);
    }

    /**
     * Active buckets expiring within $daysAhead days. Used by the
     * expiring-soon notification cron job. Excludes already-expired
     * buckets (those are handled by the regular sweep).
     */
    public function bucketsExpiringSoon($daysAhead = 7, $limit = 500)
    {
        $now = date('Y-m-d H:i:s');
        $cutoff = date('Y-m-d H:i:s', time() + ((int) $daysAhead * 86400));

        return Capsule::table(self::TABLE)
            ->whereIn('type', self::BUCKET_TYPES)
            ->where('remaining_amount', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $cutoff)
            ->orderBy('expires_at')
            ->limit((int) $limit)
            ->get()
            ->all();
    }

    /**
     * Due bucket rows for the expiration sweep, locked.
     * Must be called inside an open transaction.
     */
    public function lockDueBuckets($limit = 500, $now = null)
    {
        $now = $now ?: date('Y-m-d H:i:s');
        return Capsule::table(self::TABLE)
            ->whereIn('type', self::BUCKET_TYPES)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->where('remaining_amount', '>', 0)
            ->orderBy('id')
            ->limit((int) $limit)
            ->lockForUpdate()
            ->get()
            ->all();
    }

    public function refundExistsForSpend($spendId)
    {
        return Capsule::table(self::TABLE)
            ->where('type', self::TYPE_REFUND)
            ->where('source_type', 'refund')
            ->where('source_id', (int) $spendId)
            ->exists();
    }

    /**
     * Aggregate balances across many clients in one query.
     * @param int[] $clientIds
     * @return array<int,float>
     */
    public function balancesForClients(array $clientIds)
    {
        if (empty($clientIds)) {
            return [];
        }
        $now = date('Y-m-d H:i:s');
        $rows = Capsule::table(self::TABLE)
            ->select('client_id', Capsule::raw('SUM(remaining_amount) AS total'))
            ->whereIn('client_id', $clientIds)
            ->whereIn('type', self::BUCKET_TYPES)
            ->where('remaining_amount', '>', 0)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->groupBy('client_id')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r->client_id] = (float) $r->total;
        }
        return $map;
    }
}
