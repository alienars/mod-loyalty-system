<?php

namespace LoyaltySystem\Hooks;

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\Scopes;

/**
 * Injects a "Loyalty Credits" link into the "Other Actions" sidebar of the
 * WHMCS admin client-summary page (AdminAreaClientSummaryActionLinks hook).
 *
 * Access control:
 *   • The button is ONLY rendered when the currently logged-in admin holds
 *     the Scopes::MANAGE_CLIENT_LOYALTY_POPUP scope. No scope → no button,
 *     preventing any visual hint that the feature exists.
 *   • The popup controller enforces the same scope independently, so even a
 *     direct URL attempt is blocked at the server level.
 */
class AdminClientSummaryHook
{
    /**
     * @param  array $vars  WHMCS hook payload; always contains 'userid'.
     * @return array        Array of HTML link strings shown in Other Actions.
     */
    public function handle(array $vars): array
    {
        $adminId = isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0;
        if ($adminId <= 0) {
            return [];
        }

        $clientId = isset($vars['userid']) ? (int) $vars['userid'] : 0;
        if ($clientId <= 0) {
            return [];
        }

        try {
            /** @var PermissionService $permissions */
            $permissions = ServiceContainer::resolve(PermissionService::class);
            if (!$permissions->adminCan($adminId, Scopes::MANAGE_CLIENT_LOYALTY_POPUP)) {
                return [];
            }
        } catch (\Throwable $e) {
            // Permission check failed — fail closed; never show the button.
            return [];
        }

        $url = htmlspecialchars(
            'addonmodules.php?module=loyaltySystem&action=client-credit-popup&id=' . $clientId,
            ENT_QUOTES,
            'UTF-8'
        );

        $onclick = htmlspecialchars(
            "window.open('addonmodules.php?module=loyaltySystem&action=client-credit-popup&id={$clientId}',"
            . "'ls_credit_popup_{$clientId}',"
            . "'status=0,scrollbars=1,resizable=1,width=950,height=680'); return false;",
            ENT_QUOTES,
            'UTF-8'
        );

        return [
            '<a href="' . $url . '" onclick="' . $onclick . '">'
            . '<i class="fa fa-coins"></i> Loyalty Credits'
            . '</a>',
        ];
    }
}
