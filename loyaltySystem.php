<?php
/**
 * Loyalty System — WHMCS Addon Module
 *
 * Entry point. All business logic lives under src/.
 * Folder + main file MUST be exactly "loyaltySystem" (camelCase) so
 * Linux file-system + WHMCS function lookup line up. Function names
 * below must match the folder name exactly for WHMCS to call them.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/src/Bootstrap/Autoloader.php';
\LoyaltySystem\Bootstrap\Autoloader::register();

use LoyaltySystem\Bootstrap\Installer;
use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Config\ModuleMeta;
use LoyaltySystem\Http\Admin\AdminRouter;
use LoyaltySystem\Http\Client\ClientRouter;

/**
 * Phase 11.6 — Module metadata centralization.
 *
 * Pre-11.6 this function read a `version.txt` file and hard-coded the
 * name/author/description. The four fields drifted out of sync as the
 * module evolved across phases. They now resolve from a single source
 * of truth (`ModuleMeta`) so a release-time version bump is one
 * constant change.
 *
 * The `fields` array also gained the Phase 11.6 "Menu alias" field —
 * a single text input exposed on the WHMCS addon-modules config page.
 *
 * ─── Phase 11.6 post-release fix — menu alias delivery ────────────
 *
 * The original implementation tried to mutate the Addons dropdown via
 * the `AdminAreaNavbar` hook. That approach failed silently because
 * WHMCS renders the Addons dropdown by reading each activated addon's
 * `_config()['name']` directly — it does NOT consult per-addon Menu
 * Item mutations made through that hook. Calling `setLabel()` on a
 * Menu Item we walked to had no effect.
 *
 * The correct standard WHMCS pattern is to return the desired display
 * name DIRECTLY from `_config()`. WHMCS uses that value everywhere it
 * needs the addon's label — the Addons dropdown, the breadcrumb, the
 * addon's own config page title — so a single dynamic value yields
 * consistent white-labeling across every WHMCS surface.
 *
 * The lookup is cached in a static so repeated `_config()` calls
 * within a single request don't repeat the SELECT.
 */
function loyaltySystem_config()
{
    static $resolvedName = null;

    if ($resolvedName === null) {
        $resolvedName = ModuleMeta::NAME;
        try {
            $alias = \WHMCS\Database\Capsule::table('tbladdonmodules')
                ->where('module', 'loyaltySystem')
                ->where('setting', 'menu_alias')
                ->value('value');
            if (is_string($alias) && trim($alias) !== '') {
                $resolvedName = trim($alias);
            }
        } catch (\Throwable $e) {
            // tbladdonmodules unreachable → keep ModuleMeta::NAME.
        }
    }

    return [
        'name'        => $resolvedName,
        'description' => ModuleMeta::DESCRIPTION,
        'version'     => ModuleMeta::VERSION,
        'author'      => ModuleMeta::AUTHOR,
        'language'    => 'english',
        'fields'      => [
            // Phase 11.6 — Custom Menu Alias.
            // When set, `name` above resolves to this value on every
            // subsequent _config() call across the WHMCS request.
            // Cleared → falls back to ModuleMeta::NAME.
            'menu_alias' => [
                'FriendlyName' => 'Custom Menu Alias',
                'Type'         => 'text',
                'Size'         => '40',
                'Default'      => '',
                'Description'  => 'Optional. When set, the module appears under this name in the WHMCS Addons dropdown, breadcrumb, and addon config page. Leave blank to use the default name ("' . ModuleMeta::NAME . '"). The module URL and internal routing are not affected.',
            ],
        ],
    ];
}

function loyaltySystem_activate($vars = [])
{
    try {
        /** @var Installer $installer */
        $installer = ServiceContainer::resolve(Installer::class);
        $installer->install();

        // Phase 11.6 — Mirror the WHMCS-saved menu_alias into our own
        // settings table so any internal reader sees a coherent value
        // alongside the WHMCS-stored copy. The AdminAreaNavbar hook
        // reads tbladdonmodules directly, so this mirror is defensive
        // (for any future code path that wants to consult the alias
        // via ConfigRepository).
        if (isset($vars['menu_alias'])) {
            try {
                $cfg = ServiceContainer::resolve(ConfigRepository::class);
                $cfg->set(ConfigKeys::MENU_ALIAS, trim((string) $vars['menu_alias']));
            } catch (\Throwable $e) {
                // Mirror failure is non-fatal — the WHMCS-side copy
                // remains authoritative for the menu alias feature.
            }
        }

        return [
            'status' => 'success',
            'description' => 'Loyalty System installed. ' . $installer->summary(),
        ];
    } catch (\Throwable $e) {
        return [
            'status' => 'error',
            'description' => 'Loyalty System install failed: ' . $e->getMessage(),
        ];
    }
}

