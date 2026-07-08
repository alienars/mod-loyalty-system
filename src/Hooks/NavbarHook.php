<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Support\DigitLocalizer;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Support\UnitFormatter;
use WHMCS\Database\Capsule;

/**
 * TESTING TWIN of NavbarBalanceHook (experimental).
 *
 * Injects a COMPACT loyalty block into the top of the client-area account
 * dropdown (#Secondary_Navbar-Account). Three tight, right-aligned lines:
 *
 *   • tier line   — the uploaded tier icon (icon_path) beside the client's
 *                   active tier name; links to the loyalty page.
 *   • wallet line — WHMCS wallet balance (tblclients.credit), blue accent.
 *   • loyalty line— module loyalty credit (CreditEngine), amber accent.
 *
 * Gated by the same CLIENT_UI_ENABLED toggle as the production pill.
 *
 * SELF-CONTAINED: constructor deps unchanged (CreditEngine + ConfigRepository)
 * so the inline `new` in hooks.php still works with NO container change.
 * Wallet balance + tier are read directly via Capsule. Persian copy is
 * hard-coded because the lang files are off-limits during testing; promote
 * to lang keys if this replaces the production hook.
 */
class NavbarHook
{
    /** @var CreditEngine */
    private $engine;
    /** @var ConfigRepository */
    private $config;
    /** @var bool Render numbers in Persian digits (display only). */
    private $faDigits = true;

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

