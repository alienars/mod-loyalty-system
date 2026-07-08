<?php

namespace LoyaltySystem\Http\Admin;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Http\Admin\Controllers\AuditLogController;
use LoyaltySystem\Http\Admin\Controllers\BaseController;
use LoyaltySystem\Http\Admin\Controllers\ClientCreditPopupController;
use LoyaltySystem\Http\Admin\Controllers\DashboardController;
use LoyaltySystem\Http\Admin\Controllers\DiscountCodesController;
use LoyaltySystem\Http\Admin\Controllers\ManageCreditController;
use LoyaltySystem\Http\Admin\Controllers\MarketingController;
use LoyaltySystem\Http\Admin\Controllers\ProductGroupsController;
use LoyaltySystem\Http\Admin\Controllers\RbacController;
use LoyaltySystem\Http\Admin\Controllers\ReportsController;
use LoyaltySystem\Http\Admin\Controllers\SettingsController;
use LoyaltySystem\Http\Admin\Controllers\TiersController;
use LoyaltySystem\Rbac\AccessDeniedException;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RbacRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Services\AuditLogger;

/**
 * Maps ?action=<x>&do=<y> to a controller method.
 *   - action absent / unknown → dashboard
 *   - do absent / unknown     → index()
 *
 * ─── Phase 13 — RBAC enforcement ───────────────────────────────
 *
 * Before dispatching the requested method, the router checks whether
 * the controller uses the RequiresPermission trait. If so, it calls
 * the trait's `getRequiredScopeForMethod()` to get the scope this
 * method needs, then calls `PermissionService::requireScope()`.
 *
 * On AccessDeniedException, the router:
 *   1. Writes a `rbac.access_denied` audit row with the actor's
 *      admin id, role id, the attempted action, and the missing
 *      scope.
 *   2. Renders the access-denied placeholder view via the same
 *      `BaseController::render()` chrome so the user sees a proper
 *      page (not a raw exception).
 */
class AdminRouter
{
    /** @var ServiceContainer */
    private $container;

    /** @var array<string,string> */
    private $routes = [
        'dashboard'      => DashboardController::class,
        'tiers'          => TiersController::class,
        'product-groups' => ProductGroupsController::class,
        'manage-credit'  => ManageCreditController::class,
        'discount-codes' => DiscountCodesController::class,
        'reports'        => ReportsController::class,
        'audit-log'      => AuditLogController::class,           // Phase 11.3
        'marketing-segments' => MarketingController::class,      // Phase 12
        'permissions'         => RbacController::class,               // Phase 13
        'settings'            => SettingsController::class,
        'client-credit-popup' => ClientCreditPopupController::class,  // Phase 15
    ];

    public function __construct(ServiceContainer $container)
    {
        $this->container = $container;
    }

    public function dispatch(array $vars)
    {
        $action = isset($_GET['action']) ? trim((string) $_GET['action']) : 'dashboard';
        if (!isset($this->routes[$action])) {
            $action = 'dashboard';
        }

        $controllerClass = $this->routes[$action];
        $controller = $this->container->get($controllerClass);
        $controller->setContext($vars, $action, $this->routes);

        $method = 'index';
        if (isset($_GET['do'])) {
            $candidate = 'do' . str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', (string) $_GET['do'])));
            if (method_exists($controller, $candidate)) {
                $method = $candidate;
            }
        }

        // Phase 13 — RBAC enforcement
        try {
            $this->enforcePermission($controller, $action, $method);
        } catch (AccessDeniedException $e) {
            $this->renderAccessDenied($controller, $e);
            return;
        }

        $controller->{$method}();
    }

    /**
     * If the controller opts into RBAC (via the RequiresPermission
     * trait), check whether the current admin holds the scope for
     * this method. Throws AccessDeniedException on failure.
     */
    private function enforcePermission($controller, $action, $method)
    {
        if (!$this->usesPermissionTrait($controller)) {
            return; // Controller opts out — no enforcement.
        }

        $scope = $controller->getRequiredScopeForMethod($method);
        if ($scope === '' || $scope === null) {
            return; // Trait present but no scope declared — opt-out.
        }

        $adminId = $this->currentAdminId();
        /** @var PermissionService $permissions */
        $permissions = $this->container->get(PermissionService::class);

        try {
            $permissions->requireScope($adminId, $scope, $action . ($method !== 'index' ? '.' . $method : ''));
        } catch (AccessDeniedException $denied) {
            // Audit row with full context for the security trail.
            try {
                /** @var AuditLogger $audit */
                $audit = $this->container->get(AuditLogger::class);
                /** @var RbacRepository $rbacRepo */
                $rbacRepo = $this->container->get(RbacRepository::class);
                $admin = $rbacRepo->findAdmin($adminId);
                $audit->record(AuditEvents::RBAC_ACCESS_DENIED, [
                    'severity'          => 'warning',
                    'admin_id'          => $adminId,
                    'role_id'           => $admin ? (int) $admin->roleid : null,
                    'attempted_action'  => $denied->getAttemptedAction(),
                    'required_scope'    => $denied->getRequiredScope(),
                ]);
            } catch (\Throwable $e) {
                // Audit failure must not affect the denial response.
            }
            throw $denied;
        }
    }

