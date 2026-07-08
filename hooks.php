<?php
/**
 * WHMCS hook registrations for Loyalty System.
 *
 * All handlers are thin closures that resolve a class from the DI
 * container and delegate. No business logic lives in this file.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/src/Bootstrap/Autoloader.php';
\LoyaltySystem\Bootstrap\Autoloader::register();

use LoyaltySystem\Bootstrap\ServiceContainer;
use LoyaltySystem\Cron\CronScheduler;
use LoyaltySystem\Hooks\ClientAreaHomepageHook;
use LoyaltySystem\Hooks\ClientAreaViewInvoiceHook;
use LoyaltySystem\Hooks\InvoicePaidHook;
use LoyaltySystem\Hooks\ShoppingCartValidatePromotionHook;
use LoyaltySystem\Hooks\TierEvaluationHook;
use LoyaltySystem\Services\RolloutGate;
use WHMCS\Database\Capsule;
use WHMCS\View\Menu\Item as MenuItem;

/**
 * Phase 11.2 — Production rollout gating helpers.
 *
 * Every hook below consults RolloutGate as its FIRST step. The
 * indirection is a pair of tiny lambdas so each hook stays a single
 * thin closure — no copy-pasted gate-resolve boilerplate, no scattered
 * `if` statements.
 *
 *   lsGateForClient(int $clientId): bool
 *       Returns true iff the loyalty system is active for $clientId.
 *
 *   lsGateClientFromInvoice(int $invoiceId): int
 *       Maps an invoice id → its client id (with safe fallback to 0).
 *
 *   lsResolveClientId(array $vars): int
 *       Pulls a client id out of a WHMCS hook payload. Tries every
 *       known field (userid, clientid, invoiceid → userid lookup,
 *       $_SESSION['uid']). Returns 0 when none are usable; the
 *       caller is then free to short-circuit.
 */
$lsGateForClient = function ($clientId) {
    try {
        /** @var RolloutGate $gate */
        $gate = ServiceContainer::resolve(RolloutGate::class);
        return $gate->isEnabledForClient((int) $clientId);
    } catch (\Throwable $e) {
        // Gate resolution itself failed — fail closed. Never let a
        // gate-side bug accidentally expose loyalty features.
        return false;
    }
};
$lsGateGlobally = function () {
    try {
        /** @var RolloutGate $gate */
        $gate = ServiceContainer::resolve(RolloutGate::class);
        return $gate->isEnabledGlobally();
    } catch (\Throwable $e) {
        return false;
    }
};
$lsResolveClientId = function (array $vars) {
    if (!empty($vars['userid']))   { return (int) $vars['userid']; }
    if (!empty($vars['clientid'])) { return (int) $vars['clientid']; }
    if (!empty($vars['invoiceid'])) {
        try {
            $row = Capsule::table('tblinvoices')
                ->where('id', (int) $vars['invoiceid'])
                ->first(['userid']);
            if ($row) { return (int) $row->userid; }
        } catch (\Throwable $e) { /* fall through */ }
    }
    if (isset($_SESSION['uid']) && (int) $_SESSION['uid'] > 0) {
        return (int) $_SESSION['uid'];
    }
    return 0;
};

// ─── InvoicePaid ──────────────────────────────────────────────────────
// Awards loyalty points based on cash actually received.
// STRICT anti-double-dip: if loyalty credit was used on this invoice,
// the engine throws DoubleAwardPreventedException and the hook skips.
// Phase 11.2 — Gated by RolloutGate: skip if the invoice owner is not
// in the active rollout scope. No earn, no log spam, no state.
add_hook('InvoicePaid', 1, function ($vars) use ($lsGateForClient, $lsResolveClientId) {
    if (!$lsGateForClient($lsResolveClientId((array) $vars))) { return; }
    /** @var InvoicePaidHook $h */
    $h = ServiceContainer::resolve(InvoicePaidHook::class);
    $h->handle((array) $vars);
});

