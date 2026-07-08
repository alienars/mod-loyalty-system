<?php

namespace LoyaltySystem\Config;

/**
 * Phase 11.6 — Centralized module metadata.
 *
 * Single source of truth for the module's version, author, and
 * description. Every display surface (admin sidebar footer, WHMCS
 * addon-modules config page, AdminAreaNav menu entry) reads from
 * here, so a release-time version bump is one constant change.
 *
 * Pre-11.6 the version was scattered across:
 *   • version.txt
 *   • loyaltySystem_config() author field hardcode
 *   • main.phtml sidebar (twice: brand block + footer)
 *   • dashboard.phtml page header meta line
 *   • ConfigKeys::MODULE_VERSION default
 *
 * They drifted out of sync (version.txt said 1.0.4, ConfigKeys said
 * 1.0.0, loyaltySystem.php fell back to '1.0.0' if version.txt was
 * unreadable). This class collapses all of those into ONE constant
 * read at runtime — no file I/O, no DB read.
 */
class ModuleMeta
{
    /**
     * The canonical module version. Bump this and ONLY this on release.
     */
    const VERSION = '1.25.0';

    /** Author shown on the WHMCS addon-modules config page. */
    const AUTHOR = 'SP Dev Team';

    /**
     * Display name in the WHMCS Addons menu (override-able via the
     * new menu-alias setting in Phase 11.6).
     */
    const NAME = 'Loyalty System';

    /**
     * Short, high-level description shown on the WHMCS addon-modules
     * config page. Kept concise on purpose — feature detail lives in
     * the module's own admin pages, not here.
     */
    const DESCRIPTION = 'Reward customer loyalty with automated tiers, points, and discount coupons — fully self-contained, with no WHMCS core changes.';
}