    /**
     * Render the access-denied placeholder. Reuses the standard
     * admin chrome (sidebar, layout) so the user sees a proper page.
     */
    private function renderAccessDenied($controller, AccessDeniedException $e)
    {
        if (!($controller instanceof BaseController)) {
            // Fallback — bare error if we somehow can't reuse the chrome.
            echo '<div style="padding:16px;border:1px solid #ef4444;background:#fef2f2;color:#991b1b;">'
                . 'Access denied: missing scope <code>' . htmlspecialchars($e->getRequiredScope()) . '</code>'
                . '</div>';
            return;
        }

        /** @var PermissionService $permissions */
        $permissions = $this->container->get(PermissionService::class);
        /** @var RbacRepository $rbacRepo */
        $rbacRepo = $this->container->get(RbacRepository::class);

        $adminId = $this->currentAdminId();
        $admin = $adminId > 0 ? $rbacRepo->findAdmin($adminId) : null;
        $role = ($admin && $admin->roleid) ? $rbacRepo->findRole((int) $admin->roleid) : null;

        $grantedScopes = $permissions->scopesFor($adminId);

        // Build the list of sections this admin CAN reach (for the
        // helpful "here's what you have access to" sidebar on the
        // denied page).
        $accessibleSections = $this->buildAccessibleSections($controller, $grantedScopes);

        // Render via the controller's standard layout — gives us
        // navItems, baseUrl, t(), etc. for free.
        $this->renderViaController($controller, 'rbac/access-denied', [
            'requiredScope'      => $e->getRequiredScope(),
            'attemptedAction'    => $e->getAttemptedAction(),
            'grantedScopes'      => $grantedScopes,
            'roleName'           => $role ? (string) $role->name : '(unknown)',
            'accessibleSections' => $accessibleSections,
        ]);
    }

    /**
     * Walk the route table and return entries whose required scope
     * the admin currently holds.
     *
     * @return array<int, array{action: string, label: string, scope: string}>
     */
    private function buildAccessibleSections(BaseController $controller, array $grantedScopes)
    {
        $sections = [];
        foreach ($this->routes as $action => $controllerClass) {
            try {
                $c = $this->container->get($controllerClass);
                if (!$this->usesPermissionTrait($c)) { continue; }
                $scope = $c->getRequiredScopeForMethod('index');
                $hasIt = in_array('*', $grantedScopes, true) || in_array($scope, $grantedScopes, true);
                if ($hasIt) {
                    $sections[] = [
                        'action' => $action,
                        'label'  => $this->labelFor($action),
                        'scope'  => $scope,
                    ];
                }
            } catch (\Throwable $e) {
                // skip
            }
        }
        return $sections;
    }

    private function labelFor($action)
    {
        // Mirror the nav labels used by BaseController::navItems().
        $map = [
            'dashboard'           => 'nav_dashboard',
            'tiers'               => 'nav_tiers',
            'product-groups'      => 'nav_product_groups',
            'manage-credit'       => 'nav_manage_credit',
            'discount-codes'      => 'nav_discount_codes',
            'reports'             => 'nav_reports',
            'audit-log'           => 'nav_audit_log',
            'marketing-segments'  => 'nav_marketing_segments',
            'permissions'         => 'nav_permissions',
            'settings'            => 'nav_settings',
        ];
        $key = isset($map[$action]) ? $map[$action] : $action;
        // Fall through to the raw action if we don't have a Lang
        // instance handy here.
        return $key;
    }

    /**
     * Call BaseController::render() to use its sidebar/layout chrome
     * for the access-denied page. We use reflection because render()
     * is `protected`.
     */
    private function renderViaController(BaseController $controller, $view, array $data)
    {
        try {
            $ref = new \ReflectionMethod($controller, 'render');
            $ref->setAccessible(true);
            $ref->invoke($controller, $view, $data);
        } catch (\Throwable $e) {
            echo '<div style="padding:20px;color:#991b1b;">Access denied. (Render failed: '
                . htmlspecialchars($e->getMessage()) . ')</div>';
        }
    }

    private function usesPermissionTrait($controller)
    {
        // PHP 7.2-compatible trait detection via class_uses_recursive.
        $traits = $this->classUsesRecursive(get_class($controller));
        return in_array(RequiresPermission::class, $traits, true);
    }

    /**
     * Recursively collect every trait used by a class (including
     * traits used by parent classes and by traits-using-traits).
     *
     * @return string[]
     */
    private function classUsesRecursive($class)
    {
        $traits = [];
        do {
            $traits = array_merge(class_uses($class) ?: [], $traits);
        } while ($class = get_parent_class($class));
        // Pull in traits that traits themselves use.
        foreach ($traits as $trait) {
            $traits = array_merge(class_uses($trait) ?: [], $traits);
        }
        return array_unique($traits);
    }

    private function currentAdminId()
    {
        if (isset($_SESSION['adminid']) && $_SESSION['adminid'] > 0) {
            return (int) $_SESSION['adminid'];
        }
        return 0;
    }
}
