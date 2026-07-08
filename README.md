# Loyalty System — Enterprise Loyalty & Rewards for WHMCS

**Version 1.25.0** · WHMCS Addon Module · PHP 7.2+ · Production-ready

---

An advanced, self-contained loyalty and rewards system for WHMCS designed for production deployment at scale. Built around a FIFO point ledger with strict anti-double-dip enforcement, multi-tier VIP membership, tier-driven earn rate matrices across product groups, customer-built transferable gift coupons, multi-channel notifications, a staged rollout gatekeeper for production safety, unified marketing segmentation tools, custom RBAC module roles, and a unified audit log with retention pruning.

The module is designed to extend WHMCS — never modify it. Zero changes to WHMCS core, zero composer runtime dependencies, zero hard foreign keys to WHMCS tables. Every customer-visible feature is gated behind a master rollout switch so the module can be deployed dormant and ramped to general availability on the operator's timeline.

---

## Table of Contents

- [Highlights](#highlights)
- [Key Features](#key-features)
- [Installation & Deployment](#installation--deployment)
- [Staged Rollout Strategy (Recommended)](#staged-rollout-strategy-recommended)
- [Configuration Overview](#configuration-overview)
- [Architecture & Safety Highlights](#architecture--safety-highlights)
- [Database Footprint](#database-footprint)
- [Audit Logging & Forensic Visibility](#audit-logging--forensic-visibility)
- [Cron Jobs](#cron-jobs)
- [Known Scope Boundaries](#known-scope-boundaries)
- [Support & Contact](#support--contact)

---

## Highlights

- **Tiered VIP membership** with per-tier earn-rate overrides, configurable thresholds, evaluation windows, and an optional wallet-balance shortcut for instant qualification.
- **FIFO point ledger** with bucket-level expiration, oldest-first consumption, and atomic anti-double-dip enforcement at the database level.
- **Earn-on-real-economic-purpose model** — points are awarded when an invoice satisfies a real purchase, regardless of payment method (gateway, native WHMCS credit, or auto-pay module). Add-funds deposits are excluded so the deposit-then-spend abuse vector is closed.
- **Customer-built transferable gift coupons** — clients can convert loyalty credit into single-use WHMCS-native promotion codes constrained to admin-defined eligible products. These codes are not client-locked and can be gifted to friends or colleagues.
- **Automated earn-rate matrix** — define percentage earn rates per (product group × tier) combination. Clients earn varying loyalty credit percentages based on what they bought, their tier, and whether it was a new purchase or renewal.
- **WHMCS Wallet Conversion** — admins can safely and atomically convert native WHMCS AddFunds balance directly into Loyalty Credit via the admin panel.
- **Marketing Segmentation Engine** — generate dynamic exports of clients based on complex tier, active services, and credit balance filters, with support for Saved Segments to instantly recall your audience queries.
- **Custom RBAC Roles** — assign granular scopes via a Custom Module Roles engine with a clean, unbloated JSON v2 database footprint.
- **Production rollout gatekeeper** — a master rollout switch with four modes (`disabled` / `specific_clients` / `client_groups` / `global`) so the module can be deployed dormant and ramped at the operator's pace.
- **Unified audit log** — every state transition, completed I/O event, and exception lands in a single indexed table with a controlled vocabulary of event types, JSON context, severity classification, and a dedicated admin viewer page with filtering, search, and CSV export.
- **Automatic retention pruning** with chunked deletion, four programmatic safeguards against cross-table accidents, and admin-configurable retention window.
- **Multi-channel notifications** — email (via WHMCS native templates) and SMS (with three pluggable drivers including a generic URL driver for any provider). Per-event toggles with dedup safeguards.
- **Bilingual** — full English and Persian (Farsi) admin and client UI.
- **Theme-agnostic client area** — works on Lagom 2, Six, Twenty-One, and any theme implementing standard WHMCS panel hooks.

---

## Key Features

### Tier Engine

- Admin-defined tier ladder with USD-denominated thresholds (converted to client currency at evaluation time via cached USD rate).
- Per-tier **earn-rate override** — Gold customers can earn at a different percentage than the global default. Setting a tier's override to `0.0000` explicitly blocks earn for that tier (probationary tier pattern).
- Two qualification paths per tier: **spend within evaluation window** OR **wallet balance shortcut** (when enabled per-tier).
- Downgrade-risk early warning — clients about to lose their tier receive a configurable-lead-time notification with path-specific recommendations.
- Instant tier re-evaluation on credit-balance changes (Phase 9.13) — closes the cron-latency exploit window where a client could add funds, get promoted, then withdraw.
- Persisted qualifying-method per assignment so the dashboard can show "you qualified by purchases" vs "by wallet credit" accurately.

### Credit Ledger

- Every credit movement is a single row in `mod_loyalty_transactions` — earn buckets carry positive `remaining_amount` that drains as the customer spends.
- FIFO consumption — oldest-expiring buckets drain first. Refunds reverse exactly the buckets that were drained, via the `mod_loyalty_consumptions` join table.
- Atomic apply path with row-locked `tblinvoices` and `FOR UPDATE` semantics on the buckets.
- Strict anti-double-dip — a single `UNIQUE(invoice_id)` constraint on `mod_loyalty_invoice_usage` plus an `earn_blocked` flag guarantees no invoice can both earn AND spend.
- **Iterative Credit Application** — clients can apply credit to an invoice multiple times safely, with gateway minimum protection preventing un-payable micro-balances from being generated.
- Native settlement — when loyalty credit fully covers an invoice, the module settles via `localAPI('AddInvoicePayment')` so WHMCS-native provisioning fires unchanged.

### Earn Rules

- Global default earn rate plus per-tier override.
- Earnable basis is computed from the invoice's economic purpose (`invoice.total − addfunds_line_items`), not from the payment channel — so native WHMCS credit applications and third-party auto-pay modules earn correctly, while add-funds deposits do not.
- Configurable bucket lifetime in days (or set to never expire).
- Audit row for every earn event includes the full decision trace: basis, rate, rate source (tier override vs global), tier id.

### Transferable Gift Coupons (Customer-Built)

- Clients convert loyalty credit into single-use WHMCS-native promotion codes.
- Codes are scoped to admin-defined eligible product IDs.
- Fully transferable — any logged-in client can redeem the code (gift card behavior).
- Code status lifecycle: `active` → `used` (on invoice payment, via `LoyaltyCodeUsedHook`) / `expired` (via cron sweep past valid-until date) / `revoked` (admin or cron action).

### Earn Rate Matrix

- Admin-defined matrix of (product group × tier) → (new-order earn %, renewal earn %).
- Replaces global default earn rates with precision targeting.
- Automatically computes basis points correctly using native WHMCS hooks.

### Rollout Gatekeeper (Phase 11.2)

- **Disabled** — module dormant for every client. Default for fresh installs.
- **Specific Clients** — only listed WHMCS client IDs see loyalty features.
- **Client Groups** — only members of selected WHMCS Client Groups see loyalty features. Membership managed via the WHMCS-native Client Groups UI.
- **Global** — every client sees loyalty features. General availability.
- Single `RolloutGate` service is the source of truth — every UI hook, business hook, cron iterator, and client-area controller asks one question before doing any work.
- Per-request memoization keeps cost at one hash lookup after the first call.
- Fresh installs default to `disabled`; existing installs upgrading into Phase 11.2 are auto-detected and seeded as `global` to preserve their current behaviour.

### Unified Audit Log (Phase 11.3)

- Single indexed table — every state transition, completed I/O event, and exception lands here.
- 20+ event types in a controlled vocabulary (`credit.earned`, `tier.promoted`, `notification.sms_sent`, `cron.job_completed`, `exception.unhandled`, etc.).
- Master switch + retention window — admin can enable/disable logging entirely or set retention from 7 to 3,650 days.
- Dedicated **Audit Log** admin page with filtering by client, event type, severity, date range, full-text search, per-row JSON context expansion, and streaming CSV export.
- Daily chunked-delete retention sweep (500 rows per batch, 50ms sleep, 100k-row-per-tick hard cap) so the prune never locks the table under load.

### Multi-Channel Notifications

- Email via WHMCS-native email templates (created idempotently on install).
- SMS via three pluggable drivers:
  - Generic HTTP driver (POST/GET with payload template + JSON headers).
  - Generic URL driver — placeholder-based URL templating with username/password/apikey credentials.
  - Log driver (fallback for development).
- Per-event toggles (`tier_promoted`, `downgrade_warning`, `expiring_soon`, `discount_code_issued`) on top of the channel master switches.
- Dedup via payload-hash join key in `mod_loyalty_notifications_log` so the same warning never fires twice.

---

## Installation & Deployment

### Requirements

- WHMCS 8.0+ (tested across the 8.x line and verified compatible with Lagom 2, Six, and Twenty-One themes).
- PHP 7.2 or higher.
- MySQL 5.7+ / MariaDB 10.2+ (for JSON column support in the audit log).
- Write access to `/path/to/whmcs/modules/addons/` during install.

### Step 1 — File Placement

Place the entire `loyaltySystem/` folder inside your WHMCS addon modules directory:

```
/path/to/whmcs/modules/addons/loyaltySystem/
```

The folder name **must** be exactly `loyaltySystem` (camelCase) — this matches the WHMCS function-naming contract and the registered module slug.

After placement, your structure should look like:

```
modules/addons/loyaltySystem/
├── loyaltySystem.php
├── hooks.php
├── README.md
├── CHANGELOG.md
├── database/
│   └── migrations/
├── src/
├── resources/
├── lang/
└── storage/
```

### Step 2 — Take a Database Backup

Standard practice before activating any new addon module. The Loyalty System does not pose a known data-corruption risk to WHMCS core tables (see the [pre-production audit](CHANGELOG.md#pre-production-audit-sign-off) in CHANGELOG), but a fresh backup is the correct safety net for any production change.

### Step 3 — Activate via WHMCS Admin

1. Navigate to **System Settings → Addon Modules** (or **Setup → Addon Modules** on older WHMCS versions).
2. Locate **Loyalty System** in the list.
3. Click **Activate**.
4. On the configuration page that follows, leave **Custom Menu Alias** empty for now (you can customize the staff-side label later).
5. Assign access roles as appropriate for your staff team.
6. Click **Save Changes**.

The activator runs the full migration suite (creates 16 tables: `mod_loyalty_settings`, `mod_loyalty_tiers`, `mod_loyalty_transactions`, etc.), seeds default settings, idempotently installs email templates, and backfills lowest-tier assignments for existing clients if any active tiers are configured.

The activation summary banner confirms the rollout state:

```
Loyalty System installed. Applied: 20, Skipped: 0, Failed: 0 |
Rollout: DISABLED — module dormant for every client.
Open Settings → Rollout to manage staging.
```

### Step 4 — Verify the Dormant State

Before exposing the module to any customer, verify that nothing is leaking:

1. Open the admin Loyalty addon page. Every admin page should load correctly (Dashboard, Tiers, Product Groups, Manage Credit, Discount Codes, Reports, Audit Log, Settings).
2. Open the **Audit Log** page. It should render empty (or show only install-time events from the activator).
3. Log into the client area as a real customer. There should be **zero loyalty UI** visible — no navbar pill, no dashboard widget, no invoice sidebar panel. Direct navigation to `index.php?m=loyaltySystem` should redirect to `clientarea.php`.

If all three checks pass, the module is correctly dormant and you can proceed to the staged rollout.

---

## Staged Rollout Strategy (Recommended)

The Phase 11.2 rollout gatekeeper exists precisely so you don't have to gamble on day-one general availability. The recommended deployment pattern:

### Stage 1 — Internal Testing (Days 1-2)

1. Go to **Settings → Rollout**.
2. Set mode to **Specific Clients**.
3. Add 2-5 internal test client IDs (your own admin account's WHMCS client id, plus a couple of test customers you control).
4. Save.

Run the following verification:
- Pay a small test invoice from one of the listed accounts. Verify the **Audit Log** shows a `credit.earned` row with the expected basis, rate, and tier id.
- Apply some of that earned credit to a new unpaid invoice. Verify the sidebar, confirmation modal, and validation modal all render correctly. Verify the audit log shows `credit.spent`.
- If you have configured tiers, run **Manage Credit → Force Tier Recalc** and verify the audit log shows `tier.promoted` (or no change) for the test client.

### Stage 2 — Pilot Group (Days 3-10)

1. In WHMCS, create a client group called something like "Loyalty Beta".
2. Move 5-20 real customers (ideally trusted, internal, or volunteer pilots) into that group.
3. Set rollout mode to **Client Groups** and select the Beta group.
4. Save.

Monitor:
- The Audit Log daily — filter by severity `error` to catch anything unexpected.
- The Cron Runs page — verify daily prune, tier recalc, expiration sweep, and notification dispatches complete successfully.
- Customer feedback from the pilot cohort.

### Stage 3 — General Availability (Day 11+)

After the pilot week passes uneventfully, change the rollout mode to **Global**. The module is now active for every client.

The banner on **Settings → Rollout** will change to an amber-accented "active for all clients" indicator so the GA state is unmistakable from any admin page.

### Rollback Strategy

If anything looks wrong at any stage, set rollout mode back to **Disabled**. The module instantly stops exposing any UI, hooks return their no-op contract values, and the cron master dispatcher short-circuits. All ledger data is preserved.

This is a single-click, sub-second kill switch by design.

---

## Configuration Overview

All runtime configuration lives in **Admin → Loyalty System → Settings**. The settings page is organized into the following tabs:

| Tab | Purpose |
|-----|---------|
| **Rollout** | Master rollout mode (Disabled / Specific Clients / Client Groups / Global) plus scope inputs. First tab — admins land here after activation. |
| **General** | Base currency, admin language, unit name suffix (e.g. "Credit" / "Toman"), USD rate cache TTL, navbar pill toggle, product-group-discount master switch. |
| **Earn Rules** | Global earn rate, point lifetime (days), points-never-expire override, refund grace period. |
| **Discount Codes** | Min code amount, code lifetime days, eligible product IDs (multi-select). |
| **Tier Evaluation** | Tier recheck interval (hours), expiration sweep interval, downgrade warning lead time, expiring-soon warning days. |
| **Notifications** | Email/SMS channel master switches + per-event toggles for tier-promoted, downgrade-warning, expiring-soon, discount-code-issued. |
| **SMS Gateway** | Generic HTTP driver + Generic URL driver configuration. |
| **Logging** | Audit log master switch + retention days (7-3650). Cross-link to the dedicated Audit Log viewer page. |

---

## Architecture & Safety Highlights

### Frozen Architecture Policy

Across every phase since launch, the module has adhered to a strict **additive-only** evolution policy:

- New columns are added as nullable (existing readers ignore them).
- New config keys are seeded with safe defaults (existing installs see no behavior change).
- New service-class constructor parameters are added as **nullable last parameters** (no breaking changes for any existing caller).
- Public method signatures are extended via optional parameters with documented defaults, never replaced.
- Removed UI elements are forward-compatible (taking markup away never breaks downstream customizations).

This policy is documented per-phase in [CHANGELOG.md](CHANGELOG.md). Every phase entry includes a **"Frozen architecture compliance"** subsection enumerating exactly what changed and why each change was non-breaking.

### No-Touch Policy on WHMCS Core Tables

The module touches WHMCS core tables in exactly five well-scoped, well-understood patterns. Every write is row-targeted by primary key:

| Operation | Table | Pattern | Frequency |
|-----------|-------|---------|-----------|
| Insert/Update negative line item | `tblinvoiceitems` | INSERT (or UPDATE on iterative apply) | Per loyalty apply |
| Recompute invoice totals after apply | `tblinvoices` | UPDATE WHERE id = ? | Per loyalty apply |
| Native settlement via AddInvoicePayment | `tblaccounts` | Single INSERT (via `localAPI`) | Per fully-covered apply |
| Settlement fallback path | `tblinvoices`, `tblaccounts` | UPDATE/INSERT WHERE id = ? | Rare fallback |
| Issue discount coupon | `tblpromotions` | Single INSERT, later DELETE only on our own promo row | Per coupon issue/revoke |

All other database access is **read-only** SELECT or `value()` lookups. The module's own ledger lives entirely in `mod_loyalty_*` namespace tables.

There are **no foreign-key constraints** between our tables and WHMCS core tables (deliberate soft-reference pattern matching every well-behaved WHMCS addon). If WHMCS deletes a client, orphaned `mod_loyalty_client_tiers` rows are swept by the next `recalcAllActiveClients` cron run — no cascading-delete confusion, no surprise data loss in WHMCS core.

### Audit Log Prune — Structurally Isolated

The Phase 11.3 audit log retention sweep enforces **four programmatic safeguards** that make it structurally impossible to delete from any table other than `mod_loyalty_audit_logs`:

1. **Compile-time `const TARGET_TABLE`** — not a parameter, not a config value.
2. **`assertTargetTableSafe()`** runs before every batch — string-literal match, `mod_loyalty_` prefix check, and `information_schema.TABLES` existence verification.
3. **No dynamic table name in the DELETE query** — the query builder receives the constant directly.
4. **Retention input clamped twice** — admin form bounds [7, 3650] on submit; the job re-clamps on every run to guard against hand-edited settings rows.

Any safeguard failure throws `\RuntimeException` and the scheduler marks the job failed. No DELETE runs.

### Forensic Visibility from Day One

The Phase 11.3 audit log gives operators full reconstruction capability for any customer interaction or system event:

- 20+ event types in a controlled vocabulary.
- Severity classification (info / warning / error) for filter-by-priority debug workflows.
- Sub-millisecond writes (single INSERT, indexed table, no transaction wrap).
- Master switch short-circuits all writes at line 1 of `record()` when disabled — zero DB I/O cost.
- Failure semantics: a failed audit write is silently swallowed and never propagates to business logic. A broken audit log is a degraded state; a broken payment would be a refund-worthy bug.

### Fail-Closed Hook Layer

Every hook the module registers follows the same defensive contract:

- Rollout gate check at the FIRST line — out-of-scope clients return the WHMCS no-op contract value (`''`, `null`, `[]`).
- Inner work wrapped in `try { ... } catch (\Throwable $e) { audit + swallow }`.
- Module exceptions never propagate to WHMCS. A loyalty failure never blocks a payment, cart checkout, or cron tick.

---

## Database Footprint

The module creates **16 tables**, all in the `mod_loyalty_*` namespace:

| Table | Purpose |
|-------|---------|
| `mod_loyalty_migrations` | Migration tracker. |
| `mod_loyalty_settings` | Key-value config store (~40 keys at v1.18.5). |
| `mod_loyalty_tiers` | Tier definitions with per-tier earn-rate override. |
| `mod_loyalty_client_tiers` | Current tier assignment per WHMCS client. |
| `mod_loyalty_tier_history` | Append-only history of tier transitions. |
| `mod_loyalty_product_groups` | Loyalty-specific product groupings. |
| `mod_loyalty_product_group_items` | Many-to-many: WHMCS products → loyalty groups. |
| `mod_loyalty_product_group_tier_discounts` | (Product group × tier) earn rate matrix. |
| `mod_loyalty_transactions` | FIFO ledger — every credit movement. |
| `mod_loyalty_consumptions` | Bucket-to-spend links for FIFO refund accuracy. |
| `mod_loyalty_invoice_usage` | Per-invoice apply audit + anti-double-dip flag. |
| `mod_loyalty_discount_codes` | Customer-built coupon registry. |
| `mod_loyalty_notifications_log` | Email/SMS dedup log. |
| `mod_loyalty_cron_runs` | Per-run cron job history. |
| `mod_loyalty_invoice_discount_applications` | (Deprecated in Phase 14) Legacy discount audit. |
| `mod_loyalty_audit_logs` | Unified Phase 11.3 audit log. |

Estimated steady-state footprint at default 90-day audit-log retention on a medium WHMCS install (~5k active clients, ~20k invoices/month): **~10 MB**.

---

## Audit Logging & Forensic Visibility

The Audit Log page (admin sidebar → **Audit Log**) provides:

- **Filtering:** Client ID, event type (grouped by domain), severity, date range, full-text search across message and context.
- **Per-row expansion:** click any row to see the full JSON context with pretty-printing.
- **CSV export:** streamed in 1000-row chunks so a 100k-row export never builds the whole file in PHP memory. UTF-8 BOM for Excel compatibility.
- **URL state:** every filter combination is reflected in query params so a debug link is shareable verbatim with the engineering channel.

Recommended for incident debugging: filter by severity `error`, set date range to "today", scan for unexpected entries.

---

## Cron Jobs

The module wires into WHMCS's `AfterCronJob` hook. Six scheduled jobs run on independent intervals via the internal scheduler:

| Job | Default Interval | Purpose |
|-----|------------------|---------|
| **Tier Recalculation** | 24 hours | Re-evaluates client tiers based on recent spend + wallet. |
| **Expiration Sweep** | 6 hours | Expires loyalty buckets past their `expires_at` date. |
| **Downgrade Warning** | 24 hours | Identifies at-risk clients and dispatches warnings. |
| **Expiring-Soon Notification** | 24 hours | Notifies clients of credit expiring within the warning window. |
| **Discount Code Cleanup** | 24 hours | Marks active codes whose validity has passed as expired. |
| **Audit Log Prune** | 24 hours | Chunked-deletes audit rows past the retention window. |

Cron run history is visible at **Admin → Loyalty System → Dashboard** (each job shows last-run status + affected count).

---

## Known Scope Boundaries

For complete transparency, two items were deliberately deferred during development and remain out of scope as of v1.18.5:

- **Phase 11.4 — Point-Value Decoupling.** The module operates with an implicit `1 point = 1 currency unit` assumption. The dashboard, sidebar, navbar, and modal copy display balances with the admin-configured unit suffix (e.g. "Credit" / "Toman"). Future versions may decouple points from currency units.
- **Refund-Reverses-Earn.** When a paid invoice is later refunded or cancelled, the points earned at payment time remain in the customer's balance. The existing `InvoiceCancelledHook` reverts only loyalty credit that was **spent** on the invoice, not points **earned** from it. Operators with high refund frequencies should be aware.

Both items are tracked in [CHANGELOG.md](CHANGELOG.md) under the post-Phase-11.6 audit section.

---

## Support & Contact

**Author:** SP Dev Team
**Module Version:** 1.25.0
**WHMCS Compatibility:** 8.0+

For internal support, architecture questions, or production incidents, refer to the comprehensive [CHANGELOG.md](CHANGELOG.md) which documents every phase, every architectural decision, every verification path, and every frozen-architecture-compliance note across the module's development history.

---

*This module was developed across multiple architectural phases with explicit attention to production safety, observability, and the no-touch policy on WHMCS core tables. The final pre-production audit at the end of Phase 11.6 verified production readiness conditional on the staged rollout plan documented above.*