        try {
            $lang = new Lang('client', !empty($vars['language']) ? $vars['language'] : null);
            $this->faDigits = DigitLocalizer::isFarsi($lang->currentLanguage());

            // Loyalty credit (this module).
            $loyaltyRaw = 0.0;
            try {
                $loyaltyRaw = (float) $this->engine->availableBalance($clientId);
            } catch (\Throwable $e) {
                $loyaltyRaw = 0.0;
            }
            $loyaltyText = $this->loc(UnitFormatter::format($loyaltyRaw, $this->config));

            // WHMCS wallet balance.
            $walletText = $this->loc($this->walletBalance($clientId));

            // Active tier (name + uploaded icon).
            $tier = $this->resolveTier($clientId);

            $systemUrl = !empty($vars['systemurl']) ? rtrim((string) $vars['systemurl'], '/') . '/' : '';
            $card = $this->renderCard($tier, $walletText, $loyaltyText, $systemUrl, $lang);
            $cardJs = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $this->renderInjector($cardJs);
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ─── Data helpers ────────────────────────────────────────────────────

    /**
     * WHMCS wallet balance formatted with the client's currency prefix/suffix.
     * Decimals are dropped when the amount is whole (cleaner for Toman/Rial).
     */
    private function walletBalance($clientId)
    {
        try {
            $client = Capsule::table('tblclients')
                ->where('id', $clientId)
                ->first(['credit', 'currency']);
            if (!$client) {
                return '0';
            }
            $credit = (float) $client->credit;
            $prefix = '';
            $suffix = '';
            if (!empty($client->currency)) {
                $cur = Capsule::table('tblcurrencies')
                    ->where('id', (int) $client->currency)
                    ->first(['prefix', 'suffix']);
                if ($cur) {
                    $prefix = trim((string) $cur->prefix);
                    $suffix = trim((string) $cur->suffix);
                }
            }
            $decimals = (floor($credit) == $credit) ? 0 : 2;
            $number = number_format($credit, $decimals);
            $out = $prefix !== '' ? $prefix . $number : $number;
            if ($suffix !== '') {
                $out .= ' ' . $suffix;
            }
            return $out;
        } catch (\Throwable $e) {
            return '0';
        }
    }

    /**
     * Resolve the client's active tier: ->name and ->iconPath (relative web
     * path of the uploaded tier icon, or null). Neutral label when unassigned.
     */
    private function resolveTier($clientId)
    {
        $name = 'عضو باشگاه';
        $iconPath = null;

        try {
            $clientTier = Capsule::table('mod_loyalty_client_tiers')
                ->where('client_id', $clientId)
                ->first(['tier_id']);
            if ($clientTier) {
                $tier = Capsule::table('mod_loyalty_tiers')
                    ->where('id', (int) $clientTier->tier_id)
                    ->first(['name', 'icon_path']);
                if ($tier) {
                    if (!empty($tier->name))      { $name = (string) $tier->name; }
                    if (!empty($tier->icon_path)) { $iconPath = (string) $tier->icon_path; }
                }
            }
        } catch (\Throwable $e) {
            // keep neutral default
        }

        return (object) ['name' => $name, 'iconPath' => $iconPath];
    }

    // ─── Presentation ────────────────────────────────────────────────────

    private function renderCard($tier, $walletText, $loyaltyText, $systemUrl, Lang $lang)
    {
        $align = $lang->isRtl() ? 'right' : 'left';
        $dir = $lang->isRtl() ? 'rtl' : 'ltr';

        $tierName = $this->h($tier->name);
        $walletEsc = $this->h($walletText);
        $loyaltyEsc = $this->h($loyaltyText);
        $loyaltyUrl = $this->h($systemUrl . 'index.php?m=loyaltySystem');

        // Tier badge = the uploaded tier icon (assigned in tier settings),
        // placed at the far (reading-start) end. Shown only when one exists —
        // never an unrelated placeholder glyph.
        $tierBadge = '';
        if ($tier->iconPath !== null) {
            $iconSrc = $this->h($systemUrl . 'modules/addons/loyaltySystem/' . ltrim($tier->iconPath, '/'));
            $tierBadge = '<span class="ls-loyal-badge"><img src="' . $iconSrc . '" alt="' . $tierName . '"></span>';
        }

        // Green "+" button → add funds / top up wallet.
        $addFundsUrl = $this->h($systemUrl . 'clientarea.php?action=addfunds');

        return <<<HTML
<div class="ls-nav">
    <a class="ls-loyal" href="{$loyaltyUrl}">
        {$tierBadge}
        <span class="ls-loyal-meta">
            <span class="ls-loyal-kicker">باشگاه وفاداری</span>
            <span class="ls-loyal-tier">{$tierName}</span>
        </span>
        <span class="ls-loyal-credit">
            <span class="ls-loyal-credit-lbl">اعتبار شما</span>
            <span class="ls-loyal-credit-val">{$loyaltyEsc}</span>
        </span>
    </a>
    <a class="ls-wallet" href="{$addFundsUrl}" title="افزایش موجودی کیف پول">
        <span class="ls-wallet-plus" aria-hidden="true">{$this->plusSvg()}</span>
        <span class="ls-wallet-title">کیف پول</span>
        <span class="ls-wallet-val">{$walletEsc}</span>
    </a>
</div>
<style>
.ls-nav{direction:{$dir};text-align:{$align};font-family:inherit;padding:8px 10px;display:flex;flex-direction:column;gap:8px;}
.ls-nav *{box-sizing:border-box;text-align:{$align};}

/* ── Loyalty section — amber card, own title + labeled credit ── */
.ls-loyal{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:12px;background:linear-gradient(180deg,#fff8ec 0%,#fdf3df 100%);border:1px solid #f0e2c0;text-decoration:none;transition:border-color .15s ease;}
.ls-loyal:hover{text-decoration:none;border-color:#e6cd8f;}
.ls-loyal-badge{flex:0 0 auto;width:34px;height:34px;display:flex;align-items:center;justify-content:center;}
.ls-loyal-badge img{width:32px;height:32px;object-fit:contain;}
.ls-loyal-meta{display:flex;flex-direction:column;align-items:flex-start;line-height:1.3;min-width:0;}
.ls-loyal-kicker{font-size:11px;font-weight:700;color:#b8860b;}
.ls-loyal-tier{font-size:13px;font-weight:800;color:#5a4a26;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:120px;}
.ls-loyal-credit{margin-inline-start:auto;display:flex;flex-direction:column;align-items:flex-start;line-height:1.25;}
.ls-loyal-credit-lbl{font-size:10.5px;font-weight:600;color:#ab9257;}
.ls-loyal-credit-val{font-size:15px;font-weight:800;color:#c88a0a;}

/* ── Wallet section — distinct neutral row, green + button ── */
.ls-wallet{display:flex;align-items:center;gap:9px;padding:9px 12px;border-radius:12px;background:#f4f6fa;border:1px solid #e6ecf5;text-decoration:none;transition:background .15s ease;}
.ls-wallet:hover{text-decoration:none;background:#eaeff7;}
.ls-wallet-plus{flex:0 0 auto;width:24px;height:24px;border-radius:50%;background:#27ae60;display:flex;align-items:center;justify-content:center;box-shadow:0 2px 5px -2px rgba(39,174,96,.75);transition:background .15s ease;}
.ls-wallet-plus svg{width:12px;height:12px;display:block;}
.ls-wallet:hover .ls-wallet-plus{background:#219653;}
.ls-wallet-title{flex:0 0 auto;font-size:13px;font-weight:700;color:#2c3e50;}
.ls-wallet-val{margin-inline-start:auto;font-size:14px;font-weight:800;color:#3c5788;}
.lagom .ls-wallet:before{display:none !important;} /* Lagom-2 theme override */
</style>
HTML;
    }

    /**
     * Guarded DOMContentLoaded injector that drops the block into the top of
     * the account dropdown, after the header row. Tries the themed id first,
     * then generic fallbacks (Six / Twenty-One / Lagom-2).
     */
    private function renderInjector($cardJs)
    {
        return <<<HTML
<script>
(function () {
    function lsAcctInject() {
        try {
            if (document.querySelector(".ls-nav")) { return; }
            var menu =
                document.querySelector("#Secondary_Navbar-Account ul.dropdown-menu") ||
                document.querySelector("li.my-account ul.dropdown-menu") ||
                document.querySelector("li#Secondary_Navbar-Account ul.dropdown-menu") ||
                document.querySelector("ul.dropdown-menu.dropdown-menu-right");
            if (!menu) { return; }

            var li = document.createElement("li");
            li.className = "ls-acct-item";
            li.innerHTML = {$cardJs};

            var header = menu.querySelector(".dropdown-header");
            if (header) {
                menu.insertBefore(li, header.nextSibling);
            } else {
                menu.insertBefore(li, menu.firstChild);
            }
        } catch (e) { }
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", lsAcctInject);
    } else {
        lsAcctInject();
    }
})();
</script>
HTML;
    }

    private function plusSvg()
    {
        // Bold, rounded plus (≈3.5-unit bar thickness in a 24 grid).
        return '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path fill="#fff" d="M13.75 4a1.75 1.75 0 1 0-3.5 0v6.25H4a1.75 1.75 0 1 0 0 3.5h6.25V20a1.75 1.75 0 1 0 3.5 0v-6.25H20a1.75 1.75 0 1 0 0-3.5h-6.25V4z"/></svg>';
    }

    /** Localize digits (display only) for Persian clients. */
    private function loc($value)
    {
        return DigitLocalizer::localize((string) $value, $this->faDigits);
    }

    private function h($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
