<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\ClientLookupService;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Support\Validator;
use WHMCS\Database\Capsule;

class ManageCreditController extends BaseController
{
    use RequiresPermission;

    /**
     * Phase 13 — Default scope is VIEW_CREDIT (read-only paths).
     * Write paths (grant, debit, refund, expire) require the higher
     * MANAGE_CREDIT scope. See methodScope() below.
     */
    protected $requiredScope = Scopes::VIEW_CREDIT;

    /**
     * Phase 13 — Per-method scope override. Write operations require
     * MANAGE_CREDIT; everything else inherits VIEW_CREDIT.
     */
    protected function methodScope($method)
    {
        $writeMethods = ['doGrant', 'doDebit', 'doExpireBucket', 'doConvertNativeCredit'];
        if (in_array($method, $writeMethods, true)) {
            return Scopes::MANAGE_CREDIT;
        }
        return null;
    }

    const PER_PAGE = 25;

    /** @var CreditEngine */
    private $engine;
    /** @var ClientLookupService */
    private $clients;
    /** @var CurrencyService */
    private $currency;
    /** @var TierRepository|null Phase 9.6 — optional; nullable for back-compat */
    private $tiers;

    public function __construct(
        ConfigRepository $config,
        CreditEngine $engine,
        ClientLookupService $clients,
        CurrencyService $currency,
        TierRepository $tiers = null
    ) {
        parent::__construct($config);
        $this->engine = $engine;
        $this->clients = $clients;
        $this->currency = $currency;
        $this->tiers = $tiers;
    }

    public function index()
    {
        $query = trim((string) $this->input('q', ''));
        $page = max(1, (int) $this->input('page', 1));
        $offset = ($page - 1) * self::PER_PAGE;

        // Phase 9.6: filter inputs. All are optional; empty = no filter.
        // Defaults to status=Active so the list reflects only real members
        // (matching the Tier Distribution report's strict-Active rule).
        $filters = [];
        $tierFilter   = (int) $this->input('tier_id', 0);
        $statusFilter = (string) $this->input('status', 'Active');
        $balanceMin   = $this->input('balance_min', '');
        $balanceMax   = $this->input('balance_max', '');
        $sort         = (string) $this->input('sort', '');

        if ($tierFilter > 0)                            $filters['tier_id'] = $tierFilter;
        if ($statusFilter !== '')                       $filters['status'] = $statusFilter;
        if ($balanceMin !== '' && is_numeric($balanceMin)) $filters['balance_min'] = (float) $balanceMin;
        if ($balanceMax !== '' && is_numeric($balanceMax)) $filters['balance_max'] = (float) $balanceMax;
        if ($sort !== '')                               $filters['sort'] = $sort;

        $result = $this->clients->search($query, self::PER_PAGE, $offset, $filters);

        // Active tier list for the filter dropdown — guard against the
        // null repo (constructor back-compat).
        $tiersForFilter = $this->tiers ? $this->tiers->activeOrdered() : [];

        $this->render('manage-credit/index', [
            'query'         => $query,
            'rows'          => $result['rows'],
            'total'         => $result['total'],
            'page'          => $page,
            'perPage'       => self::PER_PAGE,
            'pageCount'     => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'baseSymbol'    => \LoyaltySystem\Support\UnitFormatter::unit($this->config), // Phase 9.11
            'tiers'         => $tiersForFilter,
            'tierFilter'    => $tierFilter,
            'statusFilter'  => $statusFilter,
            'balanceMin'    => $balanceMin,
            'balanceMax'    => $balanceMax,
            'sort'          => $sort,
        ]);
    }

    // ─── Per-client ledger ──────────────────────────────────────────────

    public function doView()
    {
        $clientId = (int) $this->input('id');
        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->setFlash('error', $this->t('credit_client_not_found'));
            $this->redirect('manage-credit');
        }

        $tab = $this->input('tab', 'buckets');
        if (!in_array($tab, ['buckets', 'transactions'], true)) {
            $tab = 'buckets';
        }

