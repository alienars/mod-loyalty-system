<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\CreditOperationException;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Repositories\ConsumptionRepository;
use LoyaltySystem\Repositories\InvoiceUsageRepository;
use LoyaltySystem\Repositories\TransactionRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Atomic FIFO ledger engine.
 *
 * All state-changing methods open a DB transaction and use FOR UPDATE
 * locks on the rows they touch — preventing double-spend, lost-update,
 * and refund races.
 *
 * Bucket rows  (type ∈ earn|manual_credit|refund) carry positive
 * remaining_amount and may have an expires_at.
 * Spend rows   (type ∈ consume|expire|manual_debit) carry negative
 * `amount`, zero remaining_amount, and link to source buckets via
 * mod_loyalty_consumptions.
 */
class CreditEngine
{
    /** @var TransactionRepository */
    private $tx;
    /** @var ConsumptionRepository */
    private $cons;
    /** @var InvoiceUsageRepository */
    private $invoiceUsage;
    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        TransactionRepository $tx,
        ConsumptionRepository $cons,
        InvoiceUsageRepository $invoiceUsage,
        ConfigRepository $config,
        AuditLogger $audit
    ) {
        $this->tx = $tx;
        $this->cons = $cons;
        $this->invoiceUsage = $invoiceUsage;
        $this->config = $config;
        $this->audit = $audit;
    }

    // ─── Reads ──────────────────────────────────────────────────────────

    public function availableBalance($clientId)
    {
        return $this->tx->availableBalance($clientId);
    }

    public function listActiveBuckets($clientId)
    {
        return $this->tx->activeBuckets($clientId);
    }

    public function listTransactions($clientId, array $filters = [], $limit = 50, $offset = 0)
    {
        return $this->tx->listForClient($clientId, $filters, $limit, $offset);
    }

    public function countTransactions($clientId, array $filters = [])
    {
        return $this->tx->countForClient($clientId, $filters);
    }

    public function transactionWithLinks($transactionId)
    {
        $row = $this->tx->find($transactionId);
        if (!$row) {
            return null;
        }
        $links = in_array($row->type, [TransactionRepository::TYPE_CONSUME,
                                        TransactionRepository::TYPE_EXPIRE,
                                        TransactionRepository::TYPE_MANUAL_DEBIT], true)
            ? $this->cons->forSpendWithSource($transactionId)
            : [];

        return (object) [
            'transaction' => $row,
            'links' => $links,
            'is_refunded' => $this->tx->refundExistsForSpend($transactionId),
        ];
    }

    // ─── Earn ───────────────────────────────────────────────────────────

    /**
     * Low-level: create a positive bucket. Called by earn() (the invoice
     * earn path computes the amount in InvoicePaidHook from the Earn Rate
     * matrix) and by manualCredit().
     *
     * Phase 11.5 — Optional $auditExtras lets the caller enrich the
     * CREDIT_EARNED audit event with rate/basis/tier metadata without
     * mutating the bucket schema. Backwards-compatible default ([]).
     */
    public function earn($clientId, $amount, $sourceType, $sourceId, $expiresAt = null, $description = '', $adminId = null, array $auditExtras = [])
    {
        return $this->createBucket(
            TransactionRepository::TYPE_EARN,
            $clientId,
            $amount,
            $sourceType,
            $sourceId,
            $expiresAt,
            $description,
            $adminId,
            $auditExtras
        );
    }

    // ─── Phase 15 — Obsolete global-earn-rate path removed ─────────────
    //
    // earnFromInvoicePayment(), computeEarnableBasis() and resolveEarnRate()
    // were deleted here. They implemented the legacy "global earn rate"
    // model (settings.earn_rate_global) and had NO live callers — the
    // active earn path is InvoicePaidHook → earn(), which derives every
    // rate from the product-group Earn Rate matrix. An item with no matrix
    // entry earns 0; there is deliberately no global fallback rate.

    public function manualCredit($clientId, $amount, $adminId, $expiresAt, $description)
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Credit amount must be positive.');
        }
        return $this->createBucket(
            TransactionRepository::TYPE_MANUAL_CREDIT,
            $clientId,
            $amount,
            'manual',
            null,
            $expiresAt,
            $description ?: 'Manual credit by admin',
            $adminId
        );
    }

    // ─── Consume / Manual Debit (FIFO) ─────────────────────────────────

    /**
     * FIFO consume. Locks bucket rows, drains in order, writes spend row,
     * and inserts one consumption-link row per bucket touched.
     *
     * @return int Spend transaction id.
     * @throws InsufficientCreditException
     */
    public function consume(
        $clientId,
        $amount,
        $sourceType,
        $sourceId,
        $description,
        $adminId = null,
        $type = TransactionRepository::TYPE_CONSUME
    ) {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Consume amount must be positive.');
        }
        $amount = round((float) $amount, 2);

        return Capsule::connection()->transaction(function () use ($clientId, $amount, $sourceType, $sourceId, $description, $adminId, $type) {
            $buckets = $this->tx->lockFifoBuckets($clientId);

            $needed = $amount;
            $plan = [];
            foreach ($buckets as $bucket) {
                if ($needed <= 0) {
                    break;
                }
                $take = min($needed, (float) $bucket->remaining_amount);
                if ($take <= 0) {
                    continue;
                }
                $plan[] = ['bucket_id' => (int) $bucket->id, 'amount' => round($take, 2)];
                $needed = round($needed - $take, 2);
            }

            if ($needed > 0) {
                $available = round($amount - $needed, 2);
                throw new InsufficientCreditException(
                    sprintf(
                        'Client #%d: needed %.2f, available %.2f, short by %.2f.',
                        $clientId, $amount, $available, $needed
                    ),
                    $amount,
                    $available
                );
            }

            $now = date('Y-m-d H:i:s');
            $spendId = $this->tx->insert([
                'client_id' => (int) $clientId,
                'type' => $type,
                'amount' => -$amount,
                'remaining_amount' => 0,
                'expires_at' => null,
                'source_type' => $sourceType,
                'source_id' => $sourceId !== null ? (int) $sourceId : null,
                'description' => $description ?: '',
                'admin_id' => $adminId !== null ? (int) $adminId : null,
                'created_at' => $now,
            ]);

            foreach ($plan as $step) {
                $this->tx->decrementRemaining($step['bucket_id'], $step['amount']);
                $this->cons->insert([
                    'spend_transaction_id' => $spendId,
                    'source_transaction_id' => $step['bucket_id'],
                    'amount' => $step['amount'],
                    'created_at' => $now,
                ]);
            }

            // Phase 11.3 — Two distinct events for the audit log:
            //   credit.spent when a consume() corresponds to a real
            //                customer spend (invoice apply etc.)
            //   credit.expired logged separately by writeExpireRow().
            // Other internal consume() calls fall under credit.spent
            // with the source_type carried in context for grouping.
            $this->audit->record(AuditEvents::CREDIT_SPENT, [
                'client_id'    => (int) $clientId,
                'amount'       => $amount,
                'related_type' => $sourceType,
                'related_id'   => $sourceId,
                'spend_tx_id'  => $spendId,
                'buckets'      => count($plan),
            ]);

            return $spendId;
        });
    }

    public function manualDebit($clientId, $amount, $adminId, $description)
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Debit amount must be positive.');
        }
        if (trim((string) $description) === '') {
            throw new \InvalidArgumentException('A description is required for manual debits.');
        }
        return $this->consume(
            $clientId,
            $amount,
            'manual',
            null,
            $description,
            $adminId,
            TransactionRepository::TYPE_MANUAL_DEBIT
        );
    }

    // ─── Refund ─────────────────────────────────────────────────────────
    //
    // Phase 15 — REMOVED. Spent loyalty credit is now permanently consumed:
    // it is never restored, not even when the backing invoice is cancelled
    // or refunded. The former refund() (which created `refund` buckets and
    // honoured the obsolete refund-grace setting), the InvoiceCancelled/
    // InvoiceRefunded restore hooks, InvoiceApplicator::revert(), and the
    // admin "Process Refund" button were all removed together. Historical
    // `refund`-type buckets created before this change remain valid balance.

    // ─── Expiration ────────────────────────────────────────────────────

    /**
     * Force-expire a single bucket immediately (admin action).
     * Returns the expire-tx id, or 0 if the bucket was already empty.
     */
    public function expireBucket($bucketId, $reason = null)
    {
        return Capsule::connection()->transaction(function () use ($bucketId, $reason) {
            $bucket = $this->tx->findLocked($bucketId);
            if (!$bucket) {
                throw new CreditOperationException("Bucket #{$bucketId} not found.");
            }
            if (!in_array($bucket->type, TransactionRepository::BUCKET_TYPES, true)) {
                throw new CreditOperationException("Transaction #{$bucketId} is not a bucket.");
            }
            if ((float) $bucket->remaining_amount <= 0) {
                return 0;
            }
            return $this->writeExpireRow($bucket, $reason);
        });
    }

    /**
     * Sweep all buckets whose expires_at has passed. Designed to be
     * called by the Phase 5 cron scheduler.
     *
     * @return int Number of buckets expired.
     */
    public function expireDue($limit = 500)
    {
        $totalExpired = 0;

        do {
            $expiredThisPass = Capsule::connection()->transaction(function () use ($limit) {
                $due = $this->tx->lockDueBuckets($limit);
                if (empty($due)) {
                    return 0;
                }
                foreach ($due as $bucket) {
                    $this->writeExpireRow($bucket, 'Auto-expired by sweep');
                }
                return count($due);
            });

            $totalExpired += $expiredThisPass;
        } while ($expiredThisPass > 0);

        // Phase 11.3 — Sweep-level events are logged via the per-bucket
        // CREDIT_EXPIRED rows below; we don't emit a separate roll-up
        // here. The cron.job_completed audit row from ExpirationSweepJob
        // covers the high-level count.
        return $totalExpired;
    }

    // ─── Internals ─────────────────────────────────────────────────────

    private function createBucket($type, $clientId, $amount, $sourceType, $sourceId, $expiresAt, $description, $adminId, array $auditExtras = [])
    {
        $amount = round((float) $amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Bucket amount must be positive.');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->tx->insert([
            'client_id' => (int) $clientId,
            'type' => $type,
            'amount' => $amount,
            'remaining_amount' => $amount,
            'expires_at' => $expiresAt,
            'source_type' => $sourceType,
            'source_id' => $sourceId !== null ? (int) $sourceId : null,
            'description' => $description ?: '',
            'admin_id' => $adminId !== null ? (int) $adminId : null,
            'created_at' => $now,
        ]);

        // Phase 11.3 — Map bucket types to audit events. CREDIT_EARNED
        // is the high-signal customer-facing event; manual_credit and
        // refund are admin/operational events with their own dedicated
        // event types (CREDIT_ADJUSTED, CREDIT_REFUNDED) so we don't
        // double-log the refund here (refund() already records).
        //
        // Phase 11.5 — $auditExtras lets the caller (InvoicePaidHook)
        // attach the resolved matrix rate, the earnable basis, and the
        // tier id to the CREDIT_EARNED audit row. This is critical for
        // post-hoc debugging: "why did client #42 earn 25K?" lives
        // entirely in the audit row, no DB join needed.
        if ($type === TransactionRepository::TYPE_EARN) {
            $context = [
                'client_id'    => (int) $clientId,
                'amount'       => $amount,
                'related_type' => $sourceType,
                'related_id'   => $sourceId,
                'tx_id'        => $id,
                'expires_at'   => $expiresAt,
            ];
            foreach ($auditExtras as $k => $v) {
                if (!isset($context[$k])) { $context[$k] = $v; }
            }
            $this->audit->record(AuditEvents::CREDIT_EARNED, $context);
        } elseif ($type === TransactionRepository::TYPE_MANUAL_CREDIT) {
            $this->audit->record(AuditEvents::CREDIT_ADJUSTED, [
                'client_id'    => (int) $clientId,
                'amount'       => $amount,
                'related_type' => $sourceType,
                'related_id'   => $sourceId,
                'admin_id'     => $adminId,
                'tx_id'        => $id,
                'expires_at'   => $expiresAt,
            ]);
        }
        // refund-type buckets are logged via refund() at the higher level.

        return $id;
    }

    /**
     * Writes the expire spend row, consumption link, and zeroes the
     * bucket. Caller must hold the bucket's row lock.
     */
    private function writeExpireRow($bucket, $reason)
    {
        $now = date('Y-m-d H:i:s');
        $amount = (float) $bucket->remaining_amount;

        $expireId = $this->tx->insert([
            'client_id' => (int) $bucket->client_id,
            'type' => TransactionRepository::TYPE_EXPIRE,
            'amount' => -$amount,
            'remaining_amount' => 0,
            'expires_at' => null,
            'source_type' => 'expiration',
            'source_id' => (int) $bucket->id,
            'description' => $reason ?: 'Bucket expired',
            'admin_id' => null,
            'created_at' => $now,
        ]);

        $this->cons->insert([
            'spend_transaction_id' => $expireId,
            'source_transaction_id' => (int) $bucket->id,
            'amount' => $amount,
            'created_at' => $now,
        ]);

        $this->tx->markExpired($bucket->id, $now);

        // Phase 11.3 — Per-bucket expiry audit event.
        $this->audit->record(AuditEvents::CREDIT_EXPIRED, [
            'client_id'    => (int) $bucket->client_id,
            'amount'       => round($amount, 2),
            'related_type' => 'transaction',
            'related_id'   => (int) $bucket->id,
            'expire_tx_id' => $expireId,
        ]);

        return $expireId;
    }
}
