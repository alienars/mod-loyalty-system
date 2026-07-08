---
name: version-management
description: >-
  Manage application versions as structured, traceable, immutable checkpoints.
  Load this whenever the user wants to change / bump / release a version
  ("set the version to 1.1.1", "release a patch", "cut a minor"), asks "what
  changed in version X", "compare version A and B", or "what's different between
  releases"; records that "this feature worked in version X" or marks a known
  issue; investigates a regression by version ("it broke after 1.1.0"); or asks
  to "roll back / restore / revert to version X". Enforces semantic-versioning
  decisions with written justification, keeps the version number consistent
  across the whole project (root VERSION file, frontend package.json, backend
  config, /api/version, footer), maintains a complete history + per-version
  change summary + audit ledger, and performs a SAFE, history-preserving
  rollback for this baked-frontend / live-backend / migration-backed stack.
  Backed by a deterministic Node helper so a version change can never
  half-apply. Built on git annotated tags so every checkpoint is immutable.
---

# Version Management — versions as immutable, restorable checkpoints

Every version is a **stable checkpoint**: an annotated git tag `v<semver>`, a
human change summary in `CHANGELOG.md`, and a machine-readable audit record in
`.versions/<semver>.json`. Together they let you bump correctly, see exactly
what changed between any two versions, prove a feature worked at a point in
time, investigate regressions, and roll back safely without losing history.

