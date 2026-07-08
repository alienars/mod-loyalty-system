<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\InvoiceUsageRepository;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Support\UnitFormatter;

/**
 * Phase 6.5 — Invoice page panel rewrite.
 *
 * Uses the EXACT Lagom 2 markup supplied by the project owner:
 *   <div class="panel panel-sidebar panel-add-funds panel-view-invoice">
 *     <div class="panel-heading"><h3 class="panel-title">...</h3></div>
 *     <div class="panel-body">
 *       <form …>
 *         <input type="hidden" name="token" …>
 *         <input type="hidden" name="invoice_id" …>
 *         <div class="m-b-1x">… : <br> <b>balance</b></div>
 *         <div class="form-group">
 *           <label class="control-label">…</label>
 *           <input type="text" name="amount" value="…" class="form-control">
 *         </div>
 *         <input type="submit" value="…" class="btn btn-primary-faded btn-block">
 *       </form>
 *     </div>
 *   </div>
 *
 * All copy comes from the WHMCS addon language files via Lang('client').
 */
class ClientAreaViewInvoiceHook
{
    /** @var CreditEngine */
    private $engine;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var InvoiceUsageRepository */
    private $usage;
    /** @var ConfigRepository|null Phase 10.8 — nullable for back-compat */
    private $config;

    public function __construct(
        CreditEngine $engine,
        InvoiceRepository $invoices,
        InvoiceUsageRepository $usage,
        ConfigRepository $config = null
    ) {
        $this->engine = $engine;
        $this->invoices = $invoices;
        $this->usage = $usage;
        $this->config = $config;
    }

    public function handle(array $vars)
    {
        // Client-facing UI master switch — when off, the invoice-sidebar
        // loyalty panel (and its flash messages) are suppressed entirely
        // (silent rollout). Credit is still consumed/earned in the
        // background; only this display surface is hidden.
        if (!$this->config || !$this->config->getBool(ConfigKeys::CLIENT_UI_ENABLED, false)) {
            return '';
        }

        $template = isset($vars['templatefile']) ? (string) $vars['templatefile'] : '';
        if ($template !== 'viewinvoice') {
            return '';
        }

        $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
        $invoiceId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        if ($clientId <= 0 || $invoiceId <= 0) {
            return '';
        }

        $invoice = $this->invoices->find($invoiceId);
        if (!$invoice || (int) $invoice->userid !== $clientId) {
            return '';
        }

        // Pass WHMCS-provided language hint directly to Lang — fixes the
        // case where $_SESSION['Language'] was empty/unexpected in the
        // hook fire path and we ended up rendering English on Persian sessions.
        $langHint = isset($vars['language']) ? $vars['language'] : null;
        $lang = new Lang('client', $langHint);
        $flashHtml = $this->renderFlash($lang);
        $currency = $this->invoices->currencyForClient($clientId);

        $alreadyApplied = $this->usage->exists($invoiceId);
        $balance = $this->engine->availableBalance($clientId);
        $invoiceBalance = $this->invoices->computeBalance($invoice);

        $panelHtml = '';
        $creditUsed = 0.0;
        
        if ($alreadyApplied) {
            $u = $this->usage->find($invoiceId);
            $creditUsed = (float) $u->credit_used;
        }

        if ($invoice->status === 'Unpaid' && $balance > 0 && $invoiceBalance > 0) {
            $suggested = round(min($balance, $invoiceBalance), 2);
            $remaining = $invoiceBalance - $suggested;
            if ($remaining > 0.005 && $remaining < 9999.995) {
                $suggested = round($invoiceBalance - 10000, 2);
            }
            if ($suggested > 0) {
                $panelHtml = $this->renderApplyPanel($invoiceId, $balance, $suggested, $currency, $lang, $creditUsed);
            }
        } elseif ($alreadyApplied) {
            $panelHtml = $this->renderAppliedNotice($creditUsed, $currency, $lang);
        }

        if ($flashHtml === '' && $panelHtml === '') {
            return '';
        }
        return $flashHtml . $panelHtml . $this->renderInjectionScript();
    }

    // ─── Apply panel (owner-supplied exact markup) ──────────────────────

    private function renderApplyPanel($invoiceId, $balance, $suggested, $currency, Lang $lang, $alreadyUsed = 0.0)
    {
        // Phase 10.8 — Two bugs fixed at this single line:
        //   1. formatAmount() honoured tblcurrencies.format (4 decimals) and
        //      produced "X.0000" trailing zeros in the sidebar.
        //   2. The "تومان" suffix was hardcoded via the currency table.
        // UnitFormatter handles BOTH: integer-rounded display + the admin-
        // configured Unit Name from Settings → General. Matches the rest
        // of the module (dashboard, navbar pill, reports, admin tables).
        $balanceFormatted = $this->h(UnitFormatter::format($balance, $this->config));
        // Phase 10.9 — recompute the canonical invoice balance for the
        // hidden data-* attributes the modal JS reads. Pulled from the
        // same source the apply endpoint uses, so client-side validation
        // and server-side validation can never disagree.
        $invoiceRow = $this->invoices->find($invoiceId);
        $invoiceBalanceVal = $invoiceRow ? $this->invoices->computeBalance($invoiceRow) : (float) $suggested;
        $actionUrl = htmlspecialchars('index.php?m=loyaltySystem&action=apply', ENT_QUOTES);
        $tokenInput = $this->csrfInput();

        $title = $lang->e('wallet_title');
        $balanceLabel = $lang->e('wallet_balance_label');
        $amountLabel = $lang->e('wallet_amount_label');
        $applyButton = $lang->e('wallet_apply_button');
        $suggestedStr = htmlspecialchars((string) $suggested, ENT_QUOTES);
        $balanceMachine = htmlspecialchars((string) round((float) $balance, 2), ENT_QUOTES);
        $invoiceBalanceMachine = htmlspecialchars((string) round((float) $invoiceBalanceVal, 2), ENT_QUOTES);
        $invoiceIdInt = (int) $invoiceId;

        // Phase 10.9 — confirmation + validation modal copy (translated).
        $confirmTitle           = $lang->e('wallet_confirm_title');
        $confirmIntro           = $lang->e('wallet_confirm_intro');
        $confirmPointReview     = $lang->e('wallet_confirm_point_review');
        $confirmPointIrrev      = $lang->trans('wallet_confirm_point_irreversible');   // trusted html (<strong>)
        $confirmAmountLabel     = $lang->e('wallet_confirm_amount_label');
        $confirmButton          = $lang->e('wallet_confirm_button');
        $confirmCancel          = $lang->e('wallet_confirm_cancel');

        $invalidTitle           = $lang->e('wallet_invalid_title');
        $invalidClose           = $lang->e('wallet_invalid_close');
        // Each error string carries the formatted limit so the JS doesn't
        // have to re-format numbers — UnitFormatter is the single source.
        $errNotNumeric          = $lang->e('wallet_invalid_not_numeric');
        $errNotPositive         = $lang->e('wallet_invalid_not_positive');
        $errOverBalance         = $this->h($lang->trans(
            'wallet_invalid_over_balance',
            ['available' => UnitFormatter::format($balance, $this->config)]
        ));
        $errOverInvoice         = $this->h($lang->trans(
            'wallet_invalid_over_invoice',
            ['invoice' => UnitFormatter::format($invoiceBalanceVal, $this->config)]
        ));
        $errGatewayMin          = "Payment gateway requires a minimum of 10,000 units. You do not have enough loyalty credit to fully pay the invoice, and applying partial credit would leave an unpayable balance.";

        $usedHtml = '';
        if ($alreadyUsed > 0) {
            $usedFormatted = $this->h(UnitFormatter::format($alreadyUsed, $this->config));
            $usedMsg = $this->h($lang->trans('wallet_applied_msg', ['amount' => $usedFormatted]));
            $usedHtml = <<<HTML
            <div style="margin-bottom:12px; font-size:12px; color:#27ae60; background:#e8f8f5; padding:8px 12px; border-radius:4px; border:1px solid #d1f2eb;">
                <i class="fas fa-check-circle"></i> {$usedMsg}
            </div>
HTML;
        }

        return <<<HTML
<div id="loyaltyCreditPanel" class="panel panel-sidebar panel-add-funds panel-view-invoice" style="display:none;"
     data-loyalty-balance="{$balanceMachine}"
     data-invoice-balance="{$invoiceBalanceMachine}"
     data-err-not-numeric="{$errNotNumeric}"
     data-err-not-positive="{$errNotPositive}"
     data-err-over-balance="{$errOverBalance}"
     data-err-over-invoice="{$errOverInvoice}"
     data-err-gateway-min="{$errGatewayMin}">
    <div class="panel-heading">
        <h3 class="panel-title">{$title}</h3>
    </div>
    <div class="panel-body">
        {$usedHtml}
        <form id="loyaltyCreditForm" method="post" action="{$actionUrl}">
            {$tokenInput}
            <input type="hidden" name="invoice_id" value="{$invoiceIdInt}">
            <div class="m-b-1x">{$balanceLabel}: <br> <b>{$balanceFormatted}</b></div>
            <div class="form-group">
                <label class="control-label">{$amountLabel}</label>
                <input type="text" id="loyaltyCreditAmount" name="amount"
                       value="{$suggestedStr}" class="form-control"
                       autocomplete="off"
                       inputmode="decimal">
            </div>
            <input type="submit" value="{$applyButton}" class="btn btn-primary-faded btn-block">
        </form>
    </div>
</div>

<!-- Phase 11.1 — Confirmation modal. EXACT same Bootstrap modal pattern
     the Keep-Your-Tier modal on the loyalty dashboard uses: standard
     `.modal.fade > .modal-dialog > .modal-content`, dual-attribute
     `data-dismiss` + `data-bs-dismiss` for BS3 (Lagom 2) + BS5 (Six,
     Twenty-One). The theme paints the chrome; we stay out of its way. -->
<div class="modal fade" id="loyaltyConfirmModal" tabindex="-1" role="dialog"
     aria-labelledby="loyaltyConfirmTitle" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="loyaltyConfirmTitle">
                    <i class="fas fa-shield-alt"></i> {$confirmTitle}
                </h4>
            </div>
            <div class="modal-body">
                <p>{$confirmIntro}</p>
                <ul>
                    <li>{$confirmPointReview}</li>
                    <li>{$confirmPointIrrev}</li>
                </ul>
                <div id="loyaltyAutoCorrectionNotice"
                     style="display:none; background:#fff3cd; border:1px solid #ffc107;
                            border-radius:4px; padding:10px 14px; margin:12px 0 0;
                            font-size:0.9em; color:#856404;">
                    <strong>&#9888; Amount Auto-Corrected</strong><br>
                    <span id="loyaltyAutoCorrectionMsg"></span>
                </div>
                <p style="margin:14px 0 0;">
                    <strong>{$confirmAmountLabel}:</strong>
                    <span id="loyaltyConfirmAmount">—</span>
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default"
                        data-dismiss="modal" data-bs-dismiss="modal">
                    {$confirmCancel}
                </button>
                <button type="button" class="btn btn-primary"
                        id="loyaltyConfirmSubmit">
                    {$confirmButton}
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Phase 11.1 — Validation error modal. Same Bootstrap pattern;
     icon switched to fa-exclamation-triangle to signal "fix this". -->
<div class="modal fade" id="loyaltyInvalidModal" tabindex="-1" role="dialog"
     aria-labelledby="loyaltyInvalidTitle" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="loyaltyInvalidTitle">
                    <i class="fas fa-exclamation-triangle"></i> {$invalidTitle}
                </h4>
            </div>
            <div class="modal-body">
                <p id="loyaltyInvalidMessage">—</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default"
                        data-dismiss="modal" data-bs-dismiss="modal">
                    {$invalidClose}
                </button>
            </div>
        </div>
    </div>
</div>
HTML;
    }

