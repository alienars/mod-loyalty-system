<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Services\ClientLookupService;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Support\UnitFormatter;
use LoyaltySystem\Support\Validator;
use WHMCS\Database\Capsule;

/**
 * Handles the "Manage Loyalty Credit" popup opened from the admin
 * client-summary sidebar. All methods require the
 * MANAGE_CLIENT_LOYALTY_POPUP scope; the router enforces this
 * before dispatch.
 *
 * Render path: renderPopup() bypasses BaseController::render() so
 * the popup uses layouts/popup.phtml (no module sidebar nav) instead
 * of the full layouts/main.phtml chrome.
 */
class ClientCreditPopupController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::MANAGE_CLIENT_LOYALTY_POPUP;

    const PER_PAGE = 20;

    /** @var CreditEngine */
    private $engine;
    /** @var ClientLookupService */
    private $clients;

    public function __construct(
        ConfigRepository $config,
        CreditEngine $engine,
        ClientLookupService $clients
    ) {
        parent::__construct($config);
        $this->engine  = $engine;
        $this->clients = $clients;
    }

    // ─── History index ───────────────────────────────────────────────────

    public function index()
    {
        $clientId = (int) $this->input('id');
        $client   = $this->requireClient($clientId);

        $page   = max(1, (int) $this->input('page', 1));
        $offset = ($page - 1) * self::PER_PAGE;

        $adminTypes   = ['manual_credit', 'manual_debit'];
        $txFilters    = ['type' => $adminTypes];
        $transactions = $this->engine->listTransactions($clientId, $txFilters, self::PER_PAGE, $offset);
        $total        = $this->engine->countTransactions($clientId, $txFilters);

        $this->renderPopup('client-credit-popup/index', [
            'client'       => $client,
            'clientId'     => $clientId,
            'balance'      => $this->engine->availableBalance($clientId),
            'transactions' => $transactions,
            'total'        => $total,
            'page'         => $page,
            'perPage'      => self::PER_PAGE,
            'pageCount'    => max(1, (int) ceil($total / self::PER_PAGE)),
            'baseSymbol'   => UnitFormatter::unit($this->config),
            'popupBase'    => $this->popupUrl($clientId),
        ]);
    }

    // ─── Sub-view form pages (GET) ───────────────────────────────────────

    public function doAdd()
    {
        $clientId = (int) $this->input('id');
        $client   = $this->requireClient($clientId);

        $this->renderPopup('client-credit-popup/add', [
            'client'     => $client,
            'clientId'   => $clientId,
            'baseSymbol' => UnitFormatter::unit($this->config),
            'popupBase'  => $this->popupUrl($clientId),
        ]);
    }

    public function doRemove()
    {
        $clientId = (int) $this->input('id');
        $client   = $this->requireClient($clientId);
        $balance  = $this->engine->availableBalance($clientId);

        $this->renderPopup('client-credit-popup/remove', [
            'client'     => $client,
            'clientId'   => $clientId,
            'balance'    => $balance,
            'baseSymbol' => UnitFormatter::unit($this->config),
            'popupBase'  => $this->popupUrl($clientId),
        ]);
    }

    public function doConvert()
    {
        $clientId      = (int) $this->input('id');
        $client        = $this->requireClient($clientId);
        $nativeBalance = 0.0;

        try {
            $row = Capsule::table('tblclients')->where('id', $clientId)->first(['credit']);
            if ($row) { $nativeBalance = (float) $row->credit; }
        } catch (\Throwable $_e) { }

        $this->renderPopup('client-credit-popup/convert', [
            'client'        => $client,
            'clientId'      => $clientId,
            'nativeBalance' => $nativeBalance,
            'baseSymbol'    => UnitFormatter::unit($this->config),
            'popupBase'     => $this->popupUrl($clientId),
        ]);
    }

    // ─── POST handlers ───────────────────────────────────────────────────

    public function doGrant()
    {
        $this->verifyCsrf();
        $clientId    = (int) $this->input('id');
        $this->requireClient($clientId);

        $amount      = (float) $this->input('amount', 0);
        $description = trim((string) $this->input('description', ''));
        $expiryPolicy = $this->input('expiry_policy', 'default');
        $expiryDate   = $this->input('expiry_date', '');

        $v = new Validator(['amount' => $amount]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->popupRedirect($clientId, ['do' => 'add']);
        }

        $expiresAt = $this->resolveExpiry($expiryPolicy, $expiryDate);

        try {
            $this->engine->manualCredit(
                $clientId,
                $amount,
                $this->currentAdminId(),
                $expiresAt,
                $description ?: 'Admin manual credit'
            );
            $this->setFlash('success', $this->t('credit_grant_success', ['amount' => number_format($amount, 2)]));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('credit_grant_failed', ['error' => $e->getMessage()]));
        }

        $this->popupRedirect($clientId);
    }

    public function doDebit()
    {
        $this->verifyCsrf();
        $clientId    = (int) $this->input('id');
        $this->requireClient($clientId);

        $amount      = (float) $this->input('amount', 0);
        $description = trim((string) $this->input('description', ''));

        $v = new Validator(['amount' => $amount, 'description' => $description]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'))
          ->required('description', $this->t('common_description'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->popupRedirect($clientId, ['do' => 'remove']);
        }

        try {
            $this->engine->manualDebit($clientId, $amount, $this->currentAdminId(), $description);
            $this->setFlash('success', $this->t('credit_debit_success', ['amount' => number_format($amount, 2)]));
        } catch (InsufficientCreditException $e) {
            $this->setFlash('error', $this->t('credit_debit_insufficient', [
                'available' => number_format($e->available(), 2),
                'requested' => number_format($e->requested(), 2),
                'shortfall' => number_format($e->shortfall(), 2),
            ]));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('credit_debit_failed', ['error' => $e->getMessage()]));
        }

        $this->popupRedirect($clientId);
    }

    public function doConvertNative()
    {
        $this->verifyCsrf();
        $clientId = (int) $this->input('id');
        $this->requireClient($clientId);

        $amount = (float) $this->input('amount', 0);

        $v = new Validator(['amount' => $amount]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->popupRedirect($clientId, ['do' => 'convert']);
        }

        try {
            $adminId = $this->currentAdminId();

            Capsule::transaction(function () use ($clientId, $amount, $adminId) {
                $row = Capsule::table('tblclients')->where('id', $clientId)->lockForUpdate()->first(['credit']);
                if (!$row || (float) $row->credit < $amount) {
                    throw new \RuntimeException('Insufficient WHMCS wallet balance.');
                }

                Capsule::table('tblclients')->where('id', $clientId)->decrement('credit', $amount);

                Capsule::table('tblcredit')->insert([
                    'clientid'    => $clientId,
                    'date'        => date('Y-m-d'),
                    'description' => 'Converted to Loyalty Credit',
                    'amount'      => -$amount,
                    'relid'       => 0,
                ]);

                $this->engine->manualCredit($clientId, $amount, $adminId, null, 'Converted from WHMCS Wallet');

                $audit = new AuditLogger($this->config);
                $audit->record(AuditEvents::CREDIT_CONVERTED_FROM_WALLET, [
                    'admin_id'  => $adminId,
                    'client_id' => $clientId,
                    'amount'    => $amount,
                    'message'   => 'Converted from WHMCS native wallet to Loyalty Credit (via client popup)',
                ]);
            });

            $this->setFlash('success', 'Successfully converted ' . number_format($amount, 2) . ' from WHMCS wallet to Loyalty Credit.');
        } catch (\Throwable $e) {
            $this->setFlash('error', 'Conversion failed: ' . $e->getMessage());
        }

        $this->popupRedirect($clientId);
    }

    // ─── Popup rendering ─────────────────────────────────────────────────

    /**
     * Renders using layouts/popup.phtml as a complete, standalone HTML
     * document. Drains all WHMCS output buffers first so the browser
     * receives only this page (not a WHMCS-template-wrapped fragment),
     * then exits. This is the only reliable way to bypass addonmodules.php
     * template wrapping in WHMCS.
     */
    protected function renderPopup($view, array $data = [])
    {
        $root = realpath(__DIR__ . '/../../../../');
        $sep  = DIRECTORY_SEPARATOR;

        $viewFile   = $root . $sep . 'resources' . $sep . 'views' . $sep . 'admin' . $sep
                    . str_replace('/', $sep, $view) . '.phtml';
        $layoutFile = $root . $sep . 'resources' . $sep . 'views' . $sep . 'admin' . $sep
                    . 'layouts' . $sep . 'popup.phtml';

        if (!is_file($viewFile)) {
            throw new \RuntimeException("Popup view not found: {$view}");
        }
        if (!is_file($layoutFile)) {
            throw new \RuntimeException('Popup layout not found: layouts/popup');
        }

        $lang = $this->lang;
        $t    = function ($key, array $rep = []) use ($lang) { return $lang->trans($key, $rep); };

        $payload = array_merge([
            'flash'     => $this->pullFlash(),
            'csrfToken' => $this->csrfToken(),
            'baseUrl'   => $this->moduleUrl(),
            'lang'      => $lang,
            't'         => $t,
            'isRtl'     => $lang->isRtl(),
        ], $data);

        $content = $this->renderPopupPartial($viewFile, $payload);
        $payload['content'] = $content;

        $html = $this->renderPopupPartial($layoutFile, $payload);

        // Discard every open output buffer (WHMCS ob_start() layers) so
        // only our HTML reaches the browser — not WHMCS's partial page.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $html;
        exit;
    }

    private function renderPopupPartial($file, array $payload)
    {
        extract($payload, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return ob_get_clean();
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function popupUrl($clientId, array $extra = [])
    {
        return 'addonmodules.php?' . http_build_query(array_merge([
            'module' => 'loyaltySystem',
            'action' => 'client-credit-popup',
            'id'     => (int) $clientId,
        ], $extra));
    }

    private function popupRedirect($clientId, array $extra = [])
    {
        header('Location: ' . $this->popupUrl($clientId, $extra));
        exit;
    }

    private function requireClient($clientId)
    {
        if ($clientId <= 0) {
            $this->popupError('Invalid client ID.');
        }
        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->popupError('Client not found.');
        }
        return $client;
    }

    private function popupError($message)
    {
        echo '<div style="padding:24px;font-family:sans-serif;color:#991b1b;background:#fef2f2;'
           . 'border:1px solid #fca5a5;border-radius:6px;margin:16px;">'
           . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div>';
        exit;
    }

    private function resolveExpiry($policy, $customDate)
    {
        if ($policy === 'never') {
            return null;
        }
        if ($policy === 'custom') {
            $customDate = trim((string) $customDate);
            if ($customDate !== '') {
                $ts = strtotime($customDate);
                if ($ts !== false && $ts > time()) {
                    return date('Y-m-d H:i:s', $ts);
                }
            }
        }
        return $this->defaultExpiry();
    }

    private function defaultExpiry()
    {
        if ($this->config->getBool(ConfigKeys::POINTS_NEVER_EXPIRE, false)) {
            return null;
        }
        // Phase 15 — fractional days supported (e.g. 0.005 ≈ 7 min) for QA.
        $days = (float) $this->config->getFloat(ConfigKeys::POINTS_LIFETIME_DAYS, 365);
        $seconds = (int) round($days * 86400);
        if ($seconds < 1) { $seconds = 1; }
        return date('Y-m-d H:i:s', time() + $seconds);
    }

    private function currentAdminId()
    {
        if (isset($GLOBALS['_ADMIN']['id'])) {
            return (int) $GLOBALS['_ADMIN']['id'];
        }
        if (isset($GLOBALS['CURRENT_ADMIN_ID'])) {
            return (int) $GLOBALS['CURRENT_ADMIN_ID'];
        }
        if (isset($_SESSION['adminid'])) {
            return (int) $_SESSION['adminid'];
        }
        return 0;
    }
}
