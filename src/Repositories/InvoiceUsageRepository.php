<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

class InvoiceUsageRepository
{
    const TABLE = 'mod_loyalty_invoice_usage';

    public function find($invoiceId)
    {
        return Capsule::table(self::TABLE)->where('invoice_id', (int) $invoiceId)->first();
    }

    public function exists($invoiceId)
    {
        return Capsule::table(self::TABLE)->where('invoice_id', (int) $invoiceId)->exists();
    }

    public function isEarnBlocked($invoiceId)
    {
        return Capsule::table(self::TABLE)
            ->where('invoice_id', (int) $invoiceId)
            ->where('earn_blocked', 1)
            ->exists();
    }

    public function insert(array $row)
    {
        return (int) Capsule::table(self::TABLE)->insertGetId($row);
    }

    public function update($invoiceId, array $data)
    {
        return Capsule::table(self::TABLE)
            ->where('invoice_id', (int) $invoiceId)
            ->update($data);
    }

    public function deleteForInvoice($invoiceId)
    {
        return Capsule::table(self::TABLE)
            ->where('invoice_id', (int) $invoiceId)
            ->delete();
    }
}
