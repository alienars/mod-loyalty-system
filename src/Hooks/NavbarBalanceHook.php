<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Support\UnitFormatter;

class NavbarBalanceHook
{
    /** @var CreditEngine */
    private $engine;
    /** @var ConfigRepository */
    private $config;

    public function __construct(CreditEngine $engine, ConfigRepository $config)
    {
        $this->engine = $engine;
        $this->config = $config;
    }

    public function handle(array $vars)
    {
        if (empty($vars['loggedin']) || empty($vars['client']['id'])) {
            return '';
        }
        if (!$this->config->getBool(ConfigKeys::CLIENT_UI_ENABLED, false)) {
            return '';
        }

        $clientId = (int) $vars['client']['id'];

        $balanceRaw = 0.0;
        try {
            $balanceRaw = (float) $this->engine->availableBalance($clientId);
        } catch (\Throwable $e) {
            return '';
        }

        $balanceFormatted = UnitFormatter::format($balanceRaw, $this->config);
        $lang = new Lang('client');
        $direction = $lang->isRtl() ? 'rtl' : 'ltr';

        $displayText = ($balanceRaw > 0)
            ? $balanceFormatted
            : $lang->trans('navbar_balance_empty_hint');
        $title = $lang->trans('navbar_balance_title', ['amount' => $balanceFormatted]);

        $systemUrl = !empty($vars['systemurl']) ? rtrim((string) $vars['systemurl'], '/') . '/' : '';
        $loyaltyUrl = htmlspecialchars($systemUrl . 'index.php?m=loyaltySystem', ENT_QUOTES, 'UTF-8');

        $buttonHtml = $this->renderButtonHtml($loyaltyUrl, $displayText, $title, $direction);
        $buttonHtmlJs = json_encode($buttonHtml, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<HTML
<script>
document.addEventListener("DOMContentLoaded", function () {
    try {
        if (document.querySelector('li[data-loyalty-nav="1"]')) { return; }

        var btnHtml = {$buttonHtmlJs};
        var li = document.createElement("li");
        li.setAttribute("data-loyalty-nav", "1");
        li.className = "wallet-nav-btn custom-wallet-parent";
        li.style.display = "flex";
        li.style.alignItems = "center";
        // ایجاد یک فاصله کوچک از سمت چپ تا به دکمه کیف پول نچسبد
        li.style.marginLeft = "0px"; 
        li.innerHTML = btnHtml;

        var walletLi = document.querySelector('li.custom-wallet-parent');
        if (walletLi && walletLi.parentNode) {
            // برای قرارگیری در سمت راست (در صفحات RTL)، باید قبل از دکمه فعلی در DOM درج شود
            walletLi.parentNode.insertBefore(li, walletLi);
            return;
        }

        var topNav = document.querySelector("ul.top-nav");
        if (topNav) {
            topNav.insertBefore(li, topNav.firstChild);
            return;
        }
    } catch (e) { }
});
</script>
HTML;
    }

    private function renderButtonHtml($loyaltyUrl, $displayText, $title, $direction)
    {
        $displayText = htmlspecialchars((string) $displayText, ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<a href="{$loyaltyUrl}"
   title="{$title}"
   class="wallet-link custom-wallet-btn"
   style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; height: 36px; min-width: 150px; padding: 0 15px; border-radius: 120px; background: #fff; border: 1px solid #3c5788; text-decoration: none; box-sizing: border-box; cursor: pointer; direction: rtl !important;">

    <svg viewBox="0 0 576 512" fill="none" xmlns="http://www.w3.org/2000/svg" style="width: 18px !important; height: 18px !important; min-width: 15px !important; flex-shrink: 0;">
        <path class="wallet-icon-path" fill="#3C5788" d="M552 64H448V24c0-13.3-10.7-24-24-24H152c-13.3 0-24 10.7-24 24v40H24C10.7 64 0 74.7 0 88v56c0 35.7 22.5 72.4 61.9 100.7 31.5 22.7 69.8 37.1 110 41.7C203.3 338.5 240 360 240 360v72h-48c-35.3 0-64 20.7-64 56v12c0 6.6 5.4 12 12 12h296c6.6 0 12-5.4 12-12v-12c0-35.3-28.7-56-64-56h-48v-72s36.7-21.5 68.1-73.6c40.3-4.6 78.6-19 110-41.7C553.5 216.4 576 179.7 576 144V88c0-13.3-10.7-24-24-24zM64 144v-16h64.2c1 32.6 5.8 61.2 12.8 86.2-47.5-16.4-77-49.9-77-70.2zm448 0c0 20.2-29.4 53.8-77 70.2 7-25 11.8-53.6 12.8-86.2H512v16z"/>
    </svg>

    <span class="wallet-text" style="font-size: 13px; font-weight: 700; color: #3c5788; white-space: nowrap; font-family: inherit;">
        {$displayText}
    </span>
    
</a>
HTML;
    }
}