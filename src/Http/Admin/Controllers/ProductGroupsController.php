<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\EarnRateMatrixRepository;
use LoyaltySystem\Repositories\ProductGroupItemRepository;
use LoyaltySystem\Repositories\ProductGroupRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\ProductGroupService;
use LoyaltySystem\Support\Validator;

class ProductGroupsController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::MANAGE_PRODUCT_GROUPS;

    /** @var ProductGroupService */
    private $groups;
    /** @var ProductGroupRepository */
    private $groupRepo;
    /** @var ProductGroupItemRepository */
    private $itemRepo;
    /** @var EarnRateMatrixRepository */
    private $matrixRepo;
    /** @var TierRepository */
    private $tierRepo;

    public function __construct(
        ConfigRepository $config,
        ProductGroupService $groups,
        ProductGroupRepository $groupRepo,
        ProductGroupItemRepository $itemRepo,
        EarnRateMatrixRepository $matrixRepo,
        TierRepository $tierRepo
    ) {
        parent::__construct($config);
        $this->groups = $groups;
        $this->groupRepo = $groupRepo;
        $this->itemRepo = $itemRepo;
        $this->matrixRepo = $matrixRepo;
        $this->tierRepo = $tierRepo;
    }

    public function index()
    {
        $rows = $this->groupRepo->all();
        $itemCounts = $this->groupRepo->itemCountsByGroup();

        $decorated = [];
        foreach ($rows as $g) {
            $decorated[] = (object) [
                'row' => $g,
                'item_count' => $itemCounts[(int) $g->id] ?? 0,
            ];
        }

        // Phase 10.4 — Consolidated matrix overview. The reference image
        // in the brief showed rows = product groups, columns = tiers ×
        // (purchase % / renewal %). We build that exact pivot here so
        // admins can compare every tier × group combination at a glance
        // without clicking through to the per-group editor.
        $tiers = $this->tierRepo->activeOrdered();
        $overview = $this->buildOverviewMatrix($rows, $tiers);

        $this->render('product-groups/index', [
            'groups'        => $decorated,
            'overviewTiers' => $tiers,
            'overviewGroups'=> $overview,
        ]);
    }

    /**
     * Phase 10.4 — pivot the per-group rows in
     * mod_loyalty_product_group_earn_rates into a single 2D grid:
     *
     *   overviewGroups[i] = {
     *     row: stdClass (the group),
     *     cells: [
     *       tier_id => { new_pct, renewal_pct, has_row },
     *       ...
     *     ]
     *   }
     */
    private function buildOverviewMatrix(array $groups, array $tiers)
    {
        $out = [];
        foreach ($groups as $g) {
            // Repo returns an array already keyed by tier_id.
            $byTier = $this->matrixRepo->matrixForGroup((int) $g->id);
            $cells = [];
            foreach ($tiers as $t) {
                $r = $byTier[(int) $t->id] ?? null;
                $cells[(int) $t->id] = (object) [
                    'new_pct'     => $r ? (float) $r->buy_earn_rate : 0.0,
                    'renewal_pct' => $r ? (float) $r->renew_earn_rate : 0.0,
                    'has_row'     => $r !== null,
                ];
            }
            $out[] = (object) [
                'row'   => $g,
                'cells' => $cells,
            ];
        }
        return $out;
    }

    public function doCreate()
    {
        $this->renderForm(null);
    }

    public function doEdit()
    {
        $group = $this->groupRepo->find($this->input('id'));
        if (!$group) {
            $this->setFlash('error', $this->t('groups_not_found'));
            $this->redirect('product-groups');
        }
        $this->renderForm($group);
    }

    public function doStore()
    {
        $this->verifyCsrf();
        $payload = $this->collectFormData();
        $errors = $this->validatePayload($payload);

        if (!empty($errors)) {
            $this->setFlash('error', reset($errors));
            $this->renderForm(null, $payload, $errors);
            return;
        }

        try {
            $id = $this->groups->create($payload);
            $this->setFlash('success', $this->t('groups_created', ['name' => $payload['name']]));
            $this->redirect('product-groups', ['do' => 'items', 'id' => $id]);
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('flash_save_failed', ['error' => $e->getMessage()]));
            $this->renderForm(null, $payload);
        }
    }

    public function doUpdate()
    {
        $this->verifyCsrf();
        $id = (int) $this->input('id');
        $group = $this->groupRepo->find($id);
        if (!$group) {
            $this->setFlash('error', $this->t('groups_not_found'));
            $this->redirect('product-groups');
        }

        $payload = $this->collectFormData();
        $errors = $this->validatePayload($payload);

        if (!empty($errors)) {
            $this->setFlash('error', reset($errors));
            $this->renderForm($group, $payload, $errors);
            return;
        }

        try {
            $this->groups->update($id, $payload);
            $this->setFlash('success', $this->t('groups_updated'));
            $this->redirect('product-groups');
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('flash_save_failed', ['error' => $e->getMessage()]));
            $this->renderForm($group, $payload);
        }
    }

    public function doDelete()
    {
        $this->verifyCsrf();
        try {
            $this->groups->delete($this->input('id'));
            $this->setFlash('success', $this->t('groups_deleted'));
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('product-groups');
    }

    public function doToggle()
    {
        $this->verifyCsrf();
        try {
            $this->groups->toggleActive($this->input('id'));
            $this->setFlash('success', $this->t('flash_status_changed'));
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('product-groups');
    }

    // ─── Items ──────────────────────────────────────────────────────────

    public function doItems()
    {
        $id = (int) $this->input('id');
        $group = $this->groupRepo->find($id);
        if (!$group) {
            $this->setFlash('error', $this->t('groups_not_found'));
            $this->redirect('product-groups');
        }

        if ($this->isPost()) {
            $this->verifyCsrf();
            $rawProducts = array_map('intval', (array) $this->input('item_product', []));
            // Strip hidden products and products belonging to hidden groups (defence in depth).
            if (!empty($rawProducts)) {
                $visibleIds = \Illuminate\Database\Capsule\Manager::table('tblproducts AS p')
                    ->leftJoin('tblproductgroups AS g', 'g.id', '=', 'p.gid')
                    ->whereIn('p.id', $rawProducts)
                    ->where('p.hidden', 0)
                    ->where(function ($q) {
                        $q->whereNull('g.hidden')->orWhere('g.hidden', 0);
                    })
                    ->pluck('p.id')
                    ->all();
                $rawProducts = array_values(array_map('intval', $visibleIds));
            }
            $selection = [
                'product'    => $rawProducts,
                'addon'      => (array) $this->input('item_addon', []),
                'domain_tld' => (array) $this->input('item_domain_tld', []),
            ];
            try {
                $this->groups->syncItems($id, $selection);
                $this->setFlash('success', $this->t('groups_items_saved'));
            } catch (\Throwable $e) {
                $this->setFlash('error', $this->t('groups_items_save_failed', ['error' => $e->getMessage()]));
            }
            $this->redirect('product-groups', ['do' => 'items', 'id' => $id]);
        }

        $catalog = $this->itemRepo->availableCatalog();
        $selected = $this->itemRepo->selectionMap($id);

        $this->render('product-groups/items', [
            'group'    => $group,
            'catalog'  => $catalog,
            'selected' => $selected,
        ]);
    }

    // ─── Discount matrix ────────────────────────────────────────────────

    public function doMatrix()
    {
        $id = (int) $this->input('id');
        $group = $this->groupRepo->find($id);
        if (!$group) {
            $this->setFlash('error', $this->t('groups_not_found'));
            $this->redirect('product-groups');
        }

        if ($this->isPost()) {
            $this->verifyCsrf();
            $rows = [];
            $rowsInput = $this->input('rows', []);
            if (is_array($rowsInput)) {
                foreach ($rowsInput as $tierId => $vals) {
                    $rows[(int) $tierId] = [
                        'new'     => (float) ($vals['new'] ?? 0),
                        'renewal' => (float) ($vals['renewal'] ?? 0),
                    ];
                }
            }
            try {
                $this->groups->saveMatrix($id, $rows);
                $this->setFlash('success', $this->t('groups_matrix_saved'));
            } catch (\Throwable $e) {
                $this->setFlash('error', $this->t('flash_save_failed', ['error' => $e->getMessage()]));
            }
            $this->redirect('product-groups', ['do' => 'matrix', 'id' => $id]);
        }

        $tiers = $this->tierRepo->activeOrdered();
        $matrix = $this->matrixRepo->matrixForGroup($id);

        $this->render('product-groups/matrix', [
            'group'  => $group,
            'tiers'  => $tiers,
            'matrix' => $matrix,
        ]);
    }

    // ────────────────────────────────────────────────────────────────

    private function renderForm($group, array $formData = null, array $errors = [])
    {
        $values = $formData !== null ? $formData : [
            'name' => $group ? $group->name : '',
            'description' => $group ? ($group->description ?: '') : '',
            'is_active' => $group ? (int) $group->is_active : 1,
        ];

        $this->render('product-groups/form', [
            'group'  => $group,
            'values' => $values,
            'errors' => $errors,
            'isEdit' => $group !== null,
        ]);
    }

    private function collectFormData()
    {
        return [
            'name' => trim((string) $this->input('name', '')),
            'description' => trim((string) $this->input('description', '')),
            'is_active' => $this->input('is_active') ? 1 : 0,
        ];
    }

    private function validatePayload(array $data)
    {
        $v = new Validator($data);
        $v->required('name', 'Name')
          ->maxLength('name', 120, 'Name');
        return $v->errors();
    }
}
