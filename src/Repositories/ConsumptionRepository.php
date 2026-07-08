<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class ConsumptionRepository
{
    const TABLE = 'mod_loyalty_consumptions';

    public function insert(array $row)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($row);
    }

    public function forSpend($spendTransactionId)
    {
        return Capsule::table(self::TABLE)
            ->where('spend_transaction_id', (int) $spendTransactionId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * For a given spend, return each consumption joined with the
     * source bucket row — used by the transaction detail page.
     */
    public function forSpendWithSource($spendTransactionId)
    {
        return Capsule::table(self::TABLE . ' AS c')
            ->join('mod_loyalty_transactions AS s', 's.id', '=', 'c.source_transaction_id')
            ->select(
                'c.id AS consumption_id',
                'c.amount',
                'c.created_at AS consumed_at',
                's.id AS source_id',
                's.type AS source_type',
                's.amount AS source_original_amount',
                's.expires_at AS source_expires_at',
                's.expired_at AS source_expired_at',
                's.description AS source_description'
            )
            ->where('c.spend_transaction_id', (int) $spendTransactionId)
            ->orderBy('c.id')
            ->get()
            ->all();
    }
}
