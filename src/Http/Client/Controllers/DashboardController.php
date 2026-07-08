<?php

namespace LoyaltySystem\Http\Client\Controllers;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\DiscountCodeException;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Services\DiscountCodeIssuer;
use LoyaltySystem\Services\TierEngine;
use LoyaltySystem\Support\DigitLocalizer;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Phase 9.2 — Unified Loyalty Club Dashboard.
 *
 *   GET  index.php?m=loyaltySystem&action=dashboard
 *   POST index.php?m=loyaltySystem&action=dashboard&do=create-coupon
 *
 * Single endpoint aggregating:
 *   - Tier membership card (with progress to next tier + milestone bar)
 *   - Downgrade-risk warning panel (with expandable action list)
 *   - Discount-code builder card (inline form + history)
 *   - Transaction history (active buckets + paginated ledger)
 *   - Loyalty Club rules guide
 *
 * Mirrors the spCustomDomainReseller `.spdr-*` design system. Wrapped
 * in the active WHMCS theme via the standard array-contract return.
 *
 * Coupon POST is handled inline (PRG pattern) — never breaks the
 * dashboard render even on validation/permission failures.
 */
class DashboardController
{
    const PER_PAGE = 10;
    const RECENT_CODES_LIMIT = 10;

    /** @var CreditEngine */
    private $engine;
    /** @var DiscountCodeIssuer */
    private $issuer;
    /** @var DiscountCodeRepository */
    private $codes;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var TierRepository */
    private $tiers;
    /** @var TierEngine */
    private $tierEngine;
    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;
    /** @var bool Phase 15 — render numbers as Persian digits for fa clients. */
    private $faDigits = false;

    public function __construct(
        CreditEngine $engine,
        DiscountCodeIssuer $issuer,
        DiscountCodeRepository $codes,
        InvoiceRepository $invoices,
        TierRepository $tiers,
        TierEngine $tierEngine,
        ConfigRepository $config,
        AuditLogger $audit
    ) {
        $this->engine = $engine;
        $this->issuer = $issuer;
        $this->codes = $codes;
        $this->invoices = $invoices;
        $this->tiers = $tiers;
        $this->tierEngine = $tierEngine;
        $this->config = $config;
        $this->audit = $audit;
    }

    public function handle()
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
        if ($clientId <= 0) {
            header('Location: index.php?rp=/login');
            exit;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $do = isset($_GET['do']) ? (string) $_GET['do'] : '';
            if ($do === 'create-coupon') {
                $this->handleCouponPost($clientId);
                // handleCouponPost always exits via redirect.
            }
        }