// Phase 10.8 — Mark loyalty discount codes as USED on payment, closing
// the cart-vs-invoice race window where uses < maxuses still allowed a
// brief second application before WHMCS incremented `tblpromotions.uses`.
// Phase 11.2 — Gated.
add_hook('InvoicePaid', 5, function ($vars) use ($lsGateForClient, $lsResolveClientId) {
    if (!$lsGateForClient($lsResolveClientId((array) $vars))) { return; }
    try {
        /** @var \LoyaltySystem\Hooks\LoyaltyCodeUsedHook $h */
        $h = ServiceContainer::resolve(\LoyaltySystem\Hooks\LoyaltyCodeUsedHook::class);
        $h->handle((array) $vars);
    } catch (\Throwable $e) {
        // Never block payment processing.
    }
});

// ─── InvoiceCancelled / InvoiceRefunded — credit restore REMOVED ─────
//
// Phase 15 — The credit-restore handlers (priority 1, InvoiceCancelledHook)
// were removed. Loyalty credit spent on an invoice is now PERMANENTLY
// consumed and is never restored when that invoice is later cancelled or
// refunded. The instant tier re-evaluation handlers for these same events
// (priority 50, below) are intentionally kept — a cancellation/refund can
// change a client's spend basis, which still legitimately re-evaluates
// their tier (a separate concern from credit restoration).



// ─── Phase 10.1 — Loyalty balance navbar injection ──────────────────
// Mirrors the spClientWalletNav.php pattern: a single ClientAreaHeader
// hook that emits a JS block which targets the theme's <ul.top-nav>
// (and `.app-nav-menu ul.menu-primary` as a Lagom-2 fallback) and
// prepends a fresh <li> with the loyalty pill button. Off by default —
// admin opts in via the CLIENT_UI_ENABLED setting on the General tab
// (the client-facing UI master switch that also governs the dashboard
// widget, invoice panel, and loyalty page; enforced inside the hook).
//
// All HTML/CSS lives inside NavbarBalanceHook::renderButtonHtml() — that
// is the SINGLE source for the visual. Comments inside that method
// flag the editable regions for the admin.
// Phase 11.2 — Gated. Navbar pill must NOT inject for out-of-scope
// clients (the entire point of the rollout is "no client sees any
// UI until they're enrolled").
add_hook('ClientAreaHeaderOutput', 1, function ($vars) use ($lsGateForClient, $lsResolveClientId) {
    if (!$lsGateForClient($lsResolveClientId((array) $vars))) { return ''; }
    try {
        /** @var \LoyaltySystem\Hooks\NavbarBalanceHook $h */
        $h = ServiceContainer::resolve(\LoyaltySystem\Hooks\NavbarBalanceHook::class);
        return $h->handle((array) $vars);
    } catch (\Throwable $e) {
        return '';
    }
});

// ─── [TESTING] NavbarHook — experimental navbar pill twin ────────────
// Self-contained registration for the NavbarHook test twin. Kept as ONE
// deletable block: it resolves NavbarHook's deps (both already-registered
// singletons) and `new`s the class directly, so there is NO ServiceContainer
// binding to clean up. To disable: comment out this whole add_hook() call.
// To remove entirely: delete this block AND src/Hooks/NavbarHook.php.
// Gated by RolloutGate exactly like the production pill above. Priority 2
// (after the priority-1 production pill); the distinct data-loyalty-nav-test
// marker lets both coexist during evaluation without the dedupe guard
// dropping one.
add_hook('ClientAreaHeaderOutput', 2, function ($vars) use ($lsGateForClient, $lsResolveClientId) {
    if (!$lsGateForClient($lsResolveClientId((array) $vars))) { return ''; }
    try {
        $h = new \LoyaltySystem\Hooks\NavbarHook(
            ServiceContainer::resolve(\LoyaltySystem\Services\CreditEngine::class),
            ServiceContainer::resolve(\LoyaltySystem\Config\ConfigRepository::class)
        );
        return $h->handle((array) $vars);
    } catch (\Throwable $e) {
        return '';
    }
});

// ─── ClientAreaFooterOutput ──────────────────────────────────────────
// Injects the Lagom-2 "Use Loyalty Credit" sidebar panel on viewinvoice.
// Short-circuits to '' on every other client-area page.
// Phase 11.2 — Gated. Out-of-scope clients see a stock WHMCS invoice
// with zero loyalty markup.
add_hook('ClientAreaFooterOutput', 1, function ($vars) use ($lsGateForClient, $lsResolveClientId) {
    if (!$lsGateForClient($lsResolveClientId((array) $vars))) { return ''; }
    /** @var ClientAreaViewInvoiceHook $h */
    $h = ServiceContainer::resolve(ClientAreaViewInvoiceHook::class);
    return $h->handle((array) $vars);
});



// ─── ClientAreaHomepagePanels ───────────────────────────────────────
// Registers the gamified Loyalty Club widget (and downgrade-warning
// panel, when applicable) on the client dashboard via WHMCS's native
// panel API. Theme-agnostic: works on Six, Twenty-One, Lagom 2, and
// any custom theme that implements the panel system. No DOM
// injection, no JS, no theme-specific selectors.
// Phase 11.2 — Gated. Out-of-scope clients see no loyalty widget on
// their dashboard. Session uid is the auth signal here.
add_hook('ClientAreaHomepagePanels', 1, function (MenuItem $homePagePanels) use ($lsGateForClient) {
    $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
    if (!$lsGateForClient($clientId)) { return; }
    /** @var ClientAreaHomepageHook $h */
    $h = ServiceContainer::resolve(ClientAreaHomepageHook::class);
    $h->handle($homePagePanels);
});

// ─── AfterCronJob — DECOMMISSIONED (Phase 15) ────────────────────────
//
// REMOVED by management mandate: the module's background jobs must NOT
// attach to the native WHMCS cron. The scheduler (CronScheduler::runDue())
// is now driven exclusively by the standalone dispatcher at the module
// root — `cron.php` — registered directly as a cPanel cron job:
//
//     */5 * * * *  /usr/local/bin/php /home/<user>/public_html/modules/addons/loyaltySystem/cron.php
//
// The scheduling intelligence is unchanged — runDue() still reads each
// job's configurable interval and the mod_loyalty_cron_runs history to
// decide what is due. Only the TRIGGER moved (WHMCS hook → cPanel CLI).
//
// Re-registering this hook would double-fire the jobs. The per-job
// MySQL locks in CronScheduler would absorb the overlap, but leaving
// it active contradicts the mandate, so it stays removed.
//
// This comment is preserved so the design history is traceable.

// ─── Phase 9.13 — Instant tier re-eval on credit changes ─────────────
// Closes the cron-latency exploit: a client could otherwise add funds,
// wait for the daily cron to promote them, then withdraw immediately
// and keep the tier for up to TIER_RECHECK_HOURS (≈24h). These hooks
// fire `TierEngine::evaluateClient()` inline with every credit change,
// reading live `tblclients.credit` so promotion AND demotion happen in
// the same request. evaluateClient() does NOT consult next_evaluation_at
// (that gate is internal to the cron's batch query) — direct calls are
// strictly instant.
//
// Priority 50 so we run AFTER the priority-1 earn/refund handlers
// already in this file. That way the wallet column reflects the
// post-payment state when we read it.
// Phase 11.2 — Gated. Instant tier re-eval must NOT fire for clients
// outside the rollout scope — they'd get tier assignments / downgrade
// warnings even though no UI exposes the tier to them. Skip cleanly.
$lsInstantTierEval = function ($vars, $trigger) use ($lsGateForClient) {
    $clientId = 0;
    if (!empty($vars['userid']))   { $clientId = (int) $vars['userid']; }
    elseif (!empty($vars['clientid'])) { $clientId = (int) $vars['clientid']; }
    elseif (!empty($vars['invoiceid'])) {
        // InvoicePaid / InvoiceRefunded carry invoiceid, not userid.
        try {
            $row = \WHMCS\Database\Capsule::table('tblinvoices')
                ->where('id', (int) $vars['invoiceid'])
                ->first(['userid']);
            if ($row) { $clientId = (int) $row->userid; }
        } catch (\Throwable $e) { /* fall through */ }
    }
    if ($clientId <= 0) { return; }
    if (!$lsGateForClient($clientId)) { return; }
    try {
        /** @var TierEvaluationHook $h */
        $h = ServiceContainer::resolve(TierEvaluationHook::class);
        $h->handle($clientId, $trigger);
    } catch (\Throwable $e) {
        // Hook resolution itself failed — swallow. Tier eval must
        // never break the upstream WHMCS payment/refund/credit flow.
    }
};

// AddCredit — fires when funds are added to the wallet (client Add Funds
// flow, admin manual credit add, or auto-credit from a refund).
// Vars: userid, amount, description, relid (varies by WHMCS version).
add_hook('AddCredit', 50, function ($vars) use ($lsInstantTierEval) {
    $lsInstantTierEval((array) $vars, 'AddCredit');
});

// UpdateClientCredit — fires on direct admin edit of tblclients.credit
// via the WHMCS client profile. Not all WHMCS versions emit this; the
// registration is harmless when WHMCS doesn't dispatch it.
add_hook('UpdateClientCredit', 50, function ($vars) use ($lsInstantTierEval) {
    $lsInstantTierEval((array) $vars, 'UpdateClientCredit');
});

// InvoicePaid — even when paid via card/bank, this can shift the wallet
// (refunds applied as credit, surplus payments → balance, etc.). Also
// covers the addfunds-invoice path on installs that don't emit AddCredit
// for it. Priority 50 so it runs AFTER the priority-1 earn handler.
add_hook('InvoicePaid', 50, function ($vars) use ($lsInstantTierEval) {
    $lsInstantTierEval((array) $vars, 'InvoicePaid');
});

// InvoiceRefunded — refunds may credit the wallet (Refund to Credit
// Balance flow). Priority 50, runs after the priority-1 restore handler.
add_hook('InvoiceRefunded', 50, function ($vars) use ($lsInstantTierEval) {
    $lsInstantTierEval((array) $vars, 'InvoiceRefunded');
});

// InvoiceCancelled — same rationale: cancelling an addfunds invoice
// reverses the credit. Symmetric coverage for the InvoiceRefunded path.
add_hook('InvoiceCancelled', 50, function ($vars) use ($lsInstantTierEval) {
    $lsInstantTierEval((array) $vars, 'InvoiceCancelled');
});

// ─── ShoppingCartValidateCheckout (Phase 8 — strict client lock) ────
// When a cart carries a {clientId}-XXXXXX promo code that belongs to a
// different client, return a validation error so checkout is blocked.
// Pure no-op on any failure (returns []) — never breaks checkout for
// our internal bug.
// Phase 11.2 — Gated. If the checkout client is out of scope, our
// loyalty-code validation must NOT run — a non-loyalty client trying
// to use any code shouldn't be blocked by a loyalty-specific rule.
add_hook('ShoppingCartValidateCheckout', 1, function () use ($lsGateForClient) {
    $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
    if (!$lsGateForClient($clientId)) { return []; }
    try {
        /** @var ShoppingCartValidatePromotionHook $h */
        $h = ServiceContainer::resolve(ShoppingCartValidatePromotionHook::class);
        return $h->handle();
    } catch (\Throwable $e) {
        return [];
    }
});

// ─── AdminAreaClientSummaryActionLinks ───────────────────────────────
// Injects a "Loyalty Credits" link into the "Other Actions" sidebar on
// the WHMCS admin client-summary page. Visibility is gated by the
// MANAGE_CLIENT_LOYALTY_POPUP scope: admins without the scope see nothing.
// No RolloutGate here — admin tools are always accessible regardless of
// whether the client is in the active rollout scope.
add_hook('AdminAreaClientSummaryActionLinks', 1, function ($vars) {
    try {
        /** @var \LoyaltySystem\Hooks\AdminClientSummaryHook $h */
        $h = ServiceContainer::resolve(\LoyaltySystem\Hooks\AdminClientSummaryHook::class);
        return $h->handle((array) $vars);
    } catch (\Throwable $e) {
        return [];
    }
});

// ─── Phase 11.6 — Custom Menu Alias ─────────────────────────────────
//
// REMOVED in the Phase 11.6 post-release fix.
//
// The original implementation tried to walk the WHMCS Addons dropdown
// via this hook and call setLabel() on the matched Item. That approach
// was inherently broken: WHMCS renders the Addons dropdown straight
// from each activated addon's _config()['name'] and does NOT consult
// per-addon Menu Item mutations applied here.
//
// The alias is now delivered correctly by reading it inside
// loyaltySystem_config() and returning it as the 'name' field. See
// the docblock on that function for the full rationale.
//
// This comment block is preserved so the design history is traceable.
