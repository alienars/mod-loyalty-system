<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RbacRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;

/**
 * Phase 13 — RBAC admin page.
 *
 * Single screen with three sections:
 *
 *   1. Status banner — current mode (bootstrap / configured), the
 *      number of roles/admins with assignments.
 *
 *   2. Roles matrix — every WHMCS role × every scope. Each cell is
 *      a checkbox. The wildcard column is a single checkbox that
 *      grants every scope.
 *
 *   3. Admin overrides — narrow table of admin-specific scope
 *      additions (for "give Alice ad-hoc access to marketing
 *      exports" patterns).
 *
 * Only admins with `manage_permissions` scope can reach this page.
 * The Full Administrator role gets that scope implicitly so the
 * system administrator can't accidentally lock themselves out.
 */
class RbacController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::MANAGE_PERMISSIONS;

    /** @var RbacRepository */
    private $repo;
    /** @var PermissionService */
    private $permissions;

    public function __construct(
        ConfigRepository $config,
        RbacRepository $repo,
        PermissionService $permissions
    ) {
        parent::__construct($config);
        $this->repo = $repo;
        $this->permissions = $permissions;
    }

    public function index()
    {
        $do = isset($_GET['do']) ? $_GET['do'] : '';
        if ($this->isPost()) {
            if ($do === 'saverole') {
                $this->doSaveCustomRole();
            } elseif ($do === 'deleterole') {
                $this->doDeleteCustomRole();
            } elseif ($do === 'saveassign') {
                $this->doSaveAssignment();
            } elseif ($do === 'deleteassign') {
                $this->doDeleteAssignment();
            }
            $this->redirect('permissions');
            return;
        }

        $state = $this->repo->load();
        $roles = $this->repo->listRoles();
        $admins = $this->repo->listAdmins();

        $customRolesCount = count($state['custom_roles'] ?? []);
        $assignmentsCount = count($state['assignments']['whmcs_roles'] ?? []) + count($state['assignments']['whmcs_admins'] ?? []);

        $this->render('rbac/index', [
            'state'                => $state,
            'roles'                => $roles,
            'admins'               => $admins,
            'scopeGroups'          => $this->buildScopeGroups(),
            'isBootstrap'          => $this->permissions->isBootstrapMode(),
            'customRolesCount'     => $customRolesCount,
            'assignmentsCount'     => $assignmentsCount,
        ]);
    }

    private function doSaveCustomRole()
    {
        try {
            $this->verifyCsrf();
            $id = isset($_POST['role_id']) ? trim($_POST['role_id']) : '';
            if ($id === '') {
                $id = 'cr_' . uniqid();
            }
            $name = isset($_POST['name']) ? trim($_POST['name']) : '';
            if ($name === '') {
                throw new \Exception("Role name is required");
            }
            $rawScopes = isset($_POST['scopes']) && is_array($_POST['scopes']) ? $_POST['scopes'] : [];
            $scopes = [];
            foreach ($rawScopes as $s) {
                if (is_scalar($s)) {
                    $scopes[] = (string) $s;
                }
            }

            $state = $this->repo->load();
            $state['custom_roles'][$id] = [
                'name' => $name,
                'scopes' => $scopes
            ];
            $this->repo->save($state, $this->currentAdminId());
            $this->permissions->flushCache();
            $this->setFlash('success', 'Custom role saved successfully.');
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
    }

    private function doDeleteCustomRole()
    {
        try {
            $this->verifyCsrf();
            $id = isset($_POST['role_id']) ? trim($_POST['role_id']) : '';
            if ($id === '') {
                return;
            }

            $deleted = $this->repo->deleteCustomRole($id, $this->currentAdminId());
            if ($deleted) {
                $this->permissions->flushCache();
                $this->setFlash('success', 'Custom role deleted.');
            }
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
    }

    private function doSaveAssignment()
    {
        try {
            $this->verifyCsrf();
            $type = isset($_POST['entity_type']) ? trim($_POST['entity_type']) : '';
            $entityId = isset($_POST['entity_id']) ? (int) $_POST['entity_id'] : 0;
            $customRoleId = isset($_POST['custom_role_id']) ? trim($_POST['custom_role_id']) : '';
            
            if ($entityId <= 0 || $customRoleId === '') {
                throw new \Exception("Invalid assignment data");
            }
            
            $state = $this->repo->load();
            if (!isset($state['custom_roles'][$customRoleId])) {
                throw new \Exception("Custom role not found");
            }

            if ($type === 'whmcs_role') {
                $state['assignments']['whmcs_roles'][$entityId] = $customRoleId;
            } elseif ($type === 'whmcs_admin') {
                $state['assignments']['whmcs_admins'][$entityId] = $customRoleId;
            } else {
                throw new \Exception("Invalid entity type");
            }

            $this->repo->save($state, $this->currentAdminId());
            $this->permissions->flushCache();
            $this->setFlash('success', 'Assignment saved.');
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
    }

    private function doDeleteAssignment()
    {
        try {
            $this->verifyCsrf();
            $type = isset($_POST['entity_type']) ? trim($_POST['entity_type']) : '';
            $entityId = isset($_POST['entity_id']) ? (int) $_POST['entity_id'] : 0;
            
            if ($entityId <= 0) {
                return;
            }
            
            $state = $this->repo->load();
            if ($type === 'whmcs_role' && isset($state['assignments']['whmcs_roles'][$entityId])) {
                unset($state['assignments']['whmcs_roles'][$entityId]);
            } elseif ($type === 'whmcs_admin' && isset($state['assignments']['whmcs_admins'][$entityId])) {
                unset($state['assignments']['whmcs_admins'][$entityId]);
            }

            $this->repo->save($state, $this->currentAdminId());
            $this->permissions->flushCache();
            $this->setFlash('success', 'Assignment deleted.');
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
    }

    /**
     * Build the scope group structure with translated labels for the
     * matrix UI.
     *
     * @return array<int, array{key: string, label: string, scopes: array<int, array{key: string, label: string}>}>
     */
    private function buildScopeGroups()
    {
        $out = [];
        foreach (Scopes::groups() as $groupKey => $scopes) {
            $resolvedScopes = [];
            foreach ($scopes as $scopeKey) {
                $resolvedScopes[] = [
                    'key'   => $scopeKey,
                    'label' => $this->t('rbac_scope_' . $scopeKey),
                ];
            }
            $out[] = [
                'key'    => $groupKey,
                'label'  => $this->t('rbac_scope_group_' . $groupKey),
                'scopes' => $resolvedScopes,
            ];
        }
        return $out;
    }

    private function currentAdminId()
    {
        if (isset($_SESSION['adminid']) && $_SESSION['adminid'] > 0) {
            return (int) $_SESSION['adminid'];
        }
        return 0;
    }
}