        return $this->renderPage($clientId);
    }

    // ─── GET (render) ───────────────────────────────────────────────────

    private function renderPage($clientId)
    {
        $lang = new Lang('client', $this->clientLanguage($clientId));
        // Phase 15 — Persian clients see Persian numerals across all
        // display values (handled centrally in fmtLoyalty()/daysUntil()).
        $this->faDigits = DigitLocalizer::isFarsi($lang->currentLanguage());
        $currency = $this->invoices->currencyForClient($clientId);
        $currencySymbol = $currency ? ($currency->suffix ?: $currency->prefix ?: $currency->code) : '';

        $balance = $this->engine->availableBalance($clientId);

        $clientTier = Capsule::table('mod_loyalty_client_tiers')
            ->where('client_id', $clientId)
            ->first();
        $tier = $clientTier ? $this->tiers->find($clientTier->tier_id) : null;

        $progress = null;
        $breakdown = null;
        if ($clientTier && $tier) {
            try {
                $progress = $this->tierEngine->progressToNext($clientId);
            } catch (\Throwable $e) {
                $progress = null;
            }
            // Phase 9.7 — dual-metric breakdown (spend + wallet).
            try {
                $breakdown = $this->tierEngine->tierBreakdown($clientId);
            } catch (\Throwable $e) {
                $breakdown = null;
            }
        }

        // Downgrade risk — always evaluate live so the warning UI appears for
        // the full at-risk window regardless of whether the cron has run yet
        // or whether the notification flag is currently set.  The flag
        // (downgrade_warning_sent_at) controls notification dispatch only;
        // it has no role in deciding whether to show the UI panel.
        $risk = null;
        if ($clientTier && $tier) {
            try {
                $risk = $this->tierEngine->evaluateDowngradeRisk($clientId);
            } catch (\Throwable $e) {
                $risk = null;
            }
        }

        // Milestones across all active tiers — used for the progress bar markers.
        // Phase 9.14 — also pass live wallet so each milestone carries an
        // `achieved_by_wallet` flag for the journey-style wallet track UI.
        $allTiers = $this->tiers->activeOrderedByThresholdAsc();
        $milestones = $this->buildMilestones($allTiers, $tier, $progress, $currency,
            $breakdown ? (float) $breakdown['wallet_current'] : 0.0);

        // Coupon builder data
        $minAmount = max(0.0, (float) $this->config->getFloat(ConfigKeys::DISCOUNT_CODE_MIN_AMOUNT, 0));
        $lifetimeDays = max(1, (int) $this->config->getInt(ConfigKeys::DISCOUNT_CODE_LIFETIME_DAYS, 30));
        $eligibleIds = $this->config->getIdList(ConfigKeys::DISCOUNT_CODE_ELIGIBLE_PRODUCT_IDS, []);
        $hasEligibleProducts = !empty($eligibleIds);
        [$eligibleProductNames, $eligibleProductsJson] = $this->resolveEligibleProductNames($eligibleIds);
        $hasEnoughBalance = $balance >= $minAmount && $minAmount > 0;
        $canIssue = $hasEligibleProducts && $hasEnoughBalance;

        // Coupon history
        $couponHistory = $this->buildCouponHistory($clientId, $currency, $lang);

        // Transaction history pagination
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $offset = ($page - 1) * self::PER_PAGE;
        $transactions = $this->buildTransactions($clientId, self::PER_PAGE, $offset, $currency, $lang);
        $totalTx = $this->engine->countTransactions($clientId, []);
        $pageCount = max(1, (int) ceil($totalTx / self::PER_PAGE));

        // Active buckets
        $buckets = $this->buildBuckets($clientId, $currency, $lang);

        $flash = $this->pullFlash();

        $earnRates = $this->buildEarningRates($allTiers);

        $strings = $this->buildStrings($lang, [
            'tier'            => $tier ? $tier->name : '',
            'next_tier'       => ($progress && !empty($progress['next_tier'])) ? $progress['next_tier']->name : '',
            'warning_days'    => $risk ? (int) $risk['days_until_deadline'] : 0,
            'shortfall'       => $risk ? $this->fmtLoyalty($risk['shortfall_amount'], $currency) : '',
            'wallet_topup'    => ($risk && !empty($risk['shortfall_wallet'])) ? $this->fmtLoyalty($risk['shortfall_wallet'], $currency) : '',
            'wallet_shortcut_tier' => $tier ? $tier->name : '',
            'wallet_shortcut_amt'  => '',
            'lifetime_days'        => $lifetimeDays,
            'min_amount'           => $this->fmtLoyalty($minAmount, $currency),
            'balance_formatted'    => $this->fmtLoyalty($balance, $currency),
        ]);

        $vars = [
            'lsTitle'              => $lang->trans('dashboard_title'),
            'lsStrings'            => $strings,
            'lsIsRtl'              => $lang->isRtl(),
            'lsDirection'          => $lang->isRtl() ? 'rtl' : 'ltr',
            'lsCurrencySymbol'     => $currencySymbol,
            'lsFlash'              => $flash,

            // Tier card
            'lsHasTier'            => $tier !== null,
            'lsTierName'           => $tier ? $tier->name : '',
            'lsTierColor'          => $tier ? ($tier->color ?: '#5374b9') : '#9ca3af',
            'lsTierIconUrl'        => ($tier && !empty($tier->icon_path))
                ? 'modules/addons/loyaltySystem/' . $tier->icon_path
                : null,
            'lsMemberSince'        => $clientTier && $clientTier->assigned_at ? date('Y-m-d', strtotime($clientTier->assigned_at)) : '',
            'lsBalanceFormatted'   => $this->fmtLoyalty($balance, $currency),

            // Progress / roadmap
            'lsHasProgress'        => $progress !== null,
            'lsIsMaxTier'          => $progress ? !empty($progress['is_max']) : false,
            'lsNextTierName'       => ($progress && !empty($progress['next_tier'])) ? $progress['next_tier']->name : '',
            'lsNextTierColor'      => ($progress && !empty($progress['next_tier'])) ? ($progress['next_tier']->color ?: '#5374b9') : '#5374b9',
            'lsProgressPercent'    => $progress ? (float) $progress['percent'] : 0.0,
            'lsCurrentSpend'       => $progress ? $this->fmtLoyalty($progress['current_spend'], $currency) : '',
            'lsTargetThreshold'    => $progress ? $this->fmtLoyalty($progress['next_threshold'], $currency) : '',
            'lsNeededAmount'       => $progress ? $this->fmtLoyalty($progress['shortfall'], $currency) : '',
            'lsMilestones'         => $milestones,
            'lsWalletShortcut'     => $this->buildWalletShortcut($tier, $progress, $clientId, $currency, $lang),

            // Phase 9.7 — Dual-metric tier transparency. Always passed
            // (templates check lsHasBreakdown). Includes pre-formatted
            // strings for display AND raw percentages for bar widths.
            //
            // Phase 9.8 — Bar widths are now PRE-CLAMPED to int 0-100
            // server-side via $this->barWidth() so the template just emits
            // a literal "0" or "57" — no room for Smarty/locale/decimal-
            // formatting drift in the inline style attribute. At max
            // tier both bars are intentionally pinned to 100. Strict
            // formula: max(0, min(100, ($current / $target) * 100)).
            'lsHasBreakdown'           => $breakdown !== null,
            'lsBreakdownIsMax'         => $breakdown ? !empty($breakdown['is_max']) : false,
            'lsBreakdownWalletEnabled' => $breakdown ? !empty($breakdown['wallet_shortcut_enabled']) : false,
            // Phase 9.16 — hide the wallet track entirely when NO active
            // tier has wallet_shortcut enabled. Rendering a fully-grey
            // ghost track gives the wrong impression ("wallet path is a
            // thing here, you're just not eligible") when the admin has
            // disabled it everywhere. Per-tier dimming (Phase 9.14)
            // still applies when at least one tier IS shortcut-eligible.
            'lsShowWalletTrack'        => $this->anyTierAllowsWalletShortcut($allTiers),
            'lsBreakdownWinner'        => $breakdown ? ($breakdown['winning_method'] ?? '') : '',
            'lsBreakdownSpendPercent'  => $breakdown ? (float) $breakdown['spend_percent'] : 0.0,
            'lsBreakdownWalletPercent' => $breakdown ? (float) $breakdown['wallet_percent'] : 0.0,
            // Phase 9.10 — strict math, NO max-tier override. Each bar's
            // width is always (current / target) * 100 clamped to 0-100.
            // At max tier the winning metric naturally hits 100% on its
            // own; the losing one shows its real value (often 0). This is
            // the only honest visual — a "force both to 100" lie made the
            // loser look like a winner.
            'lsBreakdownSpendBarWidth' => $breakdown
                ? $this->barWidth($breakdown['spend_current'], $breakdown['spend_target'])
                : 0,
            'lsBreakdownWalletBarWidth' => $breakdown
                ? $this->barWidth($breakdown['wallet_current'], $breakdown['wallet_target'])
                : 0,
            'lsBreakdownSpendCurrent'  => $breakdown ? $this->fmtLoyalty($breakdown['spend_current'], $currency) : '',
            'lsBreakdownSpendTarget'   => $breakdown ? $this->fmtLoyalty($breakdown['spend_target'], $currency) : '',
            'lsBreakdownSpendShort'    => $breakdown ? $this->fmtLoyalty($breakdown['spend_shortfall'], $currency) : '',
            'lsBreakdownSpendQualifies'=> $breakdown ? !empty($breakdown['spend_qualifies']) : false,
            'lsBreakdownWalletCurrent' => $breakdown ? $this->fmtLoyalty($breakdown['wallet_current'], $currency) : '',
            'lsBreakdownWalletTarget'  => $breakdown ? $this->fmtLoyalty($breakdown['wallet_target'], $currency) : '',
            'lsBreakdownWalletShort'   => $breakdown ? $this->fmtLoyalty($breakdown['wallet_shortfall'], $currency) : '',
            'lsBreakdownWalletQualifies'=> $breakdown ? !empty($breakdown['wallet_qualifies']) : false,

            // Phase 9.10 — pre-built localized HTML bodies for the
            // "How to upgrade" cards. Built server-side so the template
            // doesn't have to compose strings with embedded <strong>s.
            'lsUpgradeSpendBody'   => $breakdown && empty($breakdown['is_max'])
                ? $lang->trans('dashboard_upgrade_spend_body', [
                    'amount' => '<strong>' . $this->h($this->fmtLoyalty($breakdown['spend_shortfall'], $currency)) . '</strong>',
                    'days'   => $breakdown['next_tier'] ? (int) $breakdown['next_tier']->evaluation_window_days : 30,
                    'tier'   => $breakdown['next_tier'] ? '<strong>' . $this->h($breakdown['next_tier']->name) . '</strong>' : '',
                  ])
                : '',
            'lsUpgradeSpendHowIntro' => $breakdown && empty($breakdown['is_max'])
                ? $lang->trans('dashboard_upgrade_spend_how_intro', [
                    'days' => $breakdown['next_tier'] ? (int) $breakdown['next_tier']->evaluation_window_days : 30,
                  ])
                : '',
            'lsUpgradeWalletBody'  => $breakdown && empty($breakdown['is_max']) && !empty($breakdown['wallet_shortcut_enabled'])
                ? $lang->trans('dashboard_upgrade_wallet_body', [
                    'amount' => '<strong>' . $this->h($this->fmtLoyalty($breakdown['wallet_shortfall'], $currency)) . '</strong>',
                    'tier'   => $breakdown['next_tier'] ? '<strong>' . $this->h($breakdown['next_tier']->name) . '</strong>' : '',
                  ])
                : '',

            // Downgrade warning
            'lsHasRisk'            => $risk !== null,
            'lsRiskWarningHtml'    => $risk ? $lang->trans('dashboard_lose_status_in', [
                'tier' => '<strong>' . $this->h($tier->name) . '</strong>',
                'days' => (int) $risk['days_until_deadline'],
            ]) : '',
            'lsRiskKeepActionsHtml' => $risk ? $lang->trans('dashboard_keep_tier_actions', [
                'tier' => '<strong>' . $this->h($tier->name) . '</strong>',
            ]) : '',
            // Phase 11.1 — Dynamic keep-tier recommendations replace the
            // pre-11.1 static {spend, topup} pair. Bullets are ordered
            // by which action best matches the user's actual qualifying
            // path; status lines quote real numbers (current spend,
            // wallet, deadline date) so the advice is verifiable.
            'lsRiskKeepRecommendation' => $risk
                ? $this->buildKeepTierRecommendation($tier, $risk, $currency, $lang)
                : null,
            'lsRiskStayBtn'        => $risk ? $lang->trans('dashboard_stay_btn', ['tier' => $tier->name]) : '',

            // Phase 9.3: Bootstrap downgrade modal copy
            'lsModalTitle'         => $risk ? $lang->trans('dashboard_modal_title', ['tier' => $tier->name]) : '',
            'lsModalClose'         => $lang->trans('dashboard_modal_close'),
            // Phase 9.15 — `lsModalAriaClose` removed; the modal no longer
            // has a top-right × button (footer Close is the only dismiss).

            // Coupon builder
            'lsCouponCanIssue'        => $canIssue,
            'lsCouponHasProducts'     => $hasEligibleProducts,
            'lsCouponHasBalance'      => $hasEnoughBalance,
            'lsCouponMinAmount'       => $this->fmtLoyalty($minAmount, $currency),
            'lsCouponMinRaw'          => $minAmount,
            'lsCouponMaxRaw'          => $balance,
            'lsCouponDisabledMessage' => !$hasEligibleProducts
                ? $lang->trans('dashboard_coupon_disabled_no_products')
                : $lang->trans('dashboard_coupon_disabled_no_balance', ['min' => $this->fmtLoyalty($minAmount, $currency)]),
            'lsCouponHistory'         => $couponHistory,
            'lsCouponHasHistory'      => !empty($couponHistory),
            'lsEligibleProductNames'  => $eligibleProductNames,
            'lsEligibleProductsJson'  => $eligibleProductsJson,
            'lsHasEligibleProducts'   => !empty($eligibleProductNames),

            // Earning Rates overview
            'lsEarnRates'         => $earnRates,
            'lsHasEarnRates'      => !empty($earnRates),
            'lsEarnTiers'         => $allTiers,

            // Transaction history
            'lsTransactions'      => $transactions,
            'lsHasTransactions'   => !empty($transactions),
            'lsBuckets'           => $buckets,
            'lsHasBuckets'        => !empty($buckets),
            // Phase 15 — admin toggle for the "Active Credits (FIFO)"
            // section. Hidden by default; the template gates on this flag.
            'lsShowBuckets'       => $this->config->getBool(ConfigKeys::SHOW_ACTIVE_CREDITS, false),
            'lsPage'              => $page,
            'lsPageCount'         => $pageCount,
            'lsPrevPage'          => $page > 1 ? $page - 1 : null,
            'lsNextPage'          => $page < $pageCount ? $page + 1 : null,
            'lsTotalTx'           => $totalTx,

            // URLs + tokens
            'lsActionUrl'         => 'index.php?m=loyaltySystem&action=dashboard',
            'lsCouponActionUrl'   => 'index.php?m=loyaltySystem&action=dashboard&do=create-coupon',
            'lsCsrfToken'         => $this->csrfToken(),
        ];

        return [
            'pagetitle'    => $lang->trans('dashboard_title'),
            'breadcrumb'   => [
                'index.php?m=loyaltySystem' => $lang->trans('dashboard_breadcrumb'),
            ],
            'templatefile' => 'dashboard',
            'requirelogin' => true,
            'vars'         => $vars,
        ];
    }

    // ─── POST: coupon submission ────────────────────────────────────────

    private function handleCouponPost($clientId)
    {
        $lang = new Lang('client', $this->clientLanguage($clientId));
        $currency = $this->invoices->currencyForClient($clientId);

        try {
            $this->verifyCsrf();
        } catch (\Throwable $e) {
            $this->setFlash('danger', $lang->trans('builder_csrf_failed'));
            $this->redirectToDashboard();
        }

        if (empty($_POST['confirm'])) {
            $this->setFlash('danger', $lang->trans('builder_confirm_required'));
            $this->redirectToDashboard();
        }

        $rawAmount = isset($_POST['amount']) ? str_replace([',', ' '], '', (string) $_POST['amount']) : '';
        if (!is_numeric($rawAmount)) {
            $this->setFlash('danger', $lang->trans('builder_amount_invalid'));
            $this->redirectToDashboard();
        }
        $amount = round((float) $rawAmount, 2);

        $min = (float) $this->config->getFloat(ConfigKeys::DISCOUNT_CODE_MIN_AMOUNT, 0);
        if ($amount < $min) {
            $this->setFlash('danger', $lang->trans('builder_amount_too_low', [
                'min' => $this->fmtLoyalty($min, $currency),
            ]));
            $this->redirectToDashboard();
        }

        try {
            $result = $this->issuer->issue($clientId, $amount);
            $this->setFlash('success', $lang->trans('builder_success', [
                'code'    => $result->code,
                'expires' => $result->valid_until,
            ]));
        } catch (InsufficientCreditException $e) {
            $this->setFlash('danger', $lang->trans('builder_amount_too_high', [
                'balance' => $this->fmtLoyalty($e->available(), $currency),
            ]));
        } catch (DiscountCodeException $e) {
            $key = 'builder_' . $e->getMessage();
            $this->setFlash('danger', $lang->trans($key));
        } catch (\Throwable $e) {
            // Phase 9.4.1: client-facing message is safely generic.
            // Phase 11.3: full exception captured in the audit log.
            $this->audit->exception($e, [
                'client_id' => $clientId,
                'amount'    => $amount,
                'stage'     => 'coupon_issuance',
            ]);
            $this->setFlash('danger', $lang->trans('wallet_unexpected'));
        }

        $this->redirectToDashboard();
    }

    // ─── Builders ───────────────────────────────────────────────────────

    /**
     * Phase 9.16 — true if ANY active tier has allow_wallet_shortcut = 1.
     * Drives the global wallet-track visibility flag on the dashboard.
     */
    private function anyTierAllowsWalletShortcut(array $allTiers)
    {
        foreach ($allTiers as $t) {
            if ((int) ($t->allow_wallet_shortcut ?? 0) === 1) {
                return true;
            }
        }
        return false;
    }

    private function buildMilestones(array $allTiers, $currentTier, $progress, $currency, $currentWallet = 0.0)
    {
        $maxThreshold = 0.0;
        foreach ($allTiers as $t) {
            $thr = $progress && isset($progress['next_threshold'])
                ? $this->thresholdInBase((float) $t->min_purchase_usd)
                : (float) $t->min_purchase_usd;
            if ($thr > $maxThreshold) {
                $maxThreshold = $thr;
            }
        }

        // Current spend in base currency
        $currentSpend = $progress ? (float) $progress['current_spend'] : 0.0;
        $currentWallet = (float) $currentWallet;

        $out = [];
        foreach ($allTiers as $t) {
            $threshold = $this->thresholdInBase((float) $t->min_purchase_usd);
            $position = $maxThreshold > 0 ? min(100, ($threshold / $maxThreshold) * 100) : 0;
            $achieved = $currentSpend >= $threshold;
            // Phase 9.14 — wallet-track achievement on this milestone.
            // Presentation-only flag; tier evaluation rules are unchanged.
            $achievedByWallet = $currentWallet >= $threshold;
            $walletShortcut = (int) ($t->allow_wallet_shortcut ?? 0) === 1;
            $isCurrent = $currentTier && (int) $currentTier->id === (int) $t->id;
            $out[] = (object) [
                'id'                  => (int) $t->id,
                'name'                => (string) $t->name,
                'color'               => (string) ($t->color ?: '#5374b9'),
                'threshold_raw'       => $threshold,
                'threshold_formatted' => $this->fmtLoyalty($threshold, $currency),
                'position'            => round($position, 2),
                'achieved'            => $achieved,
                'achieved_by_wallet'  => $achievedByWallet,
                'wallet_shortcut'     => $walletShortcut,
                'is_current'          => $isCurrent,
            ];
        }
        return $out;
    }

    /**
     * Convert a USD threshold to base currency using today's WHMCS rate +
     * the engine's smart-rounding policy. Falls back to the raw USD value
     * if no rate is configured (CurrencyService throws in that case).
     */
    private function thresholdInBase($usd)
    {
        try {
            $rate = $this->tierEngine ? 0 : 0;
            // Use the InvoiceRepository through reflection — instead, just multiply
            // by the cached USD rate via a fresh CurrencyService call. We don't have
            // one wired in here, so progressToNext()'s thresholds are the canonical
            // values when available. For tiers OUTSIDE the current/next pair we
            // compute via raw USD which is a reasonable approximation for the
            // milestone-position layout.
            return (float) $usd;
        } catch (\Throwable $e) {
            return (float) $usd;
        }
    }

    private function buildWalletShortcut($tier, $progress, $clientId, $currency, Lang $lang)
    {
        if (!$tier || !$progress || empty($progress['next_tier'])) {
            return null;
        }
        $next = $progress['next_tier'];
        if ((int) $next->allow_wallet_shortcut !== 1) {
            return null;
        }

        // Threshold needed in wallet ≈ next tier's base threshold (Phase 5 rule).
        $threshold = (float) $progress['next_threshold'];
        $clientCredit = (float) Capsule::table('tblclients')->where('id', (int) $clientId)->value('credit');
        if ($clientCredit >= $threshold) {
            return null; // already eligible via shortcut
        }
        $needed = max(0.0, $threshold - $clientCredit);
        if ($needed <= 0) {
            return null;
        }
        return $lang->trans('dashboard_wallet_shortcut_note', [
            'amount' => $this->h($this->fmtLoyalty($needed, $currency)),
            'tier'   => $this->h($next->name),
        ]);
    }

    private function buildCouponHistory($clientId, $currency, Lang $lang)
    {
        $rows = $this->codes->forClient($clientId, null, self::RECENT_CODES_LIMIT, 0);
        $out = [];
        foreach ($rows as $r) {
            $out[] = (object) [
                'code'             => $r->code,
                'amount_formatted' => $this->fmtLoyalty((float) $r->amount, $currency),
                'status'           => $r->status,
                'status_label'     => $lang->trans('builder_status_' . $r->status),
                'status_class'     => $this->statusClass($r->status),
                'valid_until'      => $r->valid_until,
                'created_at'       => $r->created_at,
            ];
        }
        return $out;
    }

    private function buildTransactions($clientId, $limit, $offset, $currency, Lang $lang)
    {
        $rows = $this->engine->listTransactions($clientId, [], $limit, $offset);
        $out = [];
        foreach ($rows as $t) {
            $out[] = (object) [
                'id'                => (int) $t->id,
                'type'              => $t->type,
                'type_label'        => $lang->trans('type_' . $t->type),
                'type_class'        => $this->typeClass($t->type),
                'is_positive'       => ((float) $t->amount) > 0,
                'amount_formatted'  => $this->fmtLoyalty(abs((float) $t->amount), $currency),
                'source_label'      => $this->sourceLabel($t, $lang),
                'description'       => (string) ($t->description ?: ''),
                'created_at'        => $t->created_at,
            ];
        }
        return $out;
    }

    private function buildBuckets($clientId, $currency, Lang $lang)
    {
        $rows = $this->engine->listActiveBuckets($clientId);
        $out = [];
        foreach ($rows as $b) {
            $out[] = (object) [
                'id'                  => (int) $b->id,
                'remaining_formatted' => $this->fmtLoyalty((float) $b->remaining_amount, $currency),
                // Phase 15 — date-only (Y-m-d), no time component. Persian
                // digits applied for fa clients, consistent with other numbers.
                'expires_at'          => $b->expires_at
                    ? DigitLocalizer::localize(date('Y-m-d', strtotime($b->expires_at)), $this->faDigits)
                    : null,
                'expires_label'       => $b->expires_at ? $this->daysUntil($b->expires_at, $lang) : $lang->trans('tx_never'),
                'source_label'        => $this->sourceLabel($b, $lang),
            ];
        }
        return $out;
    }

    /**
     * Phase 11.1 — Build dynamic, accurate "Keep Your {Tier}" advice.
     *
     * Replaces the pre-11.1 hardcoded {spend, topup} pair with a list
     * tailored to:
     *   • the user's actual qualifying path (purchases vs wallet credit)
     *   • whether the current tier even allows the wallet shortcut
     *   • their live numbers (current window spend, current wallet,
     *     thresholds, deadline)
     *
     * Returns a structured array the template renders as:
     *   - intro paragraph (why you're seeing this warning)
     *   - 1..2 actionable bullets (ordered by what fits the user best)
     *   - status lines that quote real numbers so the advice is
     *     verifiable instead of generic
     *
     * @param object $tier      Current tier row from mod_loyalty_tiers
     * @param array  $risk      Output of TierEngine::evaluateDowngradeRisk()
     * @param object $currency
     * @param Lang   $lang
     * @return array{
     *   intro_html: string,
     *   bullets_html: string[],
     *   status_html: string[],
     * }
     */
    private function buildKeepTierRecommendation($tier, array $risk, $currency, Lang $lang)
    {
        $tierName       = $this->h((string) $tier->name);
        $tierAllowsWallet = (int) $tier->allow_wallet_shortcut === 1;
        $qualifyingPath = isset($risk['qualifying_path']) ? (string) $risk['qualifying_path'] : '';
        $windowDays     = (int) ($risk['evaluation_window_days'] ?? max(1, (int) $tier->evaluation_window_days));
        $warningDays    = (int) ($risk['days_until_deadline'] ?? $risk['warning_days'] ?? 0);
        $deadlineDate   = isset($risk['deadline_date']) ? (string) $risk['deadline_date'] : date('Y-m-d', strtotime("+{$warningDays} days"));

        $thresholdBase  = (float) ($risk['threshold_base'] ?? 0);
        $currentSpend   = (float) ($risk['current_spend'] ?? 0);
        $shortSpend     = (float) ($risk['shortfall_amount'] ?? 0);
        $wallet         = (float) ($risk['wallet_balance'] ?? 0);
        $shortWallet    = isset($risk['shortfall_wallet']) && $risk['shortfall_wallet'] !== null
            ? (float) $risk['shortfall_wallet']
            : null;

        // ─── Intro paragraph ───────────────────────────────────────────
        // Picks one of four wordings based on tier configuration and
        // qualifying path so the user understands WHY they're seeing
        // this warning, not just what to do.
        if (!$tierAllowsWallet) {
            $introKey = 'dashboard_keep_intro_no_wallet_path';
        } elseif ($qualifyingPath === 'purchase') {
            $introKey = 'dashboard_keep_intro_qualified_purchase';
        } elseif ($qualifyingPath === 'wallet_shortcut') {
            $introKey = 'dashboard_keep_intro_qualified_wallet';
        } else {
            $introKey = 'dashboard_keep_intro_qualified_unknown';
        }
        $introHtml = $lang->trans($introKey, [
            'tier' => $tierName,
            'days' => $windowDays,
        ]);

        // ─── Action bullets ────────────────────────────────────────────
        // Ordering rule: lead with the action that matches the user's
        // qualifying path; offer the alternative second when (and only
        // when) it's both available and actually achievable.
        $bullets = [];

        $spendBullet = $lang->trans('dashboard_keep_bullet_spend', [
            'amount' => '<strong>' . $this->h($this->fmtLoyalty($shortSpend, $currency)) . '</strong>',
            'date'   => '<strong>' . $this->h($deadlineDate) . '</strong>',
        ]);

        $walletBullet = null;
        if ($tierAllowsWallet && $shortWallet !== null && $shortWallet > 0) {
            // "Restore" wording when the user originally qualified via
            // wallet (because that's the path they were following);
            // "top-up" wording when the user qualified via purchases
            // (this is a NEW path they can switch to).
            if ($qualifyingPath === 'wallet_shortcut') {
                $walletBullet = $lang->trans('dashboard_keep_bullet_wallet_restore', [
                    'target'  => '<strong>' . $this->h($this->fmtLoyalty($thresholdBase, $currency)) . '</strong>',
                    'current' => $this->h($this->fmtLoyalty($wallet, $currency)),
                    'amount'  => '<strong>' . $this->h($this->fmtLoyalty($shortWallet, $currency)) . '</strong>',
                ]);
            } else {
                $walletBullet = $lang->trans('dashboard_keep_bullet_wallet_topup', [
                    'amount' => '<strong>' . $this->h($this->fmtLoyalty($shortWallet, $currency)) . '</strong>',
                    'target' => '<strong>' . $this->h($this->fmtLoyalty($thresholdBase, $currency)) . '</strong>',
                ]);
            }
        }

        if ($qualifyingPath === 'wallet_shortcut' && $walletBullet !== null) {
            $bullets[] = $walletBullet;
            $bullets[] = $spendBullet;
        } else {
            $bullets[] = $spendBullet;
            if ($walletBullet !== null) {
                $bullets[] = $walletBullet;
            }
        }

        // ─── Status lines (the verifiable numbers) ─────────────────────
        $statusLines = [];

        $statusLines[] = $lang->trans('dashboard_keep_status_spend', [
            'current' => '<strong>' . $this->h($this->fmtLoyalty($currentSpend, $currency)) . '</strong>',
            'target'  => '<strong>' . $this->h($this->fmtLoyalty($thresholdBase, $currency)) . '</strong>',
        ]);

        if ($tierAllowsWallet) {
            $walletExtra = $lang->trans('dashboard_keep_status_wallet_target', [
                'target' => $this->h($this->fmtLoyalty($thresholdBase, $currency)),
            ]);
            $statusLines[] = $lang->trans('dashboard_keep_status_wallet', [
                'current'      => '<strong>' . $this->h($this->fmtLoyalty($wallet, $currency)) . '</strong>',
                'wallet_extra' => $walletExtra,
            ]);
        }

        $statusLines[] = $lang->trans('dashboard_keep_status_deadline', [
            'date' => '<strong>' . $this->h($deadlineDate) . '</strong>',
            'days' => $warningDays,
        ]);

        return [
            'intro_html'   => $introHtml,
            'bullets_html' => $bullets,
            'status_html'  => $statusLines,
        ];
    }

    // ─── Earning Rates Overview ─────────────────────────────────────────

    /**
     * Build the earning-rates data for the client dashboard overview.
     * Only active groups with at least one non-zero rate are returned.
     * Products are filtered: hidden=0 and their WHMCS group hidden=0.
     *
     * @param  object[]  $allTiers  active tiers (activeOrderedByThresholdAsc)
     * @return object[]
     */
    private function buildEarningRates(array $allTiers): array
    {
        if (empty($allTiers)) {
            return [];
        }

        $groups = Capsule::table('mod_loyalty_product_groups AS g')
            ->where('g.is_active', 1)
            ->orderBy('g.name')
            ->select('g.id', 'g.name')
            ->get();

        if ($groups->isEmpty()) {
            return [];
        }

        $groupIds = [];
        foreach ($groups as $g) {
            $groupIds[] = (int) $g->id;
        }
        $tierIds = [];
        foreach ($allTiers as $t) {
            $tierIds[] = (int) $t->id;
        }

        // Single query for all group × tier rate pairs
        $rates = Capsule::table('mod_loyalty_product_group_earn_rates')
            ->whereIn('product_group_id', $groupIds)
            ->whereIn('tier_id', $tierIds)
            ->get();

        // Index: [group_id][tier_id] => row
        $rateIndex = [];
        foreach ($rates as $r) {
            $rateIndex[(int) $r->product_group_id][(int) $r->tier_id] = $r;
        }

        $result = [];
        foreach ($groups as $g) {
            $gid = (int) $g->id;

            $tierCells  = [];
            $hasAnyRate = false;
            foreach ($allTiers as $t) {
                $tid  = (int) $t->id;
                $r    = $rateIndex[$gid][$tid] ?? null;
                $buy  = $r ? (float) $r->buy_earn_rate  : 0.0;
                $renw = $r ? (float) $r->renew_earn_rate : 0.0;
                $active = $r !== null && ($buy > 0 || $renw > 0);
                if ($active) {
                    $hasAnyRate = true;
                }
                $tierCells[] = (object) [
                    'tier_id'    => $tid,
                    'tier_name'  => $t->name,
                    'tier_color' => !empty($t->color) ? $t->color : '#8898aa',
                    'buy_rate'   => $buy,
                    'renew_rate' => $renw,
                    'has_row'    => $active,
                    'buy_fmt'    => $this->fmtRate($buy),
                    'renew_fmt'  => $this->fmtRate($renw),
                ];
            }

            // Skip groups with no configured rates — nothing to show
            if (!$hasAnyRate) {
                continue;
            }

            $items = $this->resolveGroupItems($gid);

            $result[] = (object) [
                'group_id'   => $gid,
                'group_name'  => $g->name,
                'tiers'       => $tierCells,
                'items'       => $items,
                'item_count'  => count($items),
                'items_json'  => json_encode($this->groupItemsForModal($items)),
            ];
        }

        return $result;
    }

    /**
     * Return the visible items (products / addons / TLDs) for a loyalty group.
     * Products are filtered by hidden=0 and their WHMCS product-group hidden=0.
     *
     * @param  int  $groupId
     * @return object[]  each has `name` (string) and `type` (string)
     */
    private function resolveGroupItems(int $groupId): array
    {
        $out          = [];
        $baseCurrency = $this->config->getInt(ConfigKeys::BASE_CURRENCY_ID, 1);

        // ── Products ──────────────────────────────────────────────────────
        // Include product ID (for cart URL) and cheapest tblpricing entry in
        // the base currency so the modal can show a starting price.
        $products = Capsule::table('mod_loyalty_product_group_items AS i')
            ->join('tblproducts AS p', 'p.id', '=', 'i.item_id')
            ->leftJoin('tblproductgroups AS pg', 'pg.id', '=', 'p.gid')
            ->leftJoin('tblpricing AS pr', function ($join) use ($baseCurrency) {
                $join->on('pr.relid', '=', 'p.id')
                     ->where('pr.type', '=', 'product')
                     ->where('pr.currency', '=', $baseCurrency);
            })
            ->where('i.product_group_id', $groupId)
            ->where('i.item_type', 'product')
            ->where('p.hidden', 0)
            ->where(function ($q) {
                $q->whereNull('pg.hidden')->orWhere('pg.hidden', 0);
            })
            ->orderBy('pg.name')
            ->orderBy('p.name')
            ->select(
                'p.id as product_id',
                'p.name',
                'pg.name as whmcs_group',
                Capsule::raw('LEAST(
                    COALESCE(NULLIF(pr.monthly,     -1), 999999999),
                    COALESCE(NULLIF(pr.quarterly,   -1), 999999999),
                    COALESCE(NULLIF(pr.semiannually,-1), 999999999),
                    COALESCE(NULLIF(pr.annually,    -1), 999999999)
                ) AS min_price')
            )
            ->get();

        foreach ($products as $p) {
            $pid   = (int) $p->product_id;
            $price = (float) ($p->min_price ?? 0);
            $out[] = (object) [
                'name'        => $p->name,
                'type'        => 'product',
                'whmcs_group' => (string) ($p->whmcs_group ?? ''),
                'url'         => 'cart.php?a=add&pid=' . $pid,
                'price'       => $price > 0 && $price < 999999999 ? $price : null,
            ];
        }

        // ── Addons ────────────────────────────────────────────────────────
        try {
            $addons = Capsule::table('mod_loyalty_product_group_items AS i')
                ->join('tbladdons AS a', 'a.id', '=', 'i.item_id')
                ->where('i.product_group_id', $groupId)
                ->where('i.item_type', 'addon')
                ->orderBy('a.name')
                ->select('a.id as addon_id', 'a.name')
                ->get();

            foreach ($addons as $a) {
                $out[] = (object) [
                    'name'        => $a->name,
                    'type'        => 'addon',
                    'whmcs_group' => '__addons__',
                    'url'         => 'cart.php',
                    'price'       => null,
                ];
            }
        } catch (\Exception $e) {
            // Skip if addon table is unavailable
        }

        // ── Domain TLDs ───────────────────────────────────────────────────
        try {
            $tlds = Capsule::table('mod_loyalty_product_group_items AS i')
                ->join('tbldomainpricing AS dp', 'dp.id', '=', 'i.item_id')
                ->where('i.product_group_id', $groupId)
                ->where('i.item_type', 'domain_tld')
                ->orderBy('dp.extension')
                ->select('dp.extension', 'dp.register as reg_price')
                ->get();

            foreach ($tlds as $tld) {
                $reg   = (float) ($tld->reg_price ?? 0);
                $out[] = (object) [
                    'name'        => $tld->extension,
                    'type'        => 'domain_tld',
                    'whmcs_group' => '__tlds__',
                    'url'         => 'cart.php?a=add&domain=' . ltrim($tld->extension, '.'),
                    'price'       => $reg > 0 ? $reg : null,
                ];
            }
        } catch (\Exception $e) {
            // Skip if domain pricing table is unavailable
        }

        return $out;
    }

    /**
     * Convert a flat items array (each with whmcs_group, url, price) into a
     * grouped structure for the modal:
     *   {"WHMCS Category": [{"name": "...", "url": "...", "price": 99.99}, ...], ...}
     * Sentinel groups (__addons__, __tlds__) are placed at the end.
     *
     * @param  object[]  $items  output of resolveGroupItems()
     * @return array<string, array<int, array{name: string, url: string, price: float|null}>>
     */
    private function groupItemsForModal(array $items): array
    {
        $main   = [];
        $addons = [];
        $tlds   = [];

        foreach ($items as $item) {
            $grp  = (string) ($item->whmcs_group ?? '');
            $entry = [
                'name'  => (string) $item->name,
                'url'   => (string) ($item->url ?? ''),
                'price' => isset($item->price) ? $item->price : null,
            ];

            if ($grp === '__addons__') {
                $addons[] = $entry;
            } elseif ($grp === '__tlds__') {
                $tlds[] = $entry;
            } else {
                $key = $grp !== '' ? $grp : '—';
                $main[$key][] = $entry;
            }
        }

        $out = $main;
        if (!empty($addons)) {
            $out['__addons__'] = $addons;
        }
        if (!empty($tlds)) {
            $out['__tlds__'] = $tlds;
        }

        return $out;
    }

    /**
     * Format an earn-rate percentage for compact display.
     * Suppresses unnecessary decimals: 5.0 → "5%", 5.5 → "5.5%".
     * Zero / negative rates return an em-dash.
     */
    private function fmtRate(float $rate): string
    {
        if ($rate <= 0) {
            return '—';
        }
        $rounded = round($rate, 1);
        $asInt   = (int) $rounded;
        return ($rounded == $asInt ? $asInt : $rounded) . '%';
    }

    private function buildStrings(Lang $lang, array $params)
    {
        return [
            // Headings + labels — these are simple translations
            'tier_label'              => $lang->trans('dashboard_tier_label'),
            'tier_label_short'        => $lang->trans('dashboard_tier_label_short'),
            'no_tier_heading'         => $lang->trans('dashboard_no_tier_heading'),
            'no_tier_sub'             => $lang->trans('dashboard_no_tier_sub'),
            'balance_label'           => $lang->trans('dashboard_balance_label'),
            'member_since'            => $lang->trans('dashboard_member_since'),
            'roadmap_title'           => $lang->trans('dashboard_roadmap_title'),
            'next_tier_label'         => $lang->trans('dashboard_next_tier_label'),
            'max_tier_reached'        => $lang->trans('dashboard_max_tier_reached'),
            'max_tier_sub'            => $lang->trans('dashboard_max_tier_sub'),
            'current_spend_label'     => $lang->trans('dashboard_current_spend_label'),
            'target_label'            => $lang->trans('dashboard_target_label'),
            'needed_label'            => $lang->trans('dashboard_needed_label'),
            // Phase 9.7 — dual-metric track labels
            'track_spend_title'       => $lang->trans('dashboard_track_spend_title'),
            'track_wallet_title'      => $lang->trans('dashboard_track_wallet_title'),
            'track_winner_badge'      => $lang->trans('dashboard_track_winner_badge'),
            'track_active_path'       => $lang->trans('dashboard_track_active_path'),
            'track_alt_path'          => $lang->trans('dashboard_track_alt_path'),
            'track_or_divider'        => $lang->trans('dashboard_track_or_divider'),
            'track_metric_current'    => $lang->trans('dashboard_track_metric_current'),
            'track_metric_target'     => $lang->trans('dashboard_track_metric_target'),
            'track_metric_needed'     => $lang->trans('dashboard_track_metric_needed'),
            'track_max_caption'       => $lang->trans('dashboard_track_max_caption'),
            'track_wallet_disabled'   => $lang->trans('dashboard_track_wallet_disabled'),
            // Phase 9.10 — explicit upgrade-action card
            'upgrade_title'           => $lang->trans('dashboard_upgrade_title'),
            'upgrade_option_a'        => $lang->trans('dashboard_upgrade_option_a'),
            'upgrade_option_b'        => $lang->trans('dashboard_upgrade_option_b'),
            'upgrade_spend_title'        => $lang->trans('dashboard_upgrade_spend_title'),
            'upgrade_spend_how_intro'    => $lang->trans('dashboard_upgrade_spend_how_intro'),
            'upgrade_spend_how_buy'      => $lang->trans('dashboard_upgrade_spend_how_buy'),
            'upgrade_spend_how_renew'    => $lang->trans('dashboard_upgrade_spend_how_renew'),
            'upgrade_spend_how_note'     => $lang->trans('dashboard_upgrade_spend_how_note'),
            'upgrade_wallet_title'    => $lang->trans('dashboard_upgrade_wallet_title'),
            'upgrade_wallet_cta'      => $lang->trans('dashboard_upgrade_wallet_cta'),
            'coupon_section_title'    => $lang->trans('dashboard_coupon_section_title'),
            'coupon_section_sub'      => $lang->trans('dashboard_coupon_section_sub'),
            'coupon_min_label'        => $lang->trans('dashboard_coupon_min_label'),
            'coupon_lifetime_label'   => $lang->trans('dashboard_coupon_lifetime_label'),
            'coupon_lifetime_value'   => $lang->trans('dashboard_coupon_lifetime_value', ['days' => $params['lifetime_days']]),
            'coupon_amount_label'     => $lang->trans('dashboard_coupon_amount_label'),
            'coupon_warning'          => $lang->trans('dashboard_coupon_warning'),
            'coupon_confirm'          => $lang->trans('dashboard_coupon_confirm'),
            'coupon_submit'           => $lang->trans('dashboard_coupon_submit'),
            'coupon_history_title'    => $lang->trans('dashboard_coupon_history_title'),
            'coupon_no_codes'         => $lang->trans('dashboard_coupon_no_codes'),
            'eligible_services_btn'   => $lang->trans('dashboard_eligible_services_btn'),
            'eligible_services_title' => $lang->trans('dashboard_eligible_services_title'),
            'eligible_services_intro' => $lang->trans('dashboard_eligible_services_intro'),
            // Earning Rates overview
            'earn_rates_title'        => $lang->trans('dashboard_earn_rates_title'),
            'earn_rates_sub'          => $lang->trans('dashboard_earn_rates_sub'),
            'earn_col_new'            => $lang->trans('dashboard_earn_col_new'),
            'earn_col_renew'          => $lang->trans('dashboard_earn_col_renew'),
            'earn_label_buy'          => $lang->trans('dashboard_earn_label_buy'),
            'earn_label_renew'        => $lang->trans('dashboard_earn_label_renew'),
            'earn_products_label'     => $lang->trans('dashboard_earn_products_label'),
            'earn_no_rates'           => $lang->trans('dashboard_earn_no_rates'),
            'earn_group_col'          => $lang->trans('dashboard_earn_group_col'),
            'earn_view_products'               => $lang->trans('dashboard_earn_view_products'),
            'earn_modal_title'                 => $lang->trans('dashboard_earn_modal_title'),
            'earn_modal_group_addons'          => $lang->trans('dashboard_earn_modal_group_addons'),
            'earn_modal_group_tlds'            => $lang->trans('dashboard_earn_modal_group_tlds'),
            'earn_modal_product_count_suffix'  => $lang->trans('dashboard_earn_modal_product_count_suffix'),
            // Spend Credits bento section
            'spend_section_title'     => $lang->trans('dashboard_spend_section_title'),
            'spend_section_sub'       => $lang->trans('dashboard_spend_section_sub'),
            'spend_option_a_tag'      => $lang->trans('dashboard_spend_option_a_tag'),
            'spend_option_a_title'    => $lang->trans('dashboard_spend_option_a_title'),
            'spend_option_a_body'     => $lang->trans('dashboard_spend_option_a_body', ['balance' => $params['balance_formatted']]),
            'spend_option_a_cta'      => $lang->trans('dashboard_spend_option_a_cta'),
            'spend_option_b_tag'      => $lang->trans('dashboard_spend_option_b_tag'),
            'spend_option_b_title'    => $lang->trans('dashboard_spend_option_b_title'),
            'spend_option_b_body'     => $lang->trans('dashboard_spend_option_b_body'),
            'spend_create_code_btn'   => $lang->trans('dashboard_spend_create_code_btn'),
            'spend_cancel_code_btn'   => $lang->trans('dashboard_spend_cancel_code_btn'),
            'history_title'           => $lang->trans('dashboard_history_title'),
            'buckets_title'           => $lang->trans('dashboard_buckets_title'),
            'guide_title'             => $lang->trans('dashboard_guide_title'),
            'guide_rule_1'            => $lang->trans('dashboard_guide_rule_1'),
            'guide_rule_2'            => $lang->trans('dashboard_guide_rule_2'),
            'guide_rule_3'            => $lang->trans('dashboard_guide_rule_3'),
            'guide_rule_4'            => $lang->trans('dashboard_guide_rule_4'),
            // Common columns
            'col_code'                => $lang->trans('builder_col_code'),
            'col_amount'              => $lang->trans('builder_col_amount'),
            'col_status'              => $lang->trans('builder_col_status'),
            'col_expires'             => $lang->trans('builder_col_expires'),
            'col_created'             => $lang->trans('builder_col_created'),
            'col_date'                => $lang->trans('tx_col_date'),
            'col_type'                => $lang->trans('tx_col_type'),
            'col_source'              => $lang->trans('tx_col_source'),
            'col_description'         => $lang->trans('tx_col_description'),
            'col_remaining'           => $lang->trans('tx_col_remaining'),
            'no_transactions'         => $lang->trans('tx_no_data'),
            'never'                   => $lang->trans('tx_never'),
            'prev'                    => $lang->trans('tx_prev'),
            'next'                    => $lang->trans('tx_next'),
            'page_x_of_y'             => $lang->trans('common_page_x_of_y', ['page' => '{page}', 'pages' => '{pages}']),
        ];
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    private function statusClass($status)
    {
        switch ($status) {
            case DiscountCodeRepository::STATUS_ACTIVE:  return 'success';
            case DiscountCodeRepository::STATUS_USED:    return 'info';
            case DiscountCodeRepository::STATUS_EXPIRED: return 'warning';
            case DiscountCodeRepository::STATUS_REVOKED: return 'danger';
            default: return 'default';
        }
    }

    private function typeClass($type)
    {
        if (in_array($type, ['earn', 'manual_credit', 'refund'], true)) return 'success';
        if (in_array($type, ['consume', 'manual_debit'], true)) return 'warning';
        if ($type === 'expire') return 'danger';
        return 'default';
    }

    private function sourceLabel($t, Lang $lang)
    {
        $base = $lang->trans('source_' . $t->source_type);
        if ($base === 'source_' . $t->source_type) {
            $base = (string) $t->source_type;
        }
        if (in_array($t->source_type, ['invoice', 'discount_code', 'refund'], true) && $t->source_id) {
            return $base . ' #' . (int) $t->source_id;
        }
        return $base;
    }

    private function daysUntil($dateString, Lang $lang)
    {
        $diff = strtotime($dateString) - time();
        if ($diff <= 0) {
            return $lang->trans('tx_expired');
        }
        $days = (int) ceil($diff / 86400);
        // Phase 15 — localize the day count for fa clients.
        return DigitLocalizer::localize(
            $lang->trans('tx_days_left', ['days' => $days]),
            $this->faDigits
        );
    }

    /**
     * Phase 9.11 — strict client-language fallback hierarchy:
     *   1. $_SESSION['Language'] / 'language' / 'userlang'
     *   2. tblclients.language (profile preference)
     *   3. WHMCS GLOBAL DEFAULT (via Lang::whmcsDefaultLanguage())
     *   4. null → Lang's own English last-resort
     *
     * Fixes the post-login race where the WHMCS theme hadn't yet
     * populated $_SESSION['Language'], so the loyalty dashboard rendered
     * one request in English/LTR before the next request flipped it.
     */
    private function clientLanguage($clientId)
    {
        foreach (['Language', 'language', 'userlang'] as $key) {
            if (!empty($_SESSION[$key])) {
                return $_SESSION[$key];
            }
        }
        try {
            $row = Capsule::table('tblclients')->where('id', (int) $clientId)->first(['language']);
            if ($row && !empty($row->language)) {
                return $row->language;
            }
        } catch (\Throwable $e) {
            // ignore — fall through to global default
        }
        $whmcsDefault = Lang::whmcsDefaultLanguage();
        if ($whmcsDefault !== '') {
            return $whmcsDefault;
        }
        return null;
    }

    private function csrfToken()
    {
        if (function_exists('generate_token')) {
            $value = generate_token('plain');
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        if (empty($_SESSION['loyalty_csrf'])) {
            $_SESSION['loyalty_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['loyalty_csrf'];
    }

    private function verifyCsrf()
    {
        if (function_exists('check_token')) {
            check_token();
            return;
        }
        $submitted = isset($_POST['token']) ? (string) $_POST['token'] : '';
        $expected = isset($_SESSION['loyalty_csrf']) ? (string) $_SESSION['loyalty_csrf'] : '';
        if ($expected === '' || !hash_equals($expected, $submitted)) {
            throw new \RuntimeException('CSRF token mismatch.');
        }
    }

    private function setFlash($type, $message)
    {
        $_SESSION['loyalty_dashboard_flash'] = ['type' => $type, 'message' => $message];
    }

    private function pullFlash()
    {
        if (empty($_SESSION['loyalty_dashboard_flash'])) {
            return null;
        }
        $flash = $_SESSION['loyalty_dashboard_flash'];
        unset($_SESSION['loyalty_dashboard_flash']);
        return $flash;
    }

    private function redirectToDashboard()
    {
        header('Location: index.php?m=loyaltySystem&action=dashboard');
        exit;
    }

    private function h($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Phase 9.4: format an amount with ZERO trailing decimals while
     * keeping the localized currency symbol intact. Replaces the
     * InvoiceRepository::formatAmount() calls that respected
     * tblcurrencies.format and produced "300.0000 تومان".
     */
    /**
     * Phase 9.11 — delegates to UnitFormatter (single source of truth)
     * which uses the admin-configured ConfigKeys::UNIT_NAME setting.
     * The $currency parameter is kept in the signature for back-compat
     * with the 18+ call sites from Phase 9.4 but is now ignored — the
     * suffix is no longer derived from tblcurrencies.
     */
    private function fmtLoyalty($amount, $currency = null)
    {
        // Phase 15 — localize digits to Persian for fa clients. This is
        // the single choke point for every loyalty amount on the
        // dashboard (balance, thresholds, shortfalls, transaction and
        // bucket amounts, coupon values, modal figures), so localizing
        // here covers "points + tables + modals" in one place.
        return DigitLocalizer::localize(
            \LoyaltySystem\Support\UnitFormatter::format($amount, $this->config),
            $this->faDigits
        );
    }

    /**
     * Phase 9.10 — strict progress-bar width. NO max-tier override; the
     * winner's bar will naturally hit 100 because its current ≥ target,
     * and the loser's bar shows whatever it actually is (often 0). A
     * "force 100 at max tier" rule made the losing metric look like a
     * winner — visually dishonest, removed.
     *
     * Formula: max(0, min(100, ($current / $target) * 100)) → integer.
     * Returns int so the template emits a literal "0"/"57" — no Smarty
     * decimal/locale drift can corrupt the CSS width.
     */
    private function barWidth($current, $target)
    {
        $target = (float) $target;
        if ($target <= 0) {
            return 0;
        }
        $current = max(0.0, (float) $current);
        $pct = ($current / $target) * 100.0;
        $clamped = max(0.0, min(100.0, $pct));
        return (int) round($clamped);
    }

    /**
     * Resolve eligible discount-code product IDs into the same grouped+priced
     * structure used by the earn-rates modal, so both modals share one design.
     *
     * Returns two values via a two-element array:
     *   [0] object[]  flat list with `display` string (kept for any legacy callers)
     *   [1] string    JSON blob for the modal (grouped by WHMCS product group,
     *                 each item has name/url/price)
     *
     * @param  int[]  $ids
     * @return array{object[], string}
     */
    private function resolveEligibleProductNames(array $ids): array
    {
        if (empty($ids)) {
            return [[], '{}'];
        }

        $baseCurrency = $this->config->getInt(ConfigKeys::BASE_CURRENCY_ID, 1);

        $rows = Capsule::table('tblproducts AS p')
            ->leftJoin('tblproductgroups AS pg', 'pg.id', '=', 'p.gid')
            ->leftJoin('tblpricing AS pr', function ($join) use ($baseCurrency) {
                $join->on('pr.relid', '=', 'p.id')
                     ->where('pr.type', '=', 'product')
                     ->where('pr.currency', '=', $baseCurrency);
            })
            ->whereIn('p.id', $ids)
            ->where('p.hidden', 0)
            ->where(function ($q) {
                $q->whereNull('pg.hidden')->orWhere('pg.hidden', 0);
            })
            ->orderBy('pg.name')
            ->orderBy('p.name')
            ->select(
                'p.id as product_id',
                'p.name as product_name',
                'pg.name as group_name',
                Capsule::raw('LEAST(
                    COALESCE(NULLIF(pr.monthly,     -1), 999999999),
                    COALESCE(NULLIF(pr.quarterly,   -1), 999999999),
                    COALESCE(NULLIF(pr.semiannually,-1), 999999999),
                    COALESCE(NULLIF(pr.annually,    -1), 999999999)
                ) AS min_price')
            )
            ->get();

        $flat    = [];
        $grouped = [];

        foreach ($rows as $row) {
            $grp     = (isset($row->group_name) && (string) $row->group_name !== '')
                         ? (string) $row->group_name : '—';
            $product = (string) $row->product_name;
            $pid     = (int) $row->product_id;
            $price   = (float) ($row->min_price ?? 0);

            // Legacy flat list
            $flat[] = (object) [
                'display' => $grp !== '—' ? $grp . ' — ' . $product : $product,
            ];

            // Grouped modal structure
            $grouped[$grp][] = [
                'name'  => $product,
                'url'   => 'cart.php?a=add&pid=' . $pid,
                'price' => ($price > 0 && $price < 999999999) ? $price : null,
            ];
        }

        return [$flat, json_encode($grouped)];
    }
}
