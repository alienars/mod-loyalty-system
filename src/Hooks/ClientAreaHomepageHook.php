<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Services\TierEngine;
use LoyaltySystem\Support\DigitLocalizer;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Support\UnitFormatter;
use WHMCS\Database\Capsule;
use WHMCS\View\Menu\Item as MenuItem;

/**
 * Loyalty Club gamified widget + (optional) Downgrade Warning panel.
 *
 * Uses WHMCS's native ClientAreaHomepagePanels hook + $homePagePanels->addChild().
 * The hook is implemented by every official WHMCS theme (Six, Twenty-One,
 * Lagom 2, custom) so the theme owns positioning — no DOM injection, no
 * fallback selectors, no risk of overlap or "null is not an object" JS
 * errors. Works on every theme out of the box; theme-specific accent
 * styling is offered via the `extras.color` key but degrades gracefully
 * when a theme doesn't support it.
 *
 * Always renders for any logged-in client:
 *   - assigned tier     → real tier
 *   - no assignment yet → lowest active tier as placeholder
 *   - no tiers at all   → synthetic "Not yet ranked" placeholder
 */
class ClientAreaHomepageHook
{
    /** @var CreditEngine */
    private $engine;
    /** @var TierEngine */
    private $tierEngine;
    /** @var TierRepository */
    private $tiers;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var ConfigRepository|null Phase 9.11 — nullable for back-compat */
    private $config;
    /** @var bool Phase 15 — render numbers as Persian digits for fa clients. */
    private $faDigits = false;

    public function __construct(
        CreditEngine $engine,
        TierEngine $tierEngine,
        TierRepository $tiers,
        InvoiceRepository $invoices,
        ConfigRepository $config = null
    ) {
        $this->engine = $engine;
        $this->tierEngine = $tierEngine;
        $this->tiers = $tiers;
        $this->invoices = $invoices;
        $this->config = $config;
    }

    public function handle(MenuItem $homePagePanels)
    {
        if (empty($_SESSION['uid'])) {
            return;
        }
        // Client-facing UI master switch — when off, the dashboard widget
        // is suppressed entirely (silent rollout). Background tier/credit
        // work is unaffected; only this display surface is hidden.
        if (!$this->config || !$this->config->getBool(ConfigKeys::CLIENT_UI_ENABLED, false)) {
            return;
        }

        try {
            $clientId = (int) $_SESSION['uid'];
            // Multi-source language detection: session > tblclients.language > WHMCS default
            $lang = new Lang('client', $this->resolveClientLanguage($clientId));
            // Phase 15 — Persian numerals for fa clients (display only).
            $this->faDigits = DigitLocalizer::isFarsi($lang->currentLanguage());

            $currency = $this->invoices->currencyForClient($clientId);
            $balance = $this->engine->availableBalance($clientId);
            // Phase 9.8 — widget decimals: loyalty amounts are conceptual
            // integers ("points"). formatAmount() previously honoured
            // tblcurrencies.format (4 decimals) and produced "100,000,000.0000 تومان".
            $balanceFormatted = $this->fmtLoyalty($balance, $currency);

            $clientTier = Capsule::table('mod_loyalty_client_tiers')
                ->where('client_id', $clientId)
                ->first();

            $tier = null;
            $isPlaceholder = false;
            if ($clientTier) {
                $tier = $this->tiers->find($clientTier->tier_id);
            }
            if (!$tier) {
                $tier = $this->tiers->lowestActive();
                $isPlaceholder = true;
            }
            if (!$tier) {
                $tier = (object) [
                    'id' => 0,
                    'name' => $lang->trans('tier_widget_no_tier'),
                    'color' => '#9ca3af',
                ];
            }

            $progress = null;
            $breakdown = null;
            if ($clientTier && !$isPlaceholder) {
                try {
                    $progress = $this->tierEngine->progressToNext($clientId);
                } catch (\Throwable $e) {
                    $progress = null;
                }
                // Phase 9.17 — pull the dual-metric breakdown too so the
                // widget bar can reflect the BETTER of spend% / wallet%
                // (progressToNext() returns spend-only, which read as
                // a permanent 0% for wallet-anchored clients).
                try {
                    $breakdown = $this->tierEngine->tierBreakdown($clientId);
                } catch (\Throwable $e) {
                    $breakdown = null;
                }
            }

            // Phase 9.15 — Downgrade warning is intentionally NOT injected
            // into the WHMCS client homepage. It now appears ONLY inside
            // our dedicated module page (index.php?m=loyaltySystem) where
            // the user has full context (live progress tracks, upgrade
            // CTAs, etc.). Surfacing it on the WHMCS landing page was
            // out of place — too much weight for a top-level homepage
            // panel and forced the user to context-switch to act on it.
            //
            // The risk evaluation itself still happens inside the
            // module page via DashboardController -> evaluateDowngradeRisk().
            // No data is lost; only the homepage injection is removed.

            // ─── Main gamified Loyalty Club widget ───────────────────────
            $clubPanel = $homePagePanels->addChild('LoyaltyClubWidget', [
                // 'name' uses a slug — never user-facing English fallback.
                'name'       => 'LoyaltyClubWidget',
                'label'      => $lang->trans('tier_widget_title'),
                'icon'       => 'fa-trophy',
                'order'      => 15,
                'extras'     => ['color' => 'gold'],
                'bodyHtml'   => '',
                'footerHtml' => $this->renderFooterHtml($lang),
            ]);
            if ($clubPanel) {
                $clubPanel->setBodyHtml(
                    $this->renderWidgetBody($tier, $balanceFormatted, $progress, $isPlaceholder, $lang, $breakdown)
                );
            }
        } catch (\Throwable $e) {
            // Silent on any failure — never break the client dashboard.
            // The widget simply won't appear; other panels render normally.
        }
    }