        $page = max(1, (int) $this->input('page', 1));
        $offset = ($page - 1) * self::PER_PAGE;
        $typeFilter = $this->input('type_filter', '');

        $filters = [];
        if ($typeFilter !== '' && $typeFilter !== null) {
            $filters['type'] = $typeFilter;
        }

        $buckets = $this->engine->listActiveBuckets($clientId);
        $transactions = $this->engine->listTransactions($clientId, $filters, self::PER_PAGE, $offset);
        $totalTransactions = $this->engine->countTransactions($clientId, $filters);

        $defaultLifetimeDays = $this->config->getFloat(ConfigKeys::POINTS_LIFETIME_DAYS, 365);

        $this->render('manage-credit/view', [
            'client'             => $client,
            'balance'            => $this->engine->availableBalance($clientId),
            'buckets'            => $buckets,
            'transactions'       => $transactions,
            'totalTransactions'  => $totalTransactions,
            'page'               => $page,
            'perPage'            => self::PER_PAGE,
            'pageCount'          => max(1, (int) ceil($totalTransactions / self::PER_PAGE)),
            'tab'                => $tab,
            'typeFilter'         => $typeFilter,
            'baseSymbol'         => \LoyaltySystem\Support\UnitFormatter::unit($this->config), // Phase 9.11
            'defaultLifetimeDays'=> $defaultLifetimeDays,
        ]);
    }

    // ─── Grant credit ───────────────────────────────────────────────────

    public function doGrant()
    {
        $this->verifyCsrf();
        $clientId = (int) $this->input('id');
        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->setFlash('error', $this->t('credit_client_not_found'));
            $this->redirect('manage-credit');
        }

        $amount = (float) $this->input('amount', 0);
        $expiryPolicy = $this->input('expiry_policy', 'default');
        $expiryDate = $this->input('expiry_date', '');
        $description = trim((string) $this->input('description', ''));

        $v = new Validator(['amount' => $amount, 'description' => $description]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
        }

        $expiresAt = $this->resolveExpiry($expiryPolicy, $expiryDate);

        try {
            $adminId = $this->currentAdminId();
            $this->engine->manualCredit($clientId, $amount, $adminId, $expiresAt, $description);
            $this->setFlash('success', $this->t('credit_grant_success', ['amount' => number_format($amount, 2)]));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('credit_grant_failed', ['error' => $e->getMessage()]));
        }
        $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
    }

    // ─── Convert native credit ──────────────────────────────────────────

    public function doConvertNativeCredit()
    {
        $this->verifyCsrf();
        $clientId = (int) $this->input('id');
        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->setFlash('error', $this->t('credit_client_not_found'));
            $this->redirect('manage-credit');
        }

        $amount = (float) $this->input('amount', 0);

        $v = new Validator(['amount' => $amount]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
        }

        try {
            $adminId = $this->currentAdminId();
            
            Capsule::transaction(function () use ($clientId, $amount, $adminId) {
                // 1. Pessimistic lock on tblclients
                $row = Capsule::table('tblclients')->where('id', $clientId)->lockForUpdate()->first(['credit']);
                if (!$row || (float) $row->credit < $amount) {
                    throw new \Exception("Insufficient WHMCS wallet balance.");
                }

                // 2. Safely deduct native WHMCS credit
                Capsule::table('tblclients')->where('id', $clientId)->decrement('credit', $amount);

                // 3. Log deduction natively in WHMCS
                Capsule::table('tblcredit')->insert([
                    'clientid' => $clientId,
                    'date' => date('Y-m-d'),
                    'description' => 'Converted to Loyalty Credit',
                    'amount' => -$amount,
                    'relid' => 0,
                ]);

                // 4. Issue Loyalty Credit
                $this->engine->manualCredit($clientId, $amount, $adminId, null, 'Converted from WHMCS Wallet');

                // 5. Audit Log (Phase 18.5)
                $audit = new \LoyaltySystem\Services\AuditLogger($this->config);
                $audit->record(\LoyaltySystem\Config\AuditEvents::CREDIT_CONVERTED_FROM_WALLET, [
                    'admin_id' => $adminId,
                    'client_id' => $clientId,
                    'amount' => $amount,
                    'message' => 'Converted from WHMCS native wallet to Loyalty Credit',
                ]);
            });

            $this->setFlash('success', 'Successfully converted ' . number_format($amount, 2) . ' from WHMCS wallet to Loyalty Credit.');
        } catch (\Throwable $e) {
            $this->setFlash('error', 'Conversion failed: ' . $e->getMessage());
        }
        
        $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
    }

    // ─── Manual debit ───────────────────────────────────────────────────

    public function doDebit()
    {
        $this->verifyCsrf();
        $clientId = (int) $this->input('id');
        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->setFlash('error', $this->t('credit_client_not_found'));
            $this->redirect('manage-credit');
        }

        $amount = (float) $this->input('amount', 0);
        $description = trim((string) $this->input('description', ''));

        $v = new Validator(['amount' => $amount, 'description' => $description]);
        $v->numeric('amount', $this->t('common_amount'))->min('amount', 0.01, $this->t('common_amount'))
          ->required('description', $this->t('common_description'));

        if ($v->fails()) {
            $this->setFlash('error', $v->firstError());
            $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
        }

        try {
            $adminId = $this->currentAdminId();
            $this->engine->manualDebit($clientId, $amount, $adminId, $description);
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
        $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
    }

    // ─── Refund a spend — REMOVED (Phase 15) ────────────────────────────
    // Spent loyalty credit is permanently consumed; there is no manual
    // refund path. The CreditEngine::refund() method and the transaction
    // page's "Process Refund" form were removed alongside this handler.

    // ─── Force-expire a bucket ──────────────────────────────────────────

    public function doExpireBucket()
    {
        $this->verifyCsrf();
        $clientId = (int) $this->input('id');
        $txId = (int) $this->input('tx');

        try {
            $expireId = $this->engine->expireBucket($txId, 'Force-expired by admin');
            if ($expireId === 0) {
                $this->setFlash('warning', $this->t('credit_expire_empty', ['id' => $txId]));
            } else {
                $this->setFlash('success', $this->t('credit_expire_success', ['id' => $txId]));
            }
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('credit_expire_failed', ['error' => $e->getMessage()]));
        }
        $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
    }

    // ─── Transaction detail ─────────────────────────────────────────────

    public function doTx()
    {
        $clientId = (int) $this->input('id');
        $txId = (int) $this->input('tx');

        $client = $this->clients->find($clientId);
        if (!$client) {
            $this->setFlash('error', $this->t('credit_client_not_found'));
            $this->redirect('manage-credit');
        }

        $bundle = $this->engine->transactionWithLinks($txId);
        if (!$bundle || (int) $bundle->transaction->client_id !== $clientId) {
            $this->setFlash('error', $this->t('credit_tx_not_found'));
            $this->redirect('manage-credit', ['do' => 'view', 'id' => $clientId]);
        }

        $this->render('manage-credit/transaction', [
            'client'     => $client,
            'bundle'     => $bundle,
            'baseSymbol' => \LoyaltySystem\Support\UnitFormatter::unit($this->config), // Phase 9.11
        ]);
    }

    // ────────────────────────────────────────────────────────────────────

    private function resolveExpiry($policy, $customDate)
    {
        if ($policy === 'never') {
            return null;
        }
        if ($policy === 'custom') {
            $customDate = trim((string) $customDate);
            if ($customDate === '') {
                return $this->defaultExpiry();
            }
            $ts = strtotime($customDate);
            if ($ts === false || $ts <= time()) {
                return $this->defaultExpiry();
            }
            return date('Y-m-d H:i:s', $ts);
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
        // WHMCS exposes the current admin id via this global.
        if (isset($GLOBALS['_ADMIN']['id'])) {
            return (int) $GLOBALS['_ADMIN']['id'];
        }
        if (isset($GLOBALS['CURRENT_ADMIN_ID'])) {
            return (int) $GLOBALS['CURRENT_ADMIN_ID'];
        }
        return null;
    }
}
