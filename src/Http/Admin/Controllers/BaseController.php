<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Config\ModuleMeta;
use LoyaltySystem\Support\Lang;

/**
 * Shared scaffolding for all admin controllers:
 *  - PHP-template rendering (.phtml) via include + extract
 *  - WHMCS CSRF integration (generate_token / check_token)
 *  - Session-backed flash messages
 *  - URL builder for addonmodules.php links
 */
abstract class BaseController
{
    /** @var ConfigRepository */
    protected $config;
    /** @var Lang */
    protected $lang;
    /** @var array */
    protected $vars = [];
    /** @var string */
    protected $action = 'dashboard';
    /** @var array<string,string> */
    protected $routes = [];

    public function __construct(ConfigRepository $config)
    {
        $this->config = $config;
        $this->lang = new Lang('admin');
    }

    /**
     * Shorthand used inside controllers: $this->t('key', ['x' => 'y']).
     */
    protected function t($key, array $replacements = [])
    {
        return $this->lang->trans($key, $replacements);
    }

    public function setContext(array $vars, $action, array $routes)
    {
        $this->vars = $vars;
        $this->action = $action;
        $this->routes = $routes;
    }

    abstract public function index();

    // ─── Rendering ────────────────────────────────────────────────────────

    protected function render($view, array $data = [])
    {
        $viewFile = $this->viewPath($view);
        $layoutFile = $this->viewPath('layouts/main');

        if (!is_file($viewFile)) {
            throw new \RuntimeException("View not found: {$view}");
        }
        if (!is_file($layoutFile)) {
            throw new \RuntimeException('Layout not found: layouts/main');
        }

        $lang = $this->lang;
        $t = function ($key, array $replacements = []) use ($lang) {
            return $lang->trans($key, $replacements);
        };

        $defaults = [
            'moduleName'      => $lang->trans('module_name'),
            // Phase 11.6 — Single source of truth. Pre-11.6 this fell
            // back to '1.0.0' when WHMCS didn't pass a version in $vars,
            // which was visible on the dashboard even after a bump.
            'moduleVersion'   => ModuleMeta::VERSION,
            'currentAction'   => $this->action,
            'navItems'        => $this->navItems(),
            'flash'           => $this->pullFlash(),
            'baseUrl'         => $this->moduleUrl(),
            'csrfToken'       => $this->csrfToken(),
            'cssInline'       => $this->loadAdminCss(),
            'lang'            => $lang,
            't'               => $t,
            'isRtl'           => $lang->isRtl(),
            'navModuleLabel'  => $lang->trans('nav_module_label'),
        ];

        $payload = array_merge($defaults, $data);

        $content = $this->renderPartial($viewFile, $payload);
        $payload['content'] = $content;

        echo $this->renderPartial($layoutFile, $payload);
    }

    private function renderPartial($file, array $payload)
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

