<?php

namespace LoyaltySystem\Repositories;

use WHMCS\Database\Capsule;

/**
 * Read/write access for WHMCS's native tblinvoices and tblinvoiceitems.
 *
 * Phase 4 uses this to:
 *   - lock the invoice row during apply
 *   - compute the true remaining balance
 *   - insert a negative loyalty-credit line item
 *   - recompute subtotal/tax/total deterministically
 */
class InvoiceRepository
{
    public function find($invoiceId)
    {
        return Capsule::table('tblinvoices')->where('id', (int) $invoiceId)->first();
    }

    public function findLocked($invoiceId)
    {
        return Capsule::table('tblinvoices')
            ->where('id', (int) $invoiceId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Sum of cash-in transactions recorded against the invoice.
     */
    public function paidAmount($invoiceId)
    {
        return (float) Capsule::table('tblaccounts')
            ->where('invoiceid', (int) $invoiceId)
            ->sum('amountin');
    }

    /**
     * Remaining amount due on the invoice — what a client still has to pay.
     *
     *   balance = total − (wallet credit applied) − (cash already received)
     *
     * Never negative.
     */
    public function computeBalance($invoice)
    {
        $paid = $this->paidAmount((int) $invoice->id);
        $balance = (float) $invoice->total - (float) $invoice->credit - $paid;
        return max(0.0, round($balance, 2));
    }

    /**
     * Insert a line item (positive or negative) on an invoice.
     *
     * @return int New tblinvoiceitems.id
     */
    public function insertItem($invoiceId, $clientId, $description, $amount, $taxed = 0)
    {
        return (int) Capsule::table('tblinvoiceitems')->insertGetId([
            'userid' => (int) $clientId,
            'invoiceid' => (int) $invoiceId,
            'type' => '',
            'relid' => 0,
            'description' => (string) $description,
            'amount' => round((float) $amount, 2),
            'taxed' => $taxed ? 1 : 0,
        ]);
    }

    public function deleteItem($itemId)
    {
        return (bool) Capsule::table('tblinvoiceitems')
            ->where('id', (int) $itemId)
            ->delete();
    }

    /**
     * Recompute subtotal/tax/total deterministically from the current
     * set of line items, write back to tblinvoices.
     *
     *   subtotal       = SUM(amount)            over all items
     *   taxable_sub    = SUM(amount)            over items WHERE taxed = 1
     *   tax            = taxable_sub × taxrate  / 100
     *   tax2           = taxable_sub × taxrate2 / 100
     *   total          = subtotal + tax + tax2
     *
     * Tax is NOT recomputed across non-taxed rows, so the loyalty
     * negative line (taxed=0) reduces the gross total but not the tax.
     */
    public function recomputeTotals($invoiceId)
    {
        $invoice = $this->find($invoiceId);
        if (!$invoice) {
            return null;
        }

        $items = Capsule::table('tblinvoiceitems')
            ->where('invoiceid', (int) $invoiceId)
            ->get(['amount', 'taxed']);

        $subtotal = 0.0;
        $taxableSubtotal = 0.0;
        foreach ($items as $row) {
            $amt = (float) $row->amount;
            $subtotal += $amt;
            if ((int) $row->taxed === 1) {
                $taxableSubtotal += $amt;
            }
        }

        $taxRate = (float) $invoice->taxrate;
        $taxRate2 = (float) $invoice->taxrate2;
        $tax = round($taxableSubtotal * $taxRate / 100, 2);
        $tax2 = round($taxableSubtotal * $taxRate2 / 100, 2);
        $total = round($subtotal + $tax + $tax2, 2);

        Capsule::table('tblinvoices')
            ->where('id', (int) $invoiceId)
            ->update([
                'subtotal' => round($subtotal, 2),
                'tax' => $tax,
                'tax2' => $tax2,
                'total' => $total,
            ]);

        return [
            'subtotal' => round($subtotal, 2),
            'tax' => $tax,
            'tax2' => $tax2,
            'total' => $total,
        ];
    }

    /**
     * Currency record attached to a client.
     */
    public function currencyForClient($clientId)
    {
        $client = Capsule::table('tblclients')->where('id', (int) $clientId)->first(['currency']);
        if (!$client) {
            return null;
        }
        return Capsule::table('tblcurrencies')->where('id', (int) $client->currency)->first();
    }

    public function formatAmount($amount, $currency)
    {
        if (!$currency) {
            return number_format((float) $amount, 2);
        }
        $prefix = (string) ($currency->prefix ?? '');
        $suffix = (string) ($currency->suffix ?? '');
        $formatted = number_format((float) $amount, (int) ($currency->format ?? 2));
        return trim($prefix . $formatted . ($suffix !== '' ? ' ' . $suffix : ''));
    }
}