**The split:** *you* (this skill) own the judgment — classifying a change as
major/minor/patch, deciding what's safe to roll back, gating DB/rebuild steps.
The bundled **`scripts/version.mjs`** owns the mechanics — writing every version
location, the manifest, and the CHANGELOG in one atomic pass, then committing
and tagging. Never hand-edit version numbers; a partial bump (e.g. forgetting
`package-lock.json`'s second `version` field) silently breaks consistency.

Run the helper from the repo root:

```
node .claude/skills/version-management/scripts/version.mjs <command>
```

This skill complements [`/project-governance`](../project-governance/SKILL.md)
(phases/freeze — a version often marks a phase freeze),
[`/definition-of-done`](../definition-of-done/SKILL.md) (verify before you cut a
release), and [`/mailcow-integration`](../mailcow-integration/SKILL.md)
(multi-instance forward-compat shapes the semver of schema changes).

---

## 0. Mental model — stack realities that drive everything

This is a Laravel `src/` + Next.js `frontend/` monorepo. A "version" spans both,
but **restoring** them differs:

- **`src/` (backend) is bind-mounted → live.** Restoring `src/` takes effect on
  the next request; only `php artisan config:clear/cache:clear` (and
  `composer install` if the lock changed) is needed.
- **`frontend/` is baked into its Docker image at build time** (`COPY . . →
  npm run build`). Restoring `frontend/` code has **zero runtime effect** until
  `docker compose build frontend && docker compose up -d frontend`. Any frontend
  rollback REQUIRES a rebuild — treat it as mandatory, not optional.
- **MySQL migrations are forward + batch-reversible.** Laravel rolls back by
  *batch* (`migrate:rollback`), not to a target file, and `down()` may drop
  data. Never blind-run it.
- **Never roll back: `.env` (gitignored secrets), `docker/ssl/` (admin-driven
  TLS state), `docker/mysql-data/` (live DB), `.claude/`, `CHANGELOG.md`,
  `.versions/`.** These are state/audit, not release code.

---

## 1. The version-locations manifest

A version number lives in these places; a bump keeps **all** of them identical.
The helper is the source of truth for this list (`LOCATIONS` in `version.mjs`):

| path | what |
|---|---|
| `VERSION` | canonical single source of truth (bare semver) |
| `frontend/package.json` | `$.version` |
| `frontend/package-lock.json` | `$.version` **and** `$.packages[''].version` (two fields) |
| `src/config/app.php` | `'version' => env('APP_VERSION', '<semver>')` |
| `src/.env.example` | `APP_VERSION=<semver>` (template; never touch `src/.env`) |

Surfaced at runtime (not version *sources*, but consumers): `GET /api/version`
→ `{ version, service }` (backend truth-probe), and the product footer
(`AppFooter`, fetches `/api/version`). When you add a *new* place that needs the
version, add it to `LOCATIONS` so it stays consistent.

Check consistency at any time:

```
node .claude/skills/version-management/scripts/version.mjs verify
```

---

## 2. Bump a version

When the user says "change the version from X to Y", "release", "bump", "cut a
patch/minor/major":

1. **Classify + justify** the change (see §6). State the bump type and the
   diff-based reason; let the user override. The justification becomes the
   commit/tag message and the manifest `rationale`.
2. **Write the change summary first.** Add human bullets under `## [Unreleased]`
   in `CHANGELOG.md` (Added/Changed/Fixed/Removed). The helper promotes them
   into the new version section.
3. **Gate on a dirty tree** (see §11). A tag must point at a commit that
   *contains* the bumped files — so the bump commits. If there's unrelated
   pending work, STOP and ask how to handle it; never fold it silently into a
   release commit.
4. **Run the bump** (atomic: writes all locations + manifest + promotes
   CHANGELOG, then commits + tags):

```
node .claude/skills/version-management/scripts/version.mjs bump <patch|minor|major|X.Y.Z> \
  --rationale "<one-sentence why>" --commit --tag
```

5. **Confirm** with `verify` (it should now show the tag, manifest, and
   CHANGELOG section all present).
6. **Push only when the user asks** — `git push && git push --tags`. Tags and
   commits are local until then.

The helper is **idempotent**: re-running at the same version with the tag
already present is a no-op; it refuses to move an existing tag without
`--force-retag`.

---

## 3. Checkpoints = annotated git tags

Each version is an **annotated** tag `v<semver>` (`git tag -a`, carrying the
rationale). Annotated (not lightweight) so the checkpoint records *why* and is
inspectable:

```
git tag -n9 v1.1.0          # rationale
git show v1.1.0             # full commit + tagged tree
```

The tag is the **authoritative checkpoint** used for diffs and restores. The
`v*` namespace is disjoint from `/project-governance`'s `phase-*` tags — keep it
that way (don't create `v`-prefixed phase tags).

---

## 4. History & audit stores — two non-overlapping files

- **`CHANGELOG.md`** (Keep a Changelog) — the **human** narrative. One
  `## [x.y.z] - DATE` section per version with prose bullets. Owns the *what*.
- **`.versions/<semver>.json`** — the **machine** audit record + living ledger:
  `bumpType`, `rationale`, `previousVersion`, `tag`, `commitSha`, `date`,
  `filesBumped`, `latestMigration`, `migrationCount`, `changelogRef`,
  `verifiedFeatures[]`, `knownIssues[]`, `rollbackAudit[]`. Owns the *metadata +
  verification + rollback audit*.

**Single-writer rule:** a bump writes both at once. CHANGELOG holds the prose;
the manifest *links* to it (`changelogRef`) and does not duplicate the bullets.
`verifiedFeatures`/`rollbackAudit` are appended *after* the tag (the tag is
immutable code; the manifest is a living ledger keyed by version — querying it
reads the current file on `main`, not the file as it was at tag time).

---

## 5. "What changed?" / "Compare A and B"

Always **fuse three layers** so intent is validated against ground truth (a
CHANGELOG can lie; a diff cannot):

```
node .claude/skills/version-management/scripts/version.mjs compare 1.1.0 1.1.2
```

This prints: `git diff --stat` (code truth) + migration delta (schema-relevant
new files) + each version's ledger. Then **read the CHANGELOG sections** for the
prose and present the merged answer.

- **"What changed in 1.1.1?"** → CHANGELOG §1.1.1 as the body, validated against
  `git diff v1.1.0..v1.1.1 --stat`; flag any files the diff shows that the
  CHANGELOG omits.
- **"Compare 1.1.0 and 1.1.2"** → the fused `compare` output + a diff of the two
  manifests' `verifiedFeatures`/`knownIssues`.

If a version predates checkpointing (no tag, no recorded `commitSha`), say so —
never fabricate a diff against a missing ref.

---

## 6. Semver decision rules

Inspect `git diff <lastTag>..HEAD` + the user's description, then classify:

- **MAJOR** — breaking contract: a removed/renamed route or changed
  request/response shape in `src/routes/api.php`; a backward-incompatible DB
  change (drop/rename a column, add a non-nullable column without default); an
  auth/session contract change.
- **MINOR** — additive, backward-compatible: a new endpoint, feature, or UI; an
  additive migration (nullable column, new table). *Multi-instance schema
  additions (see `/mailcow-integration`) are MINOR, never a silent breaking
  change.*
- **PATCH** — bug fix only: no new route, no schema change, no new feature.

**0.x boundary:** the project starts at `0.1.0`. When bumping *from* `0.x`,
**ask** whether this is the `1.0.0` stable cut (under strict semver, `0.x` treats
minor as the breaking slot). Once at `1.x`, apply the standard rules. Always
state the classification + justification and allow an override.

---

## 7. Known-good ledger — "this worked in version X"

When the user confirms a feature worked (or names a regression) at a version,
record it so regression hunts have anchors:

```
# worked correctly
node .claude/skills/version-management/scripts/version.mjs record-feature 1.1.0 "move-to-folder picker" good
# known broken
node .claude/skills/version-management/scripts/version.mjs record-feature 1.1.2 "move-to-folder picker" bad
```

This appends to `verifiedFeatures[]` / `knownIssues[]` in
`.versions/<version>.json`. Commit the ledger change (it's a normal commit on
top of the tag). Querying later reads the current manifest.

---

## 8. Regression investigation

"Feature X worked in 1.1.0 but is broken now":

1. Find the last known-good in the ledger (`verifiedFeatures`) and the first
   bad (`knownIssues` or user report).
2. Walk versions forward, scoping each diff to the suspect area:
   `node …/version.mjs compare 1.1.0 1.1.1`, then `1.1.1 → 1.1.2`, etc.,
   reading the migration delta + `knownIssues` at each step.
3. Bisect at file scope: `git log -p v1.1.0..v1.1.2 -- <feature paths>` to find
   the exact commit. The per-version checkpoints turn "when did it break" into a
   bounded, file-scoped search instead of a blind hunt.

---

## 9. Rollback — safe, history-preserving

"Roll back / restore to version X." The strategy is a **forward "Restore vX"
commit on `main`** that makes the tree match the target. **Never** `reset
--hard`, `checkout vX` (detached), force-push, or rewrite history — all destroy
the audit trail the user asked to preserve.

**Steps (the skill drives these; ASK before the 🔴 ones):**

1. **Safety checkpoint (auto):** refuse a dirty tree (commit/stash first), then
   `git tag -a pre-rollback/<ISO-ts>` on current HEAD so nothing is ever lost.
2. **Restore code (forward commit):** `git restore --source=vX -- src frontend
   <other included paths>`, then commit as `revert: restore to vX` on top of all
   history. `main` stays a single linear head.
3. **Exclude from restore:** `CHANGELOG.md`, `.versions/`, `.env`, `docker/ssl/`,
   `docker/mysql-data/`, `.claude/` (preserve audit + secrets + live state).
   Then set the version locations to the target and write a rollback audit entry:

   ```
   node .claude/skills/version-management/scripts/version.mjs set <X.Y.Z> --reason "rollback"
   ```

   Append `{ "type":"rollback", "to":"X.Y.Z", "fromVersion":…, "fromCommit":…,
   "safetyTag":"pre-rollback/…", "restoreCommit":…, "date":…, "dbAction":…,
   "frontendRebuilt":… }` to `rollbackAudit[]` in the relevant
   `.versions/*.json`, plus a `[Unreleased]` note in `CHANGELOG.md`.
4. **🔴 Database — ASK first, never blind-run.** Compute the migration delta
   (`compare`). Default = **leave the DB as-is** (newer additive columns are
   usually backward-compatible with older code). Only on explicit confirmation
   run `php artisan migrate:rollback` step-by-step, warning that `down()` may
   drop data; recommend a `mysqldump` / `docker/mysql-data` snapshot first.
5. **🔴 Frontend rebuild — ASK first, REQUIRED to take effect.** `docker compose
   build frontend && docker compose up -d frontend`. Backend is live, but run
   `php artisan config:clear && php artisan cache:clear` (and `composer install`
   if `composer.lock` changed).
6. **`docker/ssl/` preserved automatically** by the excludes — SSL mode + certs
   survive the rollback; no action needed.
7. **Push only when asked.**

**Confirmation matrix:** safety tag / restore commit / set-version / write-audit
= auto (after showing the plan). DB rollback, DB snapshot, frontend
build+up, push = **ask every time**.

---

## 10. Consistency check

Run `verify` at the start of any compare/rollback and after any bump. It asserts
every location equals `VERSION` and reports whether the tag, manifest, and
CHANGELOG section exist for the current version. **Exit code 1 = drift** — fix
before proceeding (usually `node …/version.mjs set <VERSION>` to re-sync, then
investigate how it drifted).

---

## 11. Edge cases & safety rules

- ❌ **Never hand-edit a version number.** Use `bump`/`set`/`bootstrap` so all
  locations move together.
- **Dirty tree:** bump and rollback both stop and ask (commit / stash / abort).
  Never auto-fold unrelated pending work into a release or restore commit.
- **Partial bump:** the helper validates every locator is present *before*
  writing anything, so a failure can't leave a half-bumped tree. If tagging
  fails after the commit, the files are already consistent — just retry the tag.
- **Re-running a bump** to the same version with the tag present → no-op.
  Refuse to move an existing tag without `--force-retag` (almost never correct).
- **Comparing a pre-checkpoint version** (no tag / no `commitSha`): say it
  predates versioning; offer the earliest available tag. Never fabricate a diff.
- **PowerShell quoting:** the helper writes git messages to a temp file and uses
  `-F`, so multi-line rationales never hit PS 5.1 quoting bugs. If you ever run
  `git tag`/`git commit` by hand for this, do the same (`-F <file>`).
- ❌ **Never** `git push --force`, rewrite history, blind-run `migrate:rollback`,
  or roll back `.env` / `docker/ssl/` / the live DB.

---

## 12. The helper — `scripts/version.mjs`

Pure Node, zero deps, resolves paths from the git root, runs anywhere.

| command | does |
|---|---|
| `current` | print the canonical version |
| `bootstrap <X.Y.Z>` | one-time: adopt current state as the first managed version (VERSION + mirrors + CHANGELOG + manifest) |
| `bump <patch\|minor\|major\|X.Y.Z> [--rationale … --commit --tag]` | atomic: write all locations + promote CHANGELOG + write manifest, then commit + annotated tag |
| `set <X.Y.Z> [--reason …]` | write locations only (rollback / correction; no tag, no CHANGELOG promotion) |
| `verify` | assert all locations agree; report tag/manifest/CHANGELOG; exit 1 on drift |
| `compare <a> <b>` | `git diff --stat` + migration delta + ledgers for two versions |
| `record-feature <version> "<f>" <good\|bad>` | append to the known-good / known-issue ledger |

Flags: `--rationale "..."`, `--commit`, `--tag`, `--force-retag`,
`--allow-downgrade`, `--date YYYY-MM-DD`, `--reason "..."`.