    private function viewPath($view)
    {
        return realpath(__DIR__ . '/../../../..') . DIRECTORY_SEPARATOR
            . 'resources' . DIRECTORY_SEPARATOR
            . 'views' . DIRECTORY_SEPARATOR
            . 'admin' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $view) . '.phtml';
    }

    private function loadAdminCss()
    {
        $cssFile = realpath(__DIR__ . '/../../../..') . DIRECTORY_SEPARATOR
            . 'resources' . DIRECTORY_SEPARATOR
            . 'css' . DIRECTORY_SEPARATOR
            . 'admin.css';
        return is_file($cssFile) ? file_get_contents($cssFile) : '';
    }

    private function navItems()
    {
        $items = [
            ['action' => 'dashboard',      'label' => $this->lang->trans('nav_dashboard'),       'icon' => '◫', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_DASHBOARD],
            ['action' => 'tiers',          'label' => $this->lang->trans('nav_tiers'),           'icon' => '◆', 'scope' => \LoyaltySystem\Rbac\Scopes::MANAGE_TIERS],
            ['action' => 'product-groups', 'label' => $this->lang->trans('nav_product_groups'),  'icon' => '▦', 'scope' => \LoyaltySystem\Rbac\Scopes::MANAGE_PRODUCT_GROUPS],
            ['action' => 'manage-credit',  'label' => $this->lang->trans('nav_manage_credit'),   'icon' => '◉', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_CREDIT],
            ['action' => 'discount-codes', 'label' => $this->lang->trans('nav_discount_codes'),  'icon' => '⌘', 'scope' => \LoyaltySystem\Rbac\Scopes::MANAGE_DISCOUNT_CODES],
            ['action' => 'reports',        'label' => $this->lang->trans('nav_reports'),         'icon' => '▤', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_REPORTS],
            // Phase 11.3 — Dedicated Audit Log viewer page.
            ['action' => 'audit-log',      'label' => $this->lang->trans('nav_audit_log'),       'icon' => '◰', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_AUDIT_LOG],
            // Phase 12 — Marketing segmentation & export engine.
            ['action' => 'marketing-segments', 'label' => $this->lang->trans('nav_marketing_segments'), 'icon' => '✦', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_MARKETING_SEGMENTS],
            // Phase 13 — RBAC matrix admin page.
            ['action' => 'permissions',    'label' => $this->lang->trans('nav_permissions'),     'icon' => '⛨', 'scope' => \LoyaltySystem\Rbac\Scopes::MANAGE_PERMISSIONS],
            ['action' => 'settings',       'label' => $this->lang->trans('nav_settings'),        'icon' => '⚙', 'scope' => \LoyaltySystem\Rbac\Scopes::VIEW_SETTINGS],
        ];

        // Phase 13 — Filter the nav by the current admin's scope set.
        // Items without a granted scope disappear from the sidebar
        // entirely. Combined with the controller-level enforcement
        // in AdminRouter, the admin neither sees nor can reach
        // sections they don't have permission for.
        try {
            $permissions = \LoyaltySystem\Bootstrap\ServiceContainer::resolve(\LoyaltySystem\Rbac\PermissionService::class);
            $adminId = isset($_SESSION['adminid']) ? (int) $_SESSION['adminid'] : 0;
            $items = array_values(array_filter($items, function ($item) use ($permissions, $adminId) {
                if (empty($item['scope'])) { return true; }
                return $permissions->adminCan($adminId, $item['scope']);
            }));
        } catch (\Throwable $e) {
            // If RBAC resolution fails (e.g., DI not bootstrapped),
            // fail open at the nav level — controller-level
            // enforcement still gates actual page access.
        }

        return $items;
    }

    // ─── URL helpers ──────────────────────────────────────────────────────

    protected function moduleUrl($action = null, array $extra = [])
    {
        $params = ['module' => 'loyaltySystem'];
        if ($action !== null) {
            $params['action'] = $action;
        }
        return 'addonmodules.php?' . http_build_query(array_merge($params, $extra));
    }

    /**
     * Absolute web URL to a file under the module root (e.g. an uploaded
     * asset), correct regardless of the WHMCS install subdirectory or the
     * customisable admin-folder name.
     *
     * Admin pages live one level below the WHMCS root, so a *relative*
     * asset path (e.g. "modules/addons/...") wrongly resolves under
     * /admin/modules/... . We anchor to the configured WHMCS System URL
     * via \App::getSystemURL(); if that isn't available we fall back to a
     * one-level-up relative path ("../"), which is also subdirectory-safe
     * because the admin directory is always exactly one level under root.
     *
     * @param string $relativePath  Path under the module root, e.g.
     *                              "assets/tier-icons/foo.png".
     */
    protected function moduleAssetUrl($relativePath = '')
    {
        $relativePath = ltrim((string) $relativePath, '/');
        $modulePath = 'modules/addons/loyaltySystem/' . $relativePath;

        $base = '';
        try {
            if (class_exists('\App') && method_exists('\App', 'getSystemURL')) {
                $base = (string) \App::getSystemURL();
            }
        } catch (\Throwable $e) {
            $base = '';
        }

        if ($base === '') {
            // Fallback: from /admin/ up one level to the WHMCS root.
            return '../' . $modulePath;
        }
        return rtrim($base, '/') . '/' . $modulePath;
    }

    protected function redirect($action = null, array $extra = [])
    {
        header('Location: ' . $this->moduleUrl($action, $extra));
        exit;
    }

    // ─── Input / CSRF ─────────────────────────────────────────────────────

    protected function isPost()
    {
        return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
    }

    protected function input($key, $default = null)
    {
        if (array_key_exists($key, $_POST)) {
            return $_POST[$key];
        }
        if (array_key_exists($key, $_GET)) {
            return $_GET[$key];
        }
        return $default;
    }

    protected function csrfToken()
    {
        if (function_exists('generate_token')) {
            // WHMCS returns the markup; we want the bare value.
            // generate_token('plain') returns just the hex string.
            return generate_token('plain');
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['loyalty_csrf'])) {
            $_SESSION['loyalty_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['loyalty_csrf'];
    }

    protected function verifyCsrf()
    {
        if (function_exists('check_token')) {
            check_token();
            return;
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $submitted = isset($_POST['token']) ? (string) $_POST['token'] : '';
        $expected = isset($_SESSION['loyalty_csrf']) ? (string) $_SESSION['loyalty_csrf'] : '';
        if ($expected === '' || !hash_equals($expected, $submitted)) {
            throw new \RuntimeException('CSRF token mismatch.');
        }
    }

    // ─── JSON (AJAX endpoints) ──────────────────────────────────────────────

    /**
     * Emit a JSON response and terminate. Shared by AJAX polling endpoints
     * (e.g. the cron status poll and the marketing export status poll). Sends
     * no-store so the browser never caches a transient status snapshot.
     */
    protected function jsonResponse(array $payload, $status = 200)
    {
        // CRITICAL: the WHMCS admin page prints/buffers its own HTML chrome
        // around the module's _output(). Discard anything buffered so far so
        // the body is PURE JSON — otherwise "<admin html>{json}" reaches the
        // browser and JSON.parse() throws, silently breaking every poll.
        // No-op (and harmless) when nothing is buffered.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code((int) $status);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store, max-age=0');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ─── Flash messages ───────────────────────────────────────────────────

    protected function setFlash($type, $message)
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (!isset($_SESSION['loyalty_flash']) || !is_array($_SESSION['loyalty_flash'])) {
            $_SESSION['loyalty_flash'] = [];
        }
        $_SESSION['loyalty_flash'][] = ['type' => $type, 'message' => $message];
    }

    protected function pullFlash()
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $flash = isset($_SESSION['loyalty_flash']) ? $_SESSION['loyalty_flash'] : [];
        unset($_SESSION['loyalty_flash']);
        return is_array($flash) ? $flash : [];
    }
}
