<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\DoubleAwardPreventedException;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\InvoiceUsageRepository;
use LoyaltySystem\Repositories\ProductGroupItemRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Services\ProductGroupEarnRateService;
use WHMCS\Database\Capsule;

/**
 * Awards loyalty points when a WHMCS invoice transitions to Paid.
 *
 * Phase 14 Rewrite: Calculates earned loyalty points per invoice item
 * based on the Earn Rate matrix (New Purchase vs. Renewal).
 *
 * Phase 15: There is NO global fallback rate — an item whose product is
 * not in any Earn Rate matrix group earns 0. Earning is gated upstream
 * by the global rollout state (see hooks.php), so there is no separate
 * "enable earning" toggle.
 */
class InvoicePaidHook
{
    /** @var CreditEngine */
    private $engine;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var InvoiceUsageRepository */
    private $invoiceUsage;
    /** @var ProductGroupEarnRateService */
    private $earnRates;
    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        CreditEngine $engine,
        InvoiceRepository $invoices,
        InvoiceUsageRepository $invoiceUsage,
        ProductGroupEarnRateService $earnRates,
        ConfigRepository $config,
        AuditLogger $audit
    ) {
        $this->engine = $engine;
        $this->invoices = $invoices;
        $this->invoiceUsage = $invoiceUsage;
        $this->earnRates = $earnRates;
        $this->config = $config;
        $this->audit = $audit;
    }

    public function handle(array $vars)
    {
        $invoiceId = isset($vars['invoiceid']) ? (int) $vars['invoiceid'] : 0;
        if ($invoiceId <= 0) {
            return;
        }

        $invoice = $this->invoices->find($invoiceId);
        if (!$invoice || $invoice->status !== 'Paid') {
            return;
        }

        $clientId = (int) $invoice->userid;
        if ($clientId <= 0) {
            return;
        }

        try {
            // Fetch module-credit usage for this invoice (single query covers all cases).
            // earn_blocked=1 → invoice fully paid by module credit → no earning at all.
            // earn_blocked=0, credit_used>0 → partial module credit → earn only on the
            //   non-credit portion (proportional reduction applied after the loop).
            $usageRow   = $this->invoiceUsage->find($invoiceId);
            $creditUsed = $usageRow ? (float) $usageRow->credit_used : 0.0;
            if ($usageRow && (int) $usageRow->earn_blocked === 1) {
                return;
            }

            // Idempotency check.
            $existing = Capsule::table('mod_loyalty_transactions')
                ->where('client_id', $clientId)
                ->where('type', 'earn')
                ->where('source_type', 'invoice')
                ->where('source_id', $invoiceId)
                ->first();
            if ($existing) {
                return;
            }

            // Pre-fetch the set of relids that are renewals for Hosting items.
            // tblhosting rows that have a recurring invoice payment are renewals;
            // items linked to tblorders (new-order invoice) are new purchases.
            // Domain types are always treated as the appropriate type per WHMCS.
            $orderInvoiceIds = Capsule::table('tblorders')
                ->where('invoiceid', $invoiceId)
                ->pluck('id')
                ->all();
            $invoiceIsNewOrder = !empty($orderInvoiceIds);

            // For Hosting items: a row is a renewal when its hosting record's
            // subscription is NOT part of a new order on this invoice.
            // We cache the hosting relids that belong to new orders.
            $newOrderHostingRelids = [];
            if ($invoiceIsNewOrder) {
                // All hosting relids on this invoice that came from a new order.
                $newOrderHostingRelids = Capsule::table('tblinvoiceitems')
                    ->where('invoiceid', $invoiceId)
                    ->where('type', 'Hosting')
                    ->pluck('relid')
                    ->all();
            }
            $items = Capsule::table('tblinvoiceitems')->where('invoiceid', $invoiceId)->get();

            $totalEarn = 0.0;
            $basisTotal = 0.0;
            $rateDetails = [];

            foreach ($items as $item) {
                if ($item->type === 'AddFunds' || strpos((string) $item->description, 'Add Funds') === 0) {
                    continue;
                }
                if ($item->amount <= 0) {
                    continue;
                }

                $amount = (float) $item->amount;
                $basisTotal += $amount;

                $itemType = null;
                $itemId = null;

                if ($item->type === 'Hosting') {
                    $itemType = ProductGroupItemRepository::TYPE_PRODUCT;
                    $row = Capsule::table('tblhosting')->where('id', $item->relid)->first(['packageid']);
                    if ($row) {
                        $itemId = $row->packageid;
                    }
                } elseif (in_array($item->type, ['DomainRegister', 'DomainTransfer', 'Domain'], true)) {
                    $itemType = ProductGroupItemRepository::TYPE_DOMAIN_TLD;
                    $row = Capsule::table('tbldomains')->where('id', $item->relid)->first(['domain']);
                    if ($row) {
                        $parts = explode('.', $row->domain, 2);
                        if (count($parts) === 2) {
                            $extension = '.' . $parts[1];
                            $tldRow = Capsule::table('tbldomainpricing')->where('extension', $extension)->first(['id']);
                            if ($tldRow) {
                                $itemId = $tldRow->id;
                            }
                        }
                    }
                } elseif ($item->type === 'Addon') {
                    $itemType = ProductGroupItemRepository::TYPE_ADDON;
                    $row = Capsule::table('tblhostingaddons')->where('id', $item->relid)->first(['addonid']);
                    if ($row) {
                        $itemId = $row->addonid;
                    }
                }

                // ── Per-item new/renewal classification (Rule 1) ──────────────────
                // Domain registrations/transfers = always new purchase.
                // Addons = new if the invoice is a new-order invoice.
                // Hosting = new if this specific relid was created by a new order;
                //           otherwise it is a renewal payment.
                if (in_array($item->type, ['DomainRegister', 'DomainTransfer'], true)) {
                    $isItemRenewal = false;
                } elseif ($item->type === 'Domain') {
                    // Domain renewal (annual fee)
                    $isItemRenewal = true;
                } elseif ($item->type === 'Addon') {
                    $isItemRenewal = !$invoiceIsNewOrder;
                } elseif ($item->type === 'Hosting') {
                    $isItemRenewal = !in_array((int) $item->relid, $newOrderHostingRelids, true);
                } else {
                    $isItemRenewal = !$invoiceIsNewOrder;
                }

                $rateToUse = 0.0;
                $rateSource = 'none';

                if ($itemType && $itemId) {
                    $matrixRow = $this->earnRates->lookupForClient($clientId, $itemType, $itemId);
                    if ($matrixRow !== null) {
                        // Item IS in a product group — matrix rate applies strictly.
                        // Rule 2: if both rates are 0, this item earns 0 (no global fallback).
                        // DB stores percent (0-100); divide by 100 to get fraction for multiplication.
                        $rateToUse  = $isItemRenewal
                            ? (float) $matrixRow->renew_earn_rate / 100.0
                            : (float) $matrixRow->buy_earn_rate   / 100.0;
                        $rateSource = 'matrix';
                    }
                }

                if ($rateToUse > 0) {
                    $itemEarn   = round($amount * $rateToUse, 4); // precision preserved until final sum
                    $totalEarn += $itemEarn;
                    $rateDetails[] = "{$itemType}({$itemId}): "
                        . rtrim(rtrim(number_format($rateToUse * 100, 4), '0'), '.')
                        . "% [{$rateSource}, " . ($isItemRenewal ? 'renewal' : 'new') . "]";
                }
            }

            // If partial module credit was used, earn only on the non-credit portion.
            // creditReductionFactor = (basisTotal - creditUsed) / basisTotal
            if ($creditUsed > 0.0 && $basisTotal > 0.005) {
                $creditReductionFactor = max(0.0, 1.0 - ($creditUsed / $basisTotal));
                $totalEarn = round($totalEarn * $creditReductionFactor, 2);
            } else {
                $totalEarn = round($totalEarn, 2);
            }

            if ($totalEarn > 0) {
                $expiresAt = null;
                if (!$this->config->getBool(ConfigKeys::POINTS_NEVER_EXPIRE, false)) {
                    // Phase 15 — fractional days supported (e.g. 0.005 ≈ 7 min)
                    // for QA. Convert to seconds; floor at 1s so a 0/blank
                    // value can't create a past/now expiry.
                    $days = (float) $this->config->getFloat(ConfigKeys::POINTS_LIFETIME_DAYS, 365);
                    $seconds = (int) round($days * 86400);
                    if ($seconds < 1) { $seconds = 1; }
                    $expiresAt = date('Y-m-d H:i:s', time() + $seconds);
                }

                $description = sprintf(
                    'Earned from invoice #%d',
                    $invoiceId
                );

                $this->engine->earn(
                    $clientId,
                    $totalEarn,
                    'invoice',
                    $invoiceId,
                    $expiresAt,
                    $description,
                    null,
                    [
                        'basis' => round($basisTotal, 2),
                        'details' => implode(', ', $rateDetails),
                    ]
                );
            }
        } catch (\Throwable $e) {
            $this->audit->exception($e, [
                'client_id'    => $clientId,
                'related_type' => 'invoice',
                'related_id'   => $invoiceId,
                'hook'         => 'InvoicePaidHook',
            ]);
        }
    }
}
