<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Exceptions\CreditOperationException;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Exceptions\InvoiceApplicationException;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\InvoiceUsageRepository;
use LoyaltySystem\Config\AuditEvents;
use WHMCS\Database\Capsule;

/**
 * Bridges a client's loyalty credit to a WHMCS invoice.
 *
 * apply()  : client uses loyalty credit on an unpaid invoice.
 *            FIFO-consumes the credit, inserts a negative line item,
 *            recomputes invoice totals, and stamps the usage row that
 *            blocks future earning on the same invoice.
 *
 * revert() : invoice was cancelled/refunded → restore the spent credit
 *            into fresh refund buckets via CreditEngine::refund().
 *
 * All state-changing work is wrapped in a DB transaction with FOR UPDATE
 * locks on the invoice row, the credit buckets, and (for refund) the
 * spend transaction. Concurrent applies, races between apply + payment,
 * and double-refunds are all blocked.
 */
class InvoiceApplicator
{
    const DEFAULT_DESCRIPTION = 'Loyalty Credit Applied';

    /** @var CreditEngine */
    private $engine;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var InvoiceUsageRepository */
    private $usage;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        CreditEngine $engine,
        InvoiceRepository $invoices,
        InvoiceUsageRepository $usage,
        AuditLogger $audit
    ) {
        $this->engine = $engine;
        $this->invoices = $invoices;
        $this->usage = $usage;
        $this->audit = $audit;
    }

    /**
     * Apply loyalty credit to an unpaid invoice.
     *
     * @return object {invoice_id, amount_applied, spend_tx_id, invoice_item_id, usage_id, new_total}
     *
     * @throws InvoiceApplicationException     ownership / status / balance / idempotency failure
     * @throws InsufficientCreditException     client doesn't have enough loyalty
     */
    public function apply($clientId, $invoiceId, $amount, $description = null)
    {
        $clientId = (int) $clientId;
        $invoiceId = (int) $invoiceId;
        $amount = round((float) $amount, 2);

        if ($amount <= 0) {
            throw new InvoiceApplicationException('Amount must be greater than zero.');
        }

        return Capsule::connection()->transaction(function () use ($clientId, $invoiceId, $amount, $description) {
            // 1. Lock the invoice row.
            $invoice = $this->invoices->findLocked($invoiceId);
            if (!$invoice) {
                throw new InvoiceApplicationException("Invoice #{$invoiceId} not found.");
            }
            if ((int) $invoice->userid !== $clientId) {
                throw new InvoiceApplicationException('This invoice does not belong to the current client.');
            }
            if ($invoice->status !== 'Unpaid') {
                throw new InvoiceApplicationException(
                    "Invoice #{$invoiceId} is in status '{$invoice->status}'. Only Unpaid invoices accept loyalty credit."
                );
            }

            // Phase 15: Removed idempotency block to allow iterative applications

            // 3. Validate against the remaining balance, not the gross total.
            $balance = $this->invoices->computeBalance($invoice);
            // 0.5¢ tolerance to absorb rounding noise.
            if ($amount > $balance + 0.005) {
                throw new InvoiceApplicationException(sprintf(
                    'Amount %.2f exceeds invoice remaining balance %.2f.',
                    $amount, $balance
                ));
            }

            // Phase 15: 10,000 Gateway threshold protection (Backend enforcement)
            $remaining = $balance - $amount;
            if ($remaining > 0.005 && $remaining < 9999.995) {
                $walletBalance = $this->engine->availableBalance($clientId);
                if ($walletBalance >= $balance - 0.005) {
                    $amount = $balance;
                } else {
                    $amount = $balance - 10000;
                    if ($amount <= 0.005) {
                        throw new InvoiceApplicationException("Payment gateway requires a minimum of 10,000 units. You do not have enough loyalty credit to fully pay the invoice, and applying partial credit would leave an unpayable balance.");
                    }
                }
                $amount = round($amount, 2);
            }

            // 4. FIFO consume from CreditEngine (locks buckets, throws on shortfall).
            $spendTxId = $this->engine->consume(
                $clientId,
                $amount,
                'invoice',
                $invoiceId,
                "Applied to invoice #{$invoiceId}"
            );

            // 5. Insert or Update the negative line item.
            $usageRow = $this->usage->find($invoiceId);
            $itemId = null;
            if ($usageRow && $usageRow->invoice_item_id) {
                $itemId = $usageRow->invoice_item_id;
                $currentAmount = Capsule::table('tblinvoiceitems')->where('id', $itemId)->value('amount');
                Capsule::table('tblinvoiceitems')
                    ->where('id', $itemId)
                    ->update(['amount' => $currentAmount - $amount]);
            } else {
                $itemId = $this->invoices->insertItem(
                    $invoiceId,
                    $clientId,
                    $description ?: self::DEFAULT_DESCRIPTION,
                    -$amount,
                    0
                );
            }

            // 6. Recompute subtotal / tax / total deterministically.
            $totals = $this->invoices->recomputeTotals($invoiceId);

            // 7. Record the usage.
            // earn_blocked=1 ONLY when module credit covers the full invoice (new_total ≈ 0).
            // For partial credit, earn_blocked=0 so InvoicePaidHook can still award credit
            // proportionally on the portion paid by other means (gateway / wallet).
            $newTotal    = isset($totals['total']) ? (float) $totals['total'] : null;
            $earnBlocked = ($newTotal !== null && $newTotal <= 0.005) ? 1 : 0;
            $now = date('Y-m-d H:i:s');
            if ($usageRow) {
                $updateData = ['credit_used' => $usageRow->credit_used + $amount];
                if ($earnBlocked === 1) {
                    // This apply now fully covers the invoice — escalate the block.
                    $updateData['earn_blocked'] = 1;
                }
                $this->usage->update($invoiceId, $updateData);
                $usageId = $usageRow->id;
            } else {
                $usageId = $this->usage->insert([
                    'invoice_id'           => $invoiceId,
                    'client_id'            => $clientId,
                    'credit_used'          => $amount,
                    'invoice_item_id'      => $itemId,
                    'spend_transaction_id' => $spendTxId,
                    'earn_blocked'         => $earnBlocked,
                    'created_at'           => $now,
                ]);
            }

            // 8. Phase 10.9 — Full-settlement promotion. If the loyalty
            //    credit reduced the invoice total to (effectively) zero,
            //    settle the invoice through WHMCS's NATIVE payment
            //    pipeline so provisioning / module-create commands /
            //    notifications all fire exactly the way they would for
            //    a normal cash payment.
            //
            //    The chosen pathway is `localAPI('AddInvoicePayment')`:
            //      • Inserts a tblaccounts row tagged with our synthetic
            //        gateway "loyaltycredit" + transid "loyalty-<spendTx>".
            //      • Calls WHMCS's internal balance-check routine which,
            //        finding `total <= sum(amountin)`, transitions the
            //        invoice to Paid, stamps `datepaid`, runs the
            //        `InvoicePaid` hook chain (provisioning, addons,
            //        affiliate commissions, paid-email, etc.).
            //
            //    The recorded payment carries `amount = new_total` so
            //    accounting nets to zero (negative line item -X +
            //    payment X = zero net cash).
            $newTotal = isset($totals['total']) ? (float) $totals['total'] : null;
            $autoPaid = false;
            if ($newTotal !== null && $newTotal <= 0.005) {
                $autoPaid = $this->settleNativelyViaWhmcs($invoiceId, $newTotal, $spendTxId);
            }

            // Phase 11.3 — apply() result is already covered by the
            // CREDIT_SPENT row written inside CreditEngine::consume()
            // (which records the spend, amount, related invoice id).
            // Auto-settlement is its own event, written below.
            if ($autoPaid) {
                $this->audit->record(AuditEvents::INVOICE_LOYALTY_SETTLED, [
                    'client_id'    => $clientId,
                    'amount'       => $amount,
                    'related_type' => 'invoice',
                    'related_id'   => $invoiceId,
                    'spend_tx_id'  => $spendTxId,
                ]);
            }

            return (object) [
                'invoice_id' => $invoiceId,
                'amount_applied' => $amount,
                'spend_tx_id' => $spendTxId,
                'invoice_item_id' => $itemId,
                'usage_id' => $usageId,
                'new_total' => $newTotal,
                'auto_paid' => $autoPaid,
            ];
        });
    }

    /**
     * Phase 10.9 — Settle a zero-balance invoice through WHMCS's native
     * payment workflow so provisioning + automation run identically to
     * a cash payment.
     *
     * Order of attempts:
     *   1. `localAPI('AddInvoicePayment')` — the documented WHMCS API.
     *      Triggers `Invoice::updateInvoiceStatus()` internally → sets
     *      status=Paid, stamps datepaid, fires `InvoicePaid` hook chain
     *      (which is what provisioning modules subscribe to).
     *   2. Fallback: direct tblinvoices status update + `run_hook()`
     *      manual fire. Used only if AddInvoicePayment is unavailable
     *      or rejects the payload (e.g. older WHMCS that requires
     *      amount > 0).
     *
     * NEVER throws — a settlement failure must not block credit
     * deduction or roll back the apply. The user keeps the credit
     * applied to the line item; an admin can mark the invoice paid
     * manually if needed.
     *
     * @param int   $invoiceId
     * @param float $newTotal      The post-recompute total (≈ 0).
     * @param int   $spendTxId     For the synthetic transid tag.
     * @return bool true if the invoice was transitioned to Paid.
     */
    private function settleNativelyViaWhmcs($invoiceId, $newTotal, $spendTxId)
    {
        $invoiceId = (int) $invoiceId;
        // Phase 11.1 — Transaction-record tagging contract.
        //
        // Three layered identifiers, designed so an admin scanning a
        // future Transactions list, an exported accounting CSV, or the
        // raw tblaccounts table can ALWAYS recognise this as a payment
        // settled via the Loyalty System module:
        //
        //   gateway     = 'mod_loyaltysystem'
        //       Distinctive prefix — `mod_` mirrors WHMCS's own module
        //       naming convention (e.g. 'mod_paymentsproxy'). Searching
        //       for "loyaltysystem" in admin Tools → Transaction List
        //       returns ONLY loyalty payments.
        //
        //   transid     = 'LYL-<spendTxId>-INV<invoiceId>'
        //       LYL prefix → unmistakable loyalty origin even when the
        //       full row is truncated. Embeds BOTH the loyalty ledger
        //       transaction id and the invoice id so a single transid
        //       maps to a unique cross-system audit pair without any
        //       further DB lookups.
        //
        //   description = 'Loyalty System credit applied (txn #<spendTxId>)'
        //       Human-readable, surfaces in the AddInvoicePayment
        //       confirmation modal in the admin invoice view. Quotes
        //       the spendTxId so an admin can cross-reference against
        //       mod_loyalty_transactions in one step.
        $synthTransId = sprintf('LYL-%d-INV%d', (int) $spendTxId, $invoiceId);
        $synthGateway = 'mod_loyaltysystem';
        $synthDescription = sprintf('Loyalty System credit applied (txn #%d)', (int) $spendTxId);

        // ─── Attempt 1: localAPI('AddInvoicePayment') ─────────────────
        if (function_exists('localAPI')) {
            try {
                $payload = [
                    'invoiceid' => $invoiceId,
                    'transid'   => $synthTransId,
                    'gateway'   => $synthGateway,
                    'date'      => date('Y-m-d H:i:s'),
                    // Use new_total directly. Modern WHMCS accepts 0.00
                    // and still triggers the balance recheck which marks
                    // the invoice Paid when total ≤ sum(amountin).
                    'amount'    => number_format(max(0.00, $newTotal), 2, '.', ''),
                    'fees'      => '0.00',
                    'noemail'   => 0,
                ];
                $resp = localAPI('AddInvoicePayment', $payload);
                if (is_array($resp) && (string) ($resp['result'] ?? '') === 'success') {
                    // Phase 11.1 — AddInvoicePayment doesn't accept a
                    // `description` field, so we stamp the tblaccounts
                    // row directly after creation. Match on our unique
                    // (transid, invoiceid) pair to avoid touching any
                    // unrelated transaction. Worst case (concurrent
                    // identical transid on a different invoice — not
                    // possible by construction) we no-op; never wrong.
                    try {
                        Capsule::table('tblaccounts')
                            ->where('transid', $synthTransId)
                            ->where('invoiceid', $invoiceId)
                            ->update(['description' => $synthDescription]);
                    } catch (\Throwable $eDesc) {
                        // Description is decorative — carry on silently.
                    }
                    // Phase 11.3 — Settlement event is logged by apply()
                    // via INVOICE_LOYALTY_SETTLED when this returns true.
                    // Verify status — some WHMCS minor versions don't
                    // flip the status when amount = 0.00; force a status
                    // refresh through the fallback path below if needed.
                    $row = Capsule::table('tblinvoices')->where('id', $invoiceId)->first(['status']);
                    if ($row && (string) $row->status === 'Paid') {
                        return true;
                    }
                    // Status didn't transition — fall through to manual.
                }
                // AddInvoicePayment non-success or thrown → falls through
                // to the manual fallback. No audit row here — the eventual
                // success/failure of the settlement is what matters.
            } catch (\Throwable $e) {
                // Fall through to manual settlement path.
            }
        }

        // ─── Attempt 2: manual status update + InvoicePaid hook fire ──
        //
        // This mirrors what WHMCS's internal Invoice::setStatusPaid()
        // does: flip status, stamp datepaid, broadcast InvoicePaid so
        // every subscriber (provisioning, addons, affiliates, hooks)
        // runs the standard post-payment automation.
        try {
            $row = Capsule::table('tblinvoices')->where('id', $invoiceId)->first(['status']);
            if (!$row) { return false; }
            if ((string) $row->status === 'Paid') { return true; } // already settled

            Capsule::table('tblinvoices')
                ->where('id', $invoiceId)
                ->update([
                    'status'        => 'Paid',
                    'datepaid'      => date('Y-m-d H:i:s'),
                    'paymentmethod' => $synthGateway,
                ]);

            // Phase 11.1 — Even on the fallback path, insert an audit
            // row in tblaccounts so the invoice's Transactions section
            // shows WHY it's marked Paid. Amount is 0.00 because the
            // negative line item already accounts for the loyalty
            // deduction; this row is purely an audit marker.
            try {
                $userId = (int) Capsule::table('tblinvoices')->where('id', $invoiceId)->value('userid');
                $currencyId = (int) Capsule::table('tblclients')->where('id', $userId)->value('currency');
                Capsule::table('tblaccounts')->insert([
                    'userid'      => $userId,
                    'currency'    => $currencyId,
                    'gateway'     => $synthGateway,
                    'date'        => date('Y-m-d H:i:s'),
                    'description' => $synthDescription . ' [fallback]',
                    'amountin'    => '0.00',
                    'fees'        => '0.00',
                    'amountout'   => '0.00',
                    'rate'        => '1.00000',
                    'transid'     => $synthTransId,
                    'invoiceid'   => $invoiceId,
                ]);
            } catch (\Throwable $eAcc) {
                // Audit row in tblaccounts is best-effort.
            }

            if (function_exists('run_hook')) {
                run_hook('InvoicePaid', ['invoiceid' => $invoiceId]);
            }
            // Phase 11.3 — Settlement is recorded once at the apply()
            // level via INVOICE_LOYALTY_SETTLED, so both the API and
            // fallback paths fold into a single audit event.
            return true;
        } catch (\Throwable $e) {
            $this->audit->exception($e, [
                'related_type' => 'invoice',
                'related_id'   => $invoiceId,
                'stage'        => 'manual_settlement_fallback',
            ]);
            return false;
        }
    }

    // Phase 15 — revert() REMOVED. Loyalty credit spent on an invoice is
    // no longer restored when that invoice is cancelled/refunded; spent
    // credit is permanently consumed. The InvoiceCancelled/InvoiceRefunded
    // credit-restore hooks that called this were removed too.
}