    // ─── Already-applied notice (minimal, matching theme) ───────────────

    private function renderAppliedNotice($creditUsed, $currency, Lang $lang)
    {
        // Phase 10.8 — same UnitFormatter routing as renderApplyPanel().
        $usedFormatted = $this->h(UnitFormatter::format($creditUsed, $this->config));
        $title = $lang->e('wallet_applied_title');
        // Pre-escape the variable, then embed plain — the translation is text-only.
        $msg = $lang->trans('wallet_applied_msg', ['amount' => $usedFormatted]);
        $msg = $this->h($msg);

        return <<<HTML
<div id="loyaltyCreditPanel" class="panel panel-sidebar panel-add-funds panel-view-invoice" style="display:none;">
    <div class="panel-heading">
        <h3 class="panel-title">{$title}</h3>
    </div>
    <div class="panel-body">
        <p class="m-b-1x" style="margin:0;">
            <i class="fas fa-check-circle" style="color:#27ae60; margin:0 6px;"></i>
            {$msg}
        </p>
    </div>
</div>
HTML;
    }

    // ─── Flash ──────────────────────────────────────────────────────────

    private function renderFlash(Lang $lang)
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['loyalty_client_flash'])) {
            return '';
        }
        $flash = $_SESSION['loyalty_client_flash'];
        unset($_SESSION['loyalty_client_flash']);

        $type = isset($flash['type']) ? (string) $flash['type'] : 'info';
        $message = isset($flash['message']) ? (string) $flash['message'] : '';
        if ($message === '') {
            return '';
        }

        $alertType = in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info';
        $iconMap = [
            'success' => 'ls-check-circle',
            'danger' => 'ls-exclamation-circle',
            'warning' => 'ls-exclamation-circle',
            'info' => 'ls-info-circle',
        ];
        $icon = $iconMap[$alertType];
        $msgEsc = $this->h($message);

        return <<<HTML
