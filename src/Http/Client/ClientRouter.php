<?php

namespace LoyaltySystem\Http\Client;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Http\Client\Controllers\DashboardController;
use LoyaltySystem\Http\Client\Controllers\InvoiceApplyController;

/**
 * Routes index.php?m=loyaltySystem&action=<x> to the right
 * client-side controller.
 *
 *   dashboard — Phase 9.2 unified Loyalty Club dashboard (default)
 *   apply     — POST handler for invoice loyalty-credit application
 *
 * Default (no action) → dashboard.
 *
 * Phase 9.3 cleanup: removed legacy `transactions` and `build-coupon`
 * routes — both flows are now first-class sections of the dashboard.
 */
class ClientRouter
{
    /** @var ServiceContainer */
    private $container;

    /** @var array<string,string> */
    private $routes = [
        'dashboard' => DashboardController::class,
        'apply'     => InvoiceApplyController::class,
    ];

    /** @var string */
    private $defaultAction = 'dashboard';

    public function __construct(ServiceContainer $container)
    {
        $this->container = $container;
    }

    /**
     * @return array|null Array → forwarded to WHMCS as the page contract.
     *                    null  → controller already responded (header+exit).
     */
    public function dispatch(array $vars)
    {
        $action = isset($_GET['action']) ? trim((string) $_GET['action']) : $this->defaultAction;
        if ($action === '' || !isset($this->routes[$action])) {
            // Phase 9.3: unknown actions (including the retired
            // `transactions` and `build-coupon`) gracefully land
            // on the unified dashboard instead of 404'ing.
            $action = $this->defaultAction;
        }

        $controller = $this->container->get($this->routes[$action]);
        return $controller->handle();
    }
}
