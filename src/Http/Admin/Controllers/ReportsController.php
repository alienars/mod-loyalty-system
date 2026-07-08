<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Reports\StatisticsService;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Services\CurrencyService;

class ReportsController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::VIEW_REPORTS;

    /** @var StatisticsService */
    private $stats;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var CurrencyService */
    private $currency;

    public function __construct(
        ConfigRepository $config,
        StatisticsService $stats,
        InvoiceRepository $invoices,
        CurrencyService $currency
    ) {
        parent::__construct($config);
        $this->stats = $stats;
        $this->invoices = $invoices;
        $this->currency = $currency;
    }

    public function index()
    {
        $base = null;
        try {
            $base = $this->currency->getBaseCurrency();
        } catch (\Throwable $e) {
            $base = null;
        }
        // Phase 9.11 — currency symbol replaced by admin-configured unit
        // name so the Reports view shows e.g. "Credit" / "تومان" / "" .
        $symbol = \LoyaltySystem\Support\UnitFormatter::unit($this->config);

        $tierDistribution = $this->stats->tierDistribution();
        $liability = $this->stats->totalLiability();
        $redemption = $this->stats->redemption30d(30);
        $topClients = $this->stats->topClientsByBalance(10);
        $codeStats = $this->stats->discountCodeStats();

        // Pre-format amounts for the view (avoids leaking number_format into Smarty/PHP templates).
        $liabilityFormatted = (object) [
            'total_amount'         => $this->fmt($liability->total_amount, $base),
            'avg_per_client'       => $this->fmt($liability->avg_per_client, $base),
            'bucket_count'         => $liability->bucket_count,
            'clients_with_balance' => $liability->clients_with_balance,
        ];

        $redemptionFormatted = (object) [
            'days'           => $redemption->days,
            'earned'         => $this->fmt($redemption->earned, $base),
            'consumed'       => $this->fmt($redemption->consumed, $base),
            'expired'        => $this->fmt($redemption->expired, $base),
            'refunded'       => $this->fmt($redemption->refunded, $base),
            'net'            => $this->fmt($redemption->net, $base),
            'net_raw'        => $redemption->net,
            'earn_count'     => $redemption->earn_count,
            'consume_count'  => $redemption->consume_count,
            'expire_count'   => $redemption->expire_count,
            'refund_count'   => $redemption->refund_count,
        ];

        $topClientsFormatted = [];
        foreach ($topClients as $c) {
            $c->balance_formatted = $this->fmt($c->balance, $base);
            $topClientsFormatted[] = $c;
        }

        $codeStatsFormatted = (object) [
            'total'                  => $codeStats->total,
            'active'                 => $codeStats->active,
            'used'                   => $codeStats->used,
            'expired'                => $codeStats->expired,
            'revoked'                => $codeStats->revoked,
            'total_value_issued'     => $this->fmt($codeStats->total_value_issued, $base),
            'total_value_used'       => $this->fmt($codeStats->total_value_used, $base),
        ];

        $this->render('reports/index', [
            'tierDistribution'    => $tierDistribution,
            'liability'           => $liabilityFormatted,
            'redemption'          => $redemptionFormatted,
            'topClients'          => $topClientsFormatted,
            'codeStats'           => $codeStatsFormatted,
            'currencySymbol'      => $symbol,
            'manageCreditBaseUrl' => $this->moduleUrl('manage-credit'),
        ]);
    }

    /**
     * Phase 9.11 — delegates to UnitFormatter so admin Reports honours
     * the same admin-configured unit suffix as the client side. The
     * $currency arg is preserved for back-compat but ignored.
     */
    private function fmt($value, $currency = null)
    {
        return \LoyaltySystem\Support\UnitFormatter::format($value, $this->config);
    }
}
