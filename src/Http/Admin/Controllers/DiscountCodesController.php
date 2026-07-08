<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Services\DiscountCodeIssuer;

class DiscountCodesController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::MANAGE_DISCOUNT_CODES;

    const PER_PAGE = 30;

    /** @var DiscountCodeRepository */
    private $codes;
    /** @var DiscountCodeIssuer */
    private $issuer;
    /** @var InvoiceRepository */
    private $invoices;

    public function __construct(
        ConfigRepository $config,
        DiscountCodeRepository $codes,
        DiscountCodeIssuer $issuer,
        InvoiceRepository $invoices
    ) {
        parent::__construct($config);
        $this->codes = $codes;
        $this->issuer = $issuer;
        $this->invoices = $invoices;
    }

    public function index()
    {
        $status = trim((string) $this->input('status', ''));
        $search = trim((string) $this->input('q', ''));
        $page = max(1, (int) $this->input('page', 1));
        $offset = ($page - 1) * self::PER_PAGE;

        $allowedStatuses = [
            DiscountCodeRepository::STATUS_ACTIVE,
            DiscountCodeRepository::STATUS_USED,
            DiscountCodeRepository::STATUS_EXPIRED,
            DiscountCodeRepository::STATUS_REVOKED,
        ];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = '';
        }

        $filters = [];
        if ($status !== '') {
            $filters['status'] = $status;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $result = $this->codes->search($filters, self::PER_PAGE, $offset);
        $counts = $this->codes->counts();

        $rows = [];
        foreach ($result['rows'] as $r) {
            $rows[] = (object) [
                'id'                 => (int) $r->id,
                'code'               => $r->code,
                'client_id'          => (int) $r->client_id,
                'client_label'       => $this->clientLabel($r),
                'amount_formatted'   => number_format((float) $r->amount, 2),
                'status'             => $r->status,
                'status_label'       => $this->t('builder_status_' . $r->status),
                'status_class'       => $this->statusClass($r->status),
                'created_at'         => $r->created_at,
                'valid_until'        => $r->valid_until,
                'used_at'            => $r->used_at,
                'promotion_id'       => (int) $r->promotion_id,
                'can_revoke'         => $r->status === DiscountCodeRepository::STATUS_ACTIVE,
            ];
        }

        $this->render('discount-codes/index', [
            'rows'         => $rows,
            'total'        => $result['total'],
            'counts'       => $counts,
            'page'         => $page,
            'perPage'      => self::PER_PAGE,
            'pageCount'    => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'status'       => $status,
            'search'       => $search,
            'statusOptions' => [
                DiscountCodeRepository::STATUS_ACTIVE   => $this->t('builder_status_active'),
                DiscountCodeRepository::STATUS_USED     => $this->t('builder_status_used'),
                DiscountCodeRepository::STATUS_EXPIRED  => $this->t('builder_status_expired'),
                DiscountCodeRepository::STATUS_REVOKED  => $this->t('builder_status_revoked'),
            ],
        ]);
    }

    public function doRevoke()
    {
        $this->verifyCsrf();
        $id = (int) $this->input('id');
        $row = $this->codes->find($id);
        if (!$row) {
            $this->setFlash('error', $this->t('admin_codes_not_found'));
            $this->redirect('discount-codes');
        }

        try {
            $this->issuer->revoke($id, 'Admin revoke');
            $this->setFlash('success', $this->t('admin_codes_revoked', ['code' => $row->code]));
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('admin_codes_revoke_failed', ['error' => $e->getMessage()]));
        }
        $this->redirect('discount-codes');
    }

    // ────────────────────────────────────────────────────────────────────

    private function clientLabel($row)
    {
        $name = trim((string) ($row->client_firstname ?? '') . ' ' . (string) ($row->client_lastname ?? ''));
        if ($name === '') {
            $name = $row->client_email ?: ('#' . (int) $row->client_id);
        }
        return $name;
    }

    private function statusClass($status)
    {
        switch ($status) {
            case DiscountCodeRepository::STATUS_ACTIVE:   return 'green';
            case DiscountCodeRepository::STATUS_USED:     return 'amber';
            case DiscountCodeRepository::STATUS_EXPIRED:  return 'amber';
            case DiscountCodeRepository::STATUS_REVOKED:  return 'red';
            default: return 'amber';
        }
    }
}