<div id="loyaltyFlash" class="alert alert-lagom alert-{$alertType} alert-faded" style="display:none; max-width:350px; margin:5px; padding:0px 10px; font-size:13px; text-align:center; border-radius:8px;">
    <span class="alert-icon ls {$icon}" style="display:inline-block; margin-inline-end:6px; vertical-align:middle;"></span>
    <span class="alert-body" style="display:inline-block; vertical-align:middle;padding: 0;line-height: normal;">{$msgEsc}</span>
</div>
HTML;
    }

    private function renderInjectionScript()
    {
        return <<<'HTML'
<script>
(function () {
    function tryInject() {
        var panel = document.getElementById('loyaltyCreditPanel');
        if (panel && !panel.dataset.injected) {
            var anchors = [
                document.querySelector('.panel-add-funds:not(#loyaltyCreditPanel)'),
                document.querySelector('.panel-summary'),
                document.querySelector('.panel-sidebar')
            ];
            var insertAfter = null;
            for (var i = 0; i < anchors.length; i++) {
                if (anchors[i] && anchors[i] !== panel) { insertAfter = anchors[i]; break; }
            }
            if (insertAfter) {
                insertAfter.parentNode.insertBefore(panel, insertAfter.nextSibling);
                panel.style.display = '';
                panel.dataset.injected = '1';
            }
        }

        var flash = document.getElementById('loyaltyFlash');
        if (flash && !flash.dataset.injected) {
            var anchor =
                document.querySelector('.client-home-alerts') ||
                document.querySelector('.invoice-status') ||
                document.querySelector('.col-md-9') ||
                document.querySelector('main') ||
                document.body.firstElementChild;
            if (anchor) {
                anchor.parentNode.insertBefore(flash, anchor);
                flash.style.display = '';
                flash.dataset.injected = '1';
            }
        }

        wireModals();
    }

    // Phase 11.1 — Modal wiring.
    // The modal markup is now standard Bootstrap (.modal.fade), so we
    // open/close via the theme's bundled Bootstrap API instead of
    // managing display state ourselves. This guarantees the modals
    // pick up the EXACT same chrome (header/footer borders, fonts,
    // close-button placement, animation curve) as Lagom 2's native
    // modals — same look as the Keep-Your-Tier modal on the dashboard.
    //
    // Compatibility shim covers three runtimes:
    //   1. BS3 (Lagom 2 default) — `jQuery('#id').modal('show')`
    //   2. BS5 (Six, Twenty-One)  — `bootstrap.Modal.getOrCreateInstance(el).show()`
    //   3. No-JS fallback         — class-toggle + manual backdrop
    function wireModals() {
        var form = document.getElementById('loyaltyCreditForm');
        var panel = document.getElementById('loyaltyCreditPanel');
        var confirmModal = document.getElementById('loyaltyConfirmModal');
        var invalidModal = document.getElementById('loyaltyInvalidModal');
        if (!form || !panel || !confirmModal || !invalidModal) { return; }
        if (form.dataset.lsWired === '1') { return; }
        form.dataset.lsWired = '1';

        var amountInput = document.getElementById('loyaltyCreditAmount');
        var confirmAmount = document.getElementById('loyaltyConfirmAmount');
        var invalidMessage = document.getElementById('loyaltyInvalidMessage');
        var confirmSubmit = document.getElementById('loyaltyConfirmSubmit');

        var balance = parseFloat(panel.getAttribute('data-loyalty-balance') || '0');
        var invoiceBalance = parseFloat(panel.getAttribute('data-invoice-balance') || '0');
        var errNotNumeric  = panel.getAttribute('data-err-not-numeric')  || '';
        var errNotPositive = panel.getAttribute('data-err-not-positive') || '';
        var errOverBalance = panel.getAttribute('data-err-over-balance') || '';
        var errOverInvoice = panel.getAttribute('data-err-over-invoice') || '';
        // 0.5¢ tolerance, mirrors InvoiceApplicator::apply().
        var EPS = 0.005;

        function showModal(modalEl) {
            // BS3 (Lagom 2)
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery(modalEl).modal('show');
                return;
            }
            // BS5 (Six / Twenty-One)
            if (window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                return;
            }
            // Fallback — manual show, mirrors Bootstrap's class contract
            modalEl.classList.add('in', 'show');
            modalEl.style.display = 'block';
            modalEl.removeAttribute('aria-hidden');
            modalEl.setAttribute('aria-modal', 'true');
            document.body.classList.add('modal-open');
            ensureBackdrop(modalEl);
        }
        function closeModal(modalEl) {
            if (window.jQuery && window.jQuery.fn && window.jQuery.fn.modal) {
                window.jQuery(modalEl).modal('hide');
                return;
            }
            if (window.bootstrap && window.bootstrap.Modal) {
                var instance = window.bootstrap.Modal.getInstance(modalEl);
                if (instance) { instance.hide(); return; }
            }
            modalEl.classList.remove('in', 'show');
            modalEl.style.display = 'none';
            modalEl.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('modal-open');
            var bd = document.querySelector('.modal-backdrop.ls-fallback');
            if (bd) { bd.parentNode.removeChild(bd); }
        }
        function ensureBackdrop(modalEl) {
            if (document.querySelector('.modal-backdrop.ls-fallback')) { return; }
            var bd = document.createElement('div');
            bd.className = 'modal-backdrop fade in show ls-fallback';
            bd.addEventListener('click', function () { closeModal(modalEl); });
            document.body.appendChild(bd);
        }

        function readAmount() {
            // Accept "1,234.56" and "1234,56" — strip thousand separators
            // and normalise to ".".
            var raw = (amountInput.value || '').replace(/\s/g, '');
            // If both "," and "." appear, assume "," is thousands.
            if (raw.indexOf(',') !== -1 && raw.indexOf('.') !== -1) {
                raw = raw.replace(/,/g, '');
            } else if (raw.indexOf(',') !== -1) {
                // Only "," — treat as decimal mark.
                raw = raw.replace(/,/g, '.');
            }
            return raw;
        }

        function formatForDisplay(n) {
            // Use the browser locale for digit grouping. The Unit Name
            // suffix is part of the data-attr-derived strings already,
            // so we only need to format the value the user typed.
            try {
                return new Intl.NumberFormat(undefined, {
                    maximumFractionDigits: 2,
                    minimumFractionDigits: 0
                }).format(n);
            } catch (e) {
                return String(n);
            }
        }

        function validate() {
            var raw = readAmount();
            if (raw === '' || isNaN(Number(raw))) {
                return { ok: false, msg: errNotNumeric };
            }
            var v = Number(raw);
            if (v <= 0) { return { ok: false, msg: errNotPositive }; }
            if (v > balance + EPS) { return { ok: false, msg: errOverBalance }; }
            if (v > invoiceBalance + EPS) { return { ok: false, msg: errOverInvoice }; }

            // Phase 15: 10,000 Gateway threshold protection.
            // Boundary aligned EXACTLY with backend InvoiceApplicator:
            //   remaining > 0.005 && remaining < 9999.995
            // The user MUST either pay the full balance or leave >= 10,000.
            var remaining = invoiceBalance - v;
            var autoCorrect = null;
            if (remaining > EPS && remaining < 10000 - EPS) {
                var originalV = v;
                if (balance >= invoiceBalance - EPS) {
                    // Client has enough to cover the full balance — snap to full.
                    v = invoiceBalance;
                    autoCorrect = 'Your amount left a balance under 10,000. '
                        + 'It has been adjusted to the full invoice balance: '
                        + formatForDisplay(v) + '.';
                } else {
                    // Client cannot fully cover — leave exactly 10,000.
                    v = invoiceBalance - 10000;
                    if (v <= EPS) {
                        var errMin = panel.getAttribute('data-err-gateway-min') || 'Gateway minimum error';
                        return { ok: false, msg: errMin };
                    }
                    autoCorrect = 'Your amount left a balance under 10,000. '
                        + 'It has been adjusted to leave exactly 10,000: '
                        + formatForDisplay(v) + '.';
                }
            }

            return { ok: true, value: Math.round(v * 100) / 100, autoCorrect: autoCorrect };
        }

        form.addEventListener('submit', function (ev) {
            // Intercept on first submit; confirmSubmit sets a sentinel
            // so the second (programmatic) submit goes through native.
            if (form.dataset.lsBypass === '1') { return; }
            ev.preventDefault();

            var result = validate();
            if (!result.ok) {
                invalidMessage.textContent = result.msg;
                showModal(invalidModal);
                return;
            }
            // Show auto-correction notice if the amount was adjusted.
            var noticeEl = document.getElementById('loyaltyAutoCorrectionNotice');
            var noticeMsg = document.getElementById('loyaltyAutoCorrectionMsg');
            if (result.autoCorrect && noticeEl && noticeMsg) {
                noticeMsg.textContent = result.autoCorrect;
                noticeEl.style.display = '';
            } else if (noticeEl) {
                noticeEl.style.display = 'none';
            }
            confirmAmount.textContent = formatForDisplay(result.value);
            // Normalise the input back to a canonical numeric string so
            // server-side parsing is unambiguous.
            amountInput.value = String(result.value);
            showModal(confirmModal);
        });

        confirmSubmit.addEventListener('click', function () {
            // Final guard — never submit if some race left the input
            // in an invalid state between the modal opening and the
            // user clicking confirm.
            var result = validate();
            if (!result.ok) {
                closeModal(confirmModal);
                invalidMessage.textContent = result.msg;
                showModal(invalidModal);
                return;
            }
            amountInput.value = String(result.value);
            form.dataset.lsBypass = '1';
            closeModal(confirmModal);
            // Use requestSubmit when available so any other validators
            // attached upstream still fire; fallback to submit() for
            // older browsers.
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', tryInject);
    } else {
        tryInject();
    }
})();
</script>
HTML;
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    private function csrfInput()
    {
        if (function_exists('generate_token')) {
            $value = generate_token('plain');
            if (is_string($value) && $value !== '') {
                return '<input type="hidden" name="token" value="' . htmlspecialchars($value, ENT_QUOTES) . '">';
            }
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['loyalty_csrf'])) {
            $_SESSION['loyalty_csrf'] = bin2hex(random_bytes(16));
        }
        return '<input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['loyalty_csrf'], ENT_QUOTES) . '">';
    }

    private function h($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
