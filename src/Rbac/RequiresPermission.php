<?php

namespace LoyaltySystem\Rbac;

/**
 * Phase 13 — Controller-level RBAC enforcement trait.
 *
 * Usage:
 *
 *   class TiersController extends BaseController
 *   {
 *       use RequiresPermission;
 *       protected $requiredScope = Scopes::MANAGE_TIERS;
 *       // ...
 *   }
 *
 * The AdminRouter calls `getRequiredScopeForMethod($method)` BEFORE
 * dispatching the requested method. If the admin doesn't hold the
 * returned scope, `AccessDeniedException` is thrown and the router
 * renders the no-permissions page + writes the audit row.
 *
 * ─── Per-method overrides ─────────────────────────────────────────
 *
 * Some controllers have methods with different scope needs. Override
 * `methodScope()` to map specific methods to specific scopes; return
 * null to fall back to `$requiredScope`:
 *
 *   protected function methodScope($method)
 *   {
 *       if ($method === 'doExportCsv') {
 *           return Scopes::EXPORT_MARKETING_DATA;
 *       }
 *       return null;  // default scope
 *   }
 */
trait RequiresPermission
{
    // Note — the consuming class MUST declare its own
    // `protected $requiredScope = Scopes::SOMETHING;` property.
    // We deliberately do NOT declare the property in the trait so
    // there is no property-composition conflict when controllers
    // set their own default (PHP would emit a strict-mode notice
    // about duplicate property declarations across the trait
    // hierarchy).
    //
    // If a controller omits the declaration, `getRequiredScopeForMethod()`
    // below falls back to the wildcard `'*'` — the strictest possible
    // default, effectively making the controller unreachable until a
    // scope is declared.

    /**
     * Override in controllers that need per-method scope mapping.
     * Return null to fall back to `$requiredScope` declared on the
     * consuming class.
     *
     * @param string $method The about-to-be-called method name.
     * @return string|null
     */
    protected function methodScope($method)
    {
        return null;
    }

    /**
     * Resolve the scope required for a given method on this
     * controller. The AdminRouter calls this before dispatch.
     */
    public function getRequiredScopeForMethod($method)
    {
        $override = $this->methodScope((string) $method);
        if ($override !== null && $override !== '') {
            return (string) $override;
        }
        return isset($this->requiredScope) ? (string) $this->requiredScope : '*';
    }
}