    // ─── Widget body markup ─────────────────────────────────────────────

    private function renderWidgetBody($tier, $balanceFormatted, $progress, $isPlaceholder, Lang $lang, $breakdown = null)
    {
        $tierColor = $this->h($tier->color ?: '#d4a017');
        $tierName = $this->h($tier->name);
        $balanceEsc = $this->h($balanceFormatted);
        $direction = $lang->isRtl() ? 'rtl' : 'ltr';

        $levelPrefix = $lang->e('tier_widget_level_prefix');
        $balancePrefix = $lang->e('tier_widget_balance_prefix');
        $maxTierLabel = $lang->e('tier_widget_max_tier');
        $noTierHint = $lang->e('tier_widget_no_tier_hint');

        $iconUrl = (!empty($tier->icon_path))
            ? $this->h('modules/addons/loyaltySystem/' . $tier->icon_path)
            : null;
        $iconBadge = $iconUrl !== null
            ? '<div class="sp-widget-level-badge"><img src="' . $iconUrl . '" alt="' . $tierName . '"></div>'
            : '';

        $progressSection = $this->renderProgressSection($progress, $isPlaceholder, $maxTierLabel, $noTierHint, $lang, $breakdown);

        return <<<HTML
<style>
.sp-gamified-widget-container { --widget-bg: #ffffff; --widget-border: #e8eef6; --widget-text: #4a4a4a; --widget-heading: #2c3e50; --widget-primary: #5374b9; --widget-success: #27ae60; font-family: inherit; direction: {$direction}; text-align: center; }
.sp-gamified-widget-header { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; margin-bottom: 15px; }
.sp-gamified-widget-header .title { font-size: 1.15rem; font-weight: 500; color: #4a4a4a !important; }
.sp-gamified-widget-header .title strong { font-size: 1.35rem; font-weight: 700; }
.sp-widget-level-badge { position: relative; overflow: hidden; display: inline-block; line-height: 1; }
.sp-widget-level-badge img { width: 65px; height: auto; opacity: 0.8; }
.sp-widget-level-badge::after { content: ''; position: absolute; top: -50%; left: -60%; width: 30%; height: 200%; background: linear-gradient(to right, rgba(255,255,255,0) 0%, rgba(255,255,255,0.4) 50%, rgba(255,255,255,0) 100%); transform: rotate(25deg); }
.sp-widget-level-badge:hover::after { animation: sp-widget-shimmer-effect 0.8s 1 linear; }
@keyframes sp-widget-shimmer-effect { 0% { left: -60%; } 100% { left: 140%; } }
.sp-gamified-widget-highest-level { font-size: 1rem; font-weight: 600; color: var(--widget-success); padding-top: 10px; }
.sp-gamified-widget-progress-section { padding-top: 15px; border-top: 1px solid var(--widget-border); }
.sp-gamified-widget-progress-label { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 0.9rem; font-weight: 600; color: var(--widget-text); }
.sp-gamified-widget-progress-label .percentage { font-weight: 700; }
.sp-gamified-widget-progress-bar-container { height: 6px; background: #e9ecef; border-radius: 3px; overflow: hidden; }
.sp-gamified-widget-progress-bar { height: 100%; border-radius: 3px; background: var(--widget-primary); transition: width 1.5s cubic-bezier(0.25, 0.46, 0.45, 0.94); }
</style>
<div class="sp-gamified-widget-container">
    <div class="sp-gamified-widget-header">
        {$iconBadge}
        <div class="title">{$levelPrefix} <strong>{$tierName}</strong></div>
        <div style="font-size: 0.9rem; margin-top:5px;">{$balancePrefix} <b>{$balanceEsc}</b></div>
    </div>
    <div class="sp-gamified-widget-progress-section">
        {$progressSection}
    </div>
</div>
HTML;
    }

    private function renderProgressSection($progress, $isPlaceholder, $maxTierLabel, $noTierHint, Lang $lang, $breakdown = null)
    {
        if ($isPlaceholder) {
            return '<div style="text-align:center; padding:6px 0; color:#666; font-size:0.9rem;">' . $noTierHint . '</div>';
        }
        if (!$progress || !empty($progress['is_max'])) {
            return '<div class="sp-gamified-widget-highest-level">'
                . '<i class="fas fa-star" style="margin:0 6px;"></i> ' . $maxTierLabel
                . '</div>';
        }

        // Phase 9.17 — `progressToNext()` returns spend-only percent. For
        // wallet-anchored clients that always reads as 0% and the bar
        // looks broken. Use `tierBreakdown()` when available and pick
        // whichever metric (spend% vs wallet%) is closer to the next-tier
        // threshold — the user's BEST path. Caption underneath tells them
        // which track is being shown.
        $spendPct  = ($breakdown && isset($breakdown['spend_percent']))  ? (float) $breakdown['spend_percent']  : 0.0;
        $walletPct = ($breakdown && isset($breakdown['wallet_percent'])) ? (float) $breakdown['wallet_percent'] : 0.0;
        $walletEligible = $breakdown && !empty($breakdown['wallet_shortcut_enabled']);
        if (!$walletEligible) {
            $walletPct = 0.0;
        }

        // Fall back to progressToNext() if breakdown is unavailable for any reason.
        if ($spendPct <= 0 && $walletPct <= 0 && isset($progress['percent'])) {
            $spendPct = (float) $progress['percent'];
        }

        $useWallet = ($walletPct > $spendPct);
        $percent = max(0.0, min(100.0, $useWallet ? $walletPct : $spendPct));
        // NOTE: $percent stays ASCII — it feeds the CSS `width:` below.
        // Only the visible label text is localized to Persian digits.
        $percentDisplay = rtrim(rtrim(number_format($percent, 1), '0'), '.');
        $percentDisplay = DigitLocalizer::localize($percentDisplay, $this->faDigits);
        $nextTierName = $this->h($progress['next_tier']->name);
        $progressLabel = $lang->e('tier_widget_progress_label', ['tier' => $nextTierName]);

        $captionKey = $useWallet ? 'tier_widget_based_on_wallet' : 'tier_widget_based_on_spend';
        $caption = $this->h($lang->trans($captionKey));

        return '<div class="sp-gamified-widget-progress-label">'
            . '<span>' . $progressLabel . '</span>'
            . '<span class="percentage">' . $percentDisplay . '%</span>'
            . '</div>'
            . '<div class="sp-gamified-widget-progress-bar-container">'
            . '<div class="sp-gamified-widget-progress-bar" style="width: ' . $percent . '%;"></div>'
            . '</div>'
            . '<div class="sp-gamified-widget-progress-caption" style="margin-top:8px; font-size:0.78rem; color:var(--widget-text); text-align:center; opacity:0.8;">'
            . '<i class="fas fa-' . ($useWallet ? 'wallet' : 'coins') . '" style="margin:0 4px; font-size:0.72rem;"></i>'
            . $caption
            . '</div>';
    }

    private function renderFooterHtml(Lang $lang)
    {
        // Phase 9.3: link directly to the unified dashboard (no action param needed
        // since dashboard is the default route).
        $url = htmlspecialchars('index.php?m=loyaltySystem', ENT_QUOTES);
        return '<a href="' . $url . '" class="btn btn-block btn-default">' . $lang->e('tier_widget_view_details') . '</a>';
    }

    // Phase 9.15 — `renderDowngradeBody()` deleted along with the
    // homepage panel injection above. The downgrade warning lives
    // exclusively inside the dedicated dashboard page now.

    private function h($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Phase 9.11 — delegates to UnitFormatter so the homepage widget
     * honours the admin-configured ConfigKeys::UNIT_NAME setting (was
     * previously hardcoded to the WHMCS currency suffix). $currency
     * arg preserved for back-compat but ignored.
     */
    private function fmtLoyalty($amount, $currency = null)
    {
        // Phase 15 — localize the balance digits for fa clients.
        return DigitLocalizer::localize(
            UnitFormatter::format($amount, $this->config),
            $this->faDigits
        );
    }

    /**
     * Phase 9.11 — strict fallback chain (was breaking for fresh logins
     * where the WHMCS theme hadn't populated $_SESSION['Language'] yet,
     * causing the loyalty widget to flash English/LTR for one render):
     *   1. Active session ($_SESSION['Language'] / 'language' / 'userlang')
     *   2. tblclients.language (profile preference)
     *   3. WHMCS global default (Lang::whmcsDefaultLanguage())
     *   4. null → Lang's last-resort English
     */
    private function resolveClientLanguage($clientId)
    {
        foreach (['Language', 'language', 'userlang'] as $key) {
            if (!empty($_SESSION[$key])) {
                return $_SESSION[$key];
            }
        }
        try {
            $row = Capsule::table('tblclients')
                ->where('id', (int) $clientId)
                ->first(['language']);
            if ($row && !empty($row->language)) {
                return $row->language;
            }
        } catch (\Throwable $e) {
            // ignore — fall through to global default
        }
        $whmcsDefault = \LoyaltySystem\Support\Lang::whmcsDefaultLanguage();
        if ($whmcsDefault !== '') {
            return $whmcsDefault;
        }
        return null;
    }
}