function loyaltySystem_deactivate()
{
    try {
        /** @var Installer $installer */
        $installer = ServiceContainer::resolve(Installer::class);
        $installer->uninstall();
        return [
            'status' => 'success',
            'description' => 'Loyalty System deactivated. Data preservation follows the "Keep data on uninstall" setting.',
        ];
    } catch (\Throwable $e) {
        return [
            'status' => 'error',
            'description' => 'Loyalty System deactivate failed: ' . $e->getMessage(),
        ];
    }
}

function loyaltySystem_upgrade($vars)
{
    try {
        /** @var Installer $installer */
        $installer = ServiceContainer::resolve(Installer::class);
        $installer->install();

        // Phase 11.6 — Same mirror-sync as activate(). On upgrade WHMCS
        // re-passes the field values; we keep the mod_loyalty_settings
        // copy in step with the WHMCS-side value.
        if (isset($vars['menu_alias'])) {
            try {
                $cfg = ServiceContainer::resolve(ConfigRepository::class);
                $cfg->set(ConfigKeys::MENU_ALIAS, trim((string) $vars['menu_alias']));
            } catch (\Throwable $e) { /* non-fatal */ }
        }

        return [
            'status' => 'success',
            'description' => 'Loyalty System upgraded. ' . $installer->summary(),
        ];
    } catch (\Throwable $e) {
        return [
            'status' => 'error',
            'description' => 'Loyalty System upgrade failed: ' . $e->getMessage(),
        ];
    }
}

function loyaltySystem_output($vars)
{
    try {
        /** @var AdminRouter $router */
        $router = ServiceContainer::resolve(AdminRouter::class);
        $router->dispatch($vars);
    } catch (\Throwable $e) {
        echo '<div style="padding:16px;border:1px solid #ef4444;background:#fef2f2;color:#991b1b;border-radius:8px;font-family:system-ui,sans-serif;">'
            . '<strong>Loyalty System error:</strong> ' . htmlspecialchars($e->getMessage())
            . '</div>';
    }
}

function loyaltySystem_sidebar($vars)
{
    // Phase 1 ships without WHMCS-level admin sidebar entries.
    // Internal module navigation is rendered inside the addon page layout.
    return null;
}

/**
 * Client-area entry point. Routed by WHMCS as:
 *     index.php?m=loyaltySystem[&action=<x>]
 *
 *   action=apply        → POST handler (controller header()+exits)
 *   action=transactions → page render (returns WHMCS array contract)
 *   no action           → defaults to transactions
 *
 * Phase 11.2 — Gated at entry. Any client visiting a loyalty page
 * while out of rollout scope is redirected to clientarea.php and
 * sees no loyalty UI. This covers direct URL access (dashboard,
 * transactions, apply POST) — not just hook injection.
 */
function loyaltySystem_clientarea($vars)
{
    try {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;

        /** @var \LoyaltySystem\Services\RolloutGate $gate */
        $gate = ServiceContainer::resolve(\LoyaltySystem\Services\RolloutGate::class);
        if (!$gate->isEnabledForClient($clientId)) {
            header('Location: clientarea.php');
            exit;
        }

        // Client-facing UI master switch — when off, the loyalty page
        // itself (dashboard + apply POST) is unreachable, mirroring the
        // suppressed navbar/widget/invoice surfaces. Direct URL access is
        // redirected to the standard client area. Background work (earning,
        // tier calculation, cron) is unaffected — this gates display only.
        /** @var ConfigRepository $cfg */
        $cfg = ServiceContainer::resolve(ConfigRepository::class);
        if (!$cfg->getBool(ConfigKeys::CLIENT_UI_ENABLED, false)) {
            header('Location: clientarea.php');
            exit;
        }

        /** @var ClientRouter $router */
        $router = ServiceContainer::resolve(ClientRouter::class);
        $result = $router->dispatch($vars);
        if (is_array($result)) {
            return $result;
        }
    } catch (\Throwable $e) {
        // If routing fails, fall back to the standard client area.
        header('Location: clientarea.php');
        exit;
    }
    // Controller already responded (header+exit) — nothing to return.
}
