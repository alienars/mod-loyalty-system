#!/usr/bin/env node
// version.mjs — deterministic engine for the Version Management skill.
//
// The SKILL.md owns the *judgment* (semver classification, rollback safety,
// when to rebuild / touch the DB). This script owns the *mechanics* so a
// version change can never half-apply: it writes every version location, the
// per-version manifest, and the CHANGELOG in one atomic pass, then (optionally)
// commits and creates an annotated git tag.
//
// Pure Node, zero dependencies, cross-platform (Windows + Linux). All paths are
// resolved from the git repo root, so it can be run from anywhere. Git messages
// are passed via a temp file (`-F`) to dodge PowerShell 5.1 quoting entirely.
//
//   node version.mjs current
//   node version.mjs bump <patch|minor|major|X.Y.Z> --rationale "..." [--commit --tag] [--force-retag] [--allow-downgrade]
//   node version.mjs set  <X.Y.Z> [--reason "..."]        # write locations only (used by rollback)
//   node version.mjs verify
//   node version.mjs compare <a> <b>
//   node version.mjs record-feature <version> "<feature>" <good|bad>

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync, rmSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';

// --- repo root + git helpers -------------------------------------------------

function git(args, opts = {}) {
  return execFileSync('git', args, { cwd: ROOT, encoding: 'utf8', ...opts }).trimEnd();
}
function gitQuiet(args) {
  // Returns { ok, out } without throwing — for existence probes.
  try {
    return { ok: true, out: execFileSync('git', args, { cwd: ROOT, encoding: 'utf8' }).trimEnd() };
  } catch (e) {
    return { ok: false, out: (e.stdout || '') + (e.stderr || '') };
  }
}

const ROOT = (() => {
  try {
    return execFileSync('git', ['rev-parse', '--show-toplevel'], { encoding: 'utf8' }).trim();
  } catch {
    // Fallback: walk up from this file (…/.claude/skills/version-management/scripts).
    return join(dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1')), '..', '..', '..', '..');
  }
})();

const p = (rel) => join(ROOT, rel);

// --- version-locations manifest ---------------------------------------------
// Every entry is kept consistent on a bump; `verify` asserts none drifted.

// Project-specific: this Mailcore Postfix relay is Laravel-only (no
// frontend/ Next.js, no APP_VERSION constant in src/config/app.php),
// so the only version location is the canonical VERSION file. If a
// future addition exposes the version elsewhere (a footer, an
// `/api/version` route, an `APP_VERSION` env key in src/.env.example),
// re-add the corresponding entry here so the bump keeps every place
// in sync.
const LOCATIONS = [
  { id: 'canonical', path: 'VERSION', kind: 'wholeFile' },
];

const MIGRATIONS_DIR = 'src/database/migrations';
const VERSIONS_DIR = '.versions';
const CHANGELOG = 'CHANGELOG.md';
const PHP_VERSION_RE = /('version'\s*=>\s*env\(\s*'APP_VERSION'\s*,\s*')([^']*)('\s*\))/;
const SEMVER_RE = /^(\d+)\.(\d+)\.(\d+)$/;

// --- file format helpers -----------------------------------------------------

function detectIndent(text) {
  const m = text.match(/\n([ \t]+)\S/);
  if (!m) return '  ';
  return m[1].includes('\t') ? '\t' : ' '.repeat(m[1].length);
}
function readText(rel) {
  return readFileSync(p(rel), 'utf8');
}
function writeJsonPreserving(rel, obj, original) {
  const indent = detectIndent(original);
  let out = JSON.stringify(obj, null, indent);
  if (original.endsWith('\n')) out += '\n';
  writeFileSync(p(rel), out);
}
function getByPointer(obj, pointer) {
  return pointer.reduce((acc, k) => (acc == null ? acc : acc[k]), obj);
}
function setByPointer(obj, pointer, value) {
  let node = obj;
  for (let i = 0; i < pointer.length - 1; i++) node = node[pointer[i]];
  node[pointer[pointer.length - 1]] = value;
}

// --- read / write a single version location ---------------------------------

function readLocation(loc) {
  if (!existsSync(p(loc.path))) return { present: false };
  const text = readText(loc.path);
  switch (loc.kind) {
    case 'wholeFile':
      return { present: true, value: text.trim() };
    case 'jsonKey': {
      const obj = JSON.parse(text);
      const v = getByPointer(obj, loc.pointer);
      return { present: v != null, value: v ?? null };
    }
    case 'phpVersion': {
      const m = text.match(PHP_VERSION_RE);
      return { present: !!m, value: m ? m[2] : null };
    }
    case 'envKey': {
      const m = text.match(new RegExp(`^${loc.key}=(.*)$`, 'm'));
      return { present: !!m, value: m ? m[1].trim() : null };
    }
  }
}

function writeLocation(loc, version) {
  if (loc.kind === 'wholeFile') {
    // No read required — create or overwrite the canonical file.
    writeFileSync(p(loc.path), version + '\n');
    return;
  }
  const text = readText(loc.path);
  switch (loc.kind) {
    case 'jsonKey': {
      const obj = JSON.parse(text);
      setByPointer(obj, loc.pointer, version);
      writeJsonPreserving(loc.path, obj, text);
      return;
    }
    case 'phpVersion':
      writeFileSync(p(loc.path), text.replace(PHP_VERSION_RE, `$1${version}$3`));
      return;
    case 'envKey':
      writeFileSync(p(loc.path), text.replace(new RegExp(`^${loc.key}=.*$`, 'm'), `${loc.key}=${version}`));
      return;
  }
}

// --- semver ------------------------------------------------------------------

function parseSemver(v) {
  const m = String(v).trim().match(SEMVER_RE);
  if (!m) throw new Error(`Not a valid semver (MAJOR.MINOR.PATCH): "${v}"`);
  return { major: +m[1], minor: +m[2], patch: +m[3] };
}
function cmpSemver(a, b) {
  const x = parseSemver(a), y = parseSemver(b);
  return x.major - y.major || x.minor - y.minor || x.patch - y.patch;
}
function nextVersion(current, bump) {
  if (SEMVER_RE.test(bump)) return bump; // explicit target
  const { major, minor, patch } = parseSemver(current);
  if (bump === 'major') return `${major + 1}.0.0`;
  if (bump === 'minor') return `${major}.${minor + 1}.0`;
  if (bump === 'patch') return `${major}.${minor}.${patch + 1}`;
  throw new Error(`Unknown bump type "${bump}" (use major|minor|patch|X.Y.Z)`);
}

// --- migration snapshot ------------------------------------------------------

function migrationState() {
  const dir = p(MIGRATIONS_DIR);
  if (!existsSync(dir)) return { latest: null, count: 0 };
  const files = readdirSync(dir).filter((f) => f.endsWith('.php')).sort();
  return { latest: files[files.length - 1] ?? null, count: files.length };
}

// --- canonical version -------------------------------------------------------

function currentVersion() {
  const c = readLocation(LOCATIONS[0]);
  if (!c.present) throw new Error(`No ${LOCATIONS[0].path} file — run bootstrap first.`);
  return c.value;
}

// --- temp message file (avoids shell quoting) --------------------------------

function withTempMessage(message, fn) {
  const file = join(tmpdir(), `vm-msg-${process.pid}-${Math.abs(hash(message))}.txt`);
  writeFileSync(file, message.endsWith('\n') ? message : message + '\n');
  try {
    return fn(file);
  } finally {
    try { rmSync(file); } catch {}
  }
}
function hash(s) {
  let h = 0;
  for (let i = 0; i < s.length; i++) h = (Math.imul(31, h) + s.charCodeAt(i)) | 0;
  return h;
}

// --- argument parsing --------------------------------------------------------

function parseArgs(argv) {
  const positional = [];
  const flags = {};
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a.startsWith('--')) {
      const key = a.slice(2);
      const next = argv[i + 1];
      if (next === undefined || next.startsWith('--')) {
        flags[key] = true;
      } else {
        flags[key] = next;
        i++;
      }
    } else {
      positional.push(a);
    }
  }
  return { positional, flags };
}

// --- CHANGELOG ---------------------------------------------------------------

function changelogAnchor(version) {
  return version.replace(/\./g, '');
}

// Promote the [Unreleased] section into a new [version] section. Line-based
// (not regex) so it can never over-capture a following section: it reads the
// body strictly as the lines between "## [Unreleased]" and the next "## [".
function defaultBody(rationale) {
  return rationale ? ['### Changed', '', `- ${rationale}`] : ['_No itemized changes recorded._'];
}
function trimBlankEdges(arr) {
  let s = 0, e = arr.length;
  while (s < e && arr[s].trim() === '') s++;
  while (e > s && arr[e - 1].trim() === '') e--;
  return arr.slice(s, e);
}
function promoteChangelog(version, date, rationale) {
  const path = p(CHANGELOG);
  const text = existsSync(path) ? readFileSync(path, 'utf8') : defaultChangelog();
  const trailingNl = text.endsWith('\n');
  const lines = text.replace(/\n$/, '').split('\n');
  const header = `## [${version}] - ${date}`;
  const isSection = (l) => /^## \[/.test(l);

  const unrelIdx = lines.findIndex((l) => /^## \[Unreleased\]/.test(l));
  let out;
  if (unrelIdx === -1) {
    // No [Unreleased] — insert the new section before the first existing one
    // (or append a fresh skeleton).
    const firstSection = lines.findIndex(isSection);
    const block = ['## [Unreleased]', '', header, '', ...defaultBody(rationale), ''];
    const at = firstSection === -1 ? lines.length : firstSection;
    out = [...lines.slice(0, at), ...block, ...lines.slice(at)];
  } else {
    // Next "## [" after [Unreleased] bounds the Unreleased body exactly.
    let nextIdx = lines.length;
    for (let i = unrelIdx + 1; i < lines.length; i++) {
      if (isSection(lines[i])) { nextIdx = i; break; }
    }
    const body = trimBlankEdges(lines.slice(unrelIdx + 1, nextIdx));
    const sectionBody = body.length ? body : defaultBody(rationale);
    out = [
      ...lines.slice(0, unrelIdx + 1), // through "## [Unreleased]"
      '',
      header,
      '',
      ...sectionBody,
      '',
      ...lines.slice(nextIdx), // the previously-existing versions, untouched
    ];
  }
  writeFileSync(path, out.join('\n') + (trailingNl ? '\n' : ''));
}

function defaultChangelog() {
  return `# Changelog

All notable changes to this project are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

`;
}

function changelogSection(version) {
  if (!existsSync(p(CHANGELOG))) return null;
  const text = readFileSync(p(CHANGELOG), 'utf8');
  const re = new RegExp(`## \\[${version.replace(/\./g, '\\.')}\\][^\\n]*\\n([\\s\\S]*?)(?=\\n## \\[|\\n*$)`);
  const m = text.match(re);
  return m ? m[0].trim() : null;
}

// --- per-version manifest ----------------------------------------------------

function manifestPath(version) {
  return p(join(VERSIONS_DIR, `${version}.json`));
}
function readManifest(version) {
  const fp = manifestPath(version);
  return existsSync(fp) ? JSON.parse(readFileSync(fp, 'utf8')) : null;
}
function writeManifest(version, data) {
  const dir = p(VERSIONS_DIR);
  if (!existsSync(dir)) mkdirSync(dir, { recursive: true });
  writeFileSync(manifestPath(version), JSON.stringify(data, null, 2) + '\n');
}

// --- commands ----------------------------------------------------------------

function cmdCurrent() {
  process.stdout.write(currentVersion() + '\n');
}

function cmdBump(positional, flags) {
  const bumpArg = positional[0];
  if (!bumpArg) die('Usage: bump <patch|minor|major|X.Y.Z> --rationale "..." [--commit --tag]');
  const prev = currentVersion();
  const version = nextVersion(prev, bumpArg);
  const isKeyword = !SEMVER_RE.test(bumpArg);
  const bumpType = isKeyword ? bumpArg : classifyDelta(prev, version);

  if (cmpSemver(version, prev) <= 0 && !flags['allow-downgrade']) {
    die(`Refusing to bump from ${prev} to ${version} (not an increase). Pass --allow-downgrade for an intentional set.`);
  }

  // Idempotency guard: same version + existing tag → no-op.
  const tagName = `v${version}`;
  const tagExists = gitQuiet(['rev-parse', '--verify', '--quiet', `refs/tags/${tagName}`]).ok;
  if (version === prev && tagExists && !flags['force-retag']) {
    console.log(`Already at ${version} with tag ${tagName}. Nothing to do.`);
    return;
  }

  // 1) VALIDATE every location is present + writable BEFORE touching anything
  //    (prevents a partial bump).
  const missing = LOCATIONS.filter((l) => !readLocation(l).present);
  if (missing.length) {
    die(`Cannot bump — these version locations are missing/unparseable:\n` +
      missing.map((l) => `  - ${l.path} (${l.id})`).join('\n') +
      `\nBootstrap them first (see SKILL.md §Bootstrap).`);
  }

  const date = flags.date && flags.date !== true ? String(flags.date) : new Date().toISOString().slice(0, 10);
  const rationale = flags.rationale && flags.rationale !== true ? String(flags.rationale) : '';

  // 2) WRITE all version locations.
  for (const loc of LOCATIONS) writeLocation(loc, version);

  // 3) Promote CHANGELOG [Unreleased] → [version].
  promoteChangelog(version, date, rationale);

  // 4) Write the per-version manifest (audit record + ledger seed).
  const mig = migrationState();
  const baseCommit = gitQuiet(['rev-parse', 'HEAD']).out || null;
  writeManifest(version, {
    version,
    previousVersion: prev,
    bumpType,
    rationale,
    date,
    tag: tagName,
    commitSha: baseCommit, // commit this release was cut from; the tag is the authoritative checkpoint
    filesBumped: LOCATIONS.map((l) => l.path).filter((v, i, a) => a.indexOf(v) === i),
    latestMigration: mig.latest,
    migrationCount: mig.count,
    changelogRef: `${CHANGELOG}#${changelogAnchor(version)}`,
    verifiedFeatures: [],
    knownIssues: [],
    rollbackAudit: [],
  });

  console.log(`Bumped ${prev} → ${version} (${bumpType}).`);
  console.log(`  Wrote: ${LOCATIONS.map((l) => l.path).filter((v, i, a) => a.indexOf(v) === i).join(', ')}`);
  console.log(`  Updated: ${CHANGELOG}, ${VERSIONS_DIR}/${version}.json`);

  // 5) Optional commit + annotated tag.
  if (flags.commit) {
    const subject = `chore(release): v${version}`;
    const msg = rationale ? `${subject}\n\n${rationale}\n` : `${subject}\n`;
    git(['add', '-A']);
    withTempMessage(msg, (f) => git(['commit', '-F', f]));
    console.log(`  Committed: ${subject}`);
  }
  if (flags.tag) {
    if (tagExists && !flags['force-retag']) {
      die(`Tag ${tagName} already exists. Pass --force-retag to move it (rarely correct).`);
    }
    const tagMsg = rationale ? `${tagName}\n\n${rationale}\n` : `${tagName}\n`;
    const tagArgs = ['tag', '-a', tagName];
    if (tagExists) tagArgs.push('-f');
    withTempMessage(tagMsg, (f) => git([...tagArgs, '-F', f]));
    console.log(`  Tagged: ${tagName} (annotated)`);
  }
  if (flags.commit || flags.tag) {
    console.log(`\nReminder: tags/commits are LOCAL. Push only when the user asks (\`git push && git push --tags\`).`);
  }
}

// Heuristic only — the SKILL.md performs the real classification. Used when an
// explicit X.Y.Z target is given so the manifest still records a bumpType.
function classifyDelta(prev, next) {
  const a = parseSemver(prev), b = parseSemver(next);
  if (b.major !== a.major) return 'major';
  if (b.minor !== a.minor) return 'minor';
  return 'patch';
}

function uniquePaths() {
  return LOCATIONS.map((l) => l.path).filter((v, i, a) => a.indexOf(v) === i);
}

// One-time adoption of the current project state as the first managed version.
// Idempotent: re-running fills only what's missing. Creates VERSION + mirrors,
// a default CHANGELOG (if absent), and the baseline manifest. The caller
// (skill) commits the tree and creates the v<version> tag afterwards.
function cmdBootstrap(positional, flags) {
  const version = positional[0];
  if (!version || !SEMVER_RE.test(version)) die('Usage: bootstrap <X.Y.Z> [--rationale "..."] [--date YYYY-MM-DD]');

  // Every non-canonical locator must already exist (the version key in
  // package.json / config/app.php / .env.example). VERSION itself is created.
  const missing = LOCATIONS.filter((l) => l.kind !== 'wholeFile' && !readLocation(l).present);
  if (missing.length) {
    die(`Bootstrap needs these locators present first:\n` +
      missing.map((l) => `  - ${l.path} (${l.id})`).join('\n'));
  }

  for (const loc of LOCATIONS) writeLocation(loc, version);

  if (!existsSync(p(CHANGELOG))) writeFileSync(p(CHANGELOG), defaultChangelog());

  const date = flags.date && flags.date !== true ? String(flags.date) : new Date().toISOString().slice(0, 10);
  const rationale = flags.rationale && flags.rationale !== true
    ? String(flags.rationale)
    : 'Baseline checkpoint — current project state adopted as the first managed version.';
  if (!changelogSection(version)) promoteChangelog(version, date, rationale);

  if (!readManifest(version)) {
    const mig = migrationState();
    writeManifest(version, {
      version,
      previousVersion: null,
      bumpType: 'baseline',
      rationale,
      date,
      tag: `v${version}`,
      commitSha: null, // baseline tag is created on the bootstrap commit; the tag is authoritative
      filesBumped: uniquePaths(),
      latestMigration: mig.latest,
      migrationCount: mig.count,
      changelogRef: `${CHANGELOG}#${changelogAnchor(version)}`,
      verifiedFeatures: [],
      knownIssues: [],
      rollbackAudit: [],
    });
  }

  console.log(`Bootstrapped baseline ${version}.`);
  console.log(`  Wrote: ${uniquePaths().join(', ')}`);
  console.log(`  Created/kept: ${CHANGELOG}, ${VERSIONS_DIR}/${version}.json`);
  console.log(`\nNext: commit the tree, then create the annotated tag (skill handles this):`);
  console.log(`  git tag -a v${version} -F <message-file>`);
}

function cmdSet(positional, flags) {
  const target = positional[0];
  if (!target || !SEMVER_RE.test(target)) die('Usage: set <X.Y.Z> [--reason "..."]');
  const missing = LOCATIONS.filter((l) => !readLocation(l).present);
  if (missing.length) die(`Cannot set — missing locations:\n${missing.map((l) => '  - ' + l.path).join('\n')}`);
  for (const loc of LOCATIONS) writeLocation(loc, target);
  console.log(`Set version locations to ${target}${flags.reason && flags.reason !== true ? ` (${flags.reason})` : ''}.`);
  console.log('Note: no tag/CHANGELOG promotion performed (set is for rollback / correction; record the audit separately).');
}

function cmdVerify() {
  const canonical = currentVersion();
  let drift = false;
  console.log(`Canonical version (VERSION): ${canonical}\n`);
  console.log('Location consistency:');
  for (const loc of LOCATIONS) {
    const r = readLocation(loc);
    if (!r.present) {
      console.log(`  ✗ ${loc.path} [${loc.id}] — MISSING locator`);
      drift = true;
    } else if (r.value !== canonical) {
      console.log(`  ✗ ${loc.path} [${loc.id}] — ${r.value} (expected ${canonical})`);
      drift = true;
    } else {
      console.log(`  ✓ ${loc.path} [${loc.id}] — ${r.value}`);
    }
  }
  const tag = `v${canonical}`;
  const tagExists = gitQuiet(['rev-parse', '--verify', '--quiet', `refs/tags/${tag}`]).ok;
  const manifestExists = existsSync(manifestPath(canonical));
  const sectionExists = changelogSection(canonical) != null;
  console.log('\nCheckpoint artifacts for current version:');
  console.log(`  ${tagExists ? '✓' : '·'} git tag ${tag} ${tagExists ? 'exists' : 'not created yet'}`);
  console.log(`  ${manifestExists ? '✓' : '✗'} ${VERSIONS_DIR}/${canonical}.json`);
  console.log(`  ${sectionExists ? '✓' : '✗'} ${CHANGELOG} section [${canonical}]`);
  if (drift) {
    console.log('\nRESULT: DRIFT DETECTED — version locations are inconsistent.');
    process.exit(1);
  }
  console.log('\nRESULT: OK — all version locations agree.');
}

function resolveRef(version) {
  const tag = `v${version}`;
  if (gitQuiet(['rev-parse', '--verify', '--quiet', `refs/tags/${tag}`]).ok) return tag;
  const man = readManifest(version);
  if (man?.commitSha && gitQuiet(['rev-parse', '--verify', '--quiet', man.commitSha]).ok) return man.commitSha;
  return null;
}

function cmdCompare(positional) {
  const [a, b] = positional;
  if (!a || !b) die('Usage: compare <versionA> <versionB>');
  const refA = resolveRef(a), refB = resolveRef(b);
  console.log(`Compare ${a} → ${b}\n`);
  if (!refA || !refB) {
    if (!refA) console.log(`  ! No tag or recorded commit for ${a} (it may predate checkpointing).`);
    if (!refB) console.log(`  ! No tag or recorded commit for ${b} (it may predate checkpointing).`);
    console.log('  Cannot run a code diff without both refs. Showing manifest/CHANGELOG data only.\n');
  }

  if (refA && refB) {
    console.log('— Code changes (git diff --stat) —');
    console.log(git(['diff', '--stat', `${refA}..${refB}`]) || '  (no file changes)');
    console.log('\n— Migration delta (schema-relevant) —');
    const migs = git(['diff', '--name-only', `${refA}..${refB}`, '--', MIGRATIONS_DIR]);
    console.log(migs ? migs.split('\n').map((m) => '  + ' + m).join('\n') : '  (no migration changes)');
    console.log('\n— Commits —');
    console.log(git(['log', '--oneline', `${refA}..${refB}`]) || '  (none)');
  }

  for (const v of [a, b]) {
    const man = readManifest(v);
    if (!man) continue;
    console.log(`\n— ${v} ledger —`);
    console.log(`  bump: ${man.bumpType}  rationale: ${man.rationale || '(none)'}`);
    if (man.verifiedFeatures?.length) console.log(`  verified-good: ${man.verifiedFeatures.map((f) => f.feature ?? f).join('; ')}`);
    if (man.knownIssues?.length) console.log(`  known-issues: ${man.knownIssues.map((f) => f.feature ?? f).join('; ')}`);
  }
  console.log('\n(Fuse the above with the CHANGELOG prose for the human-facing answer.)');
}

function cmdRecordFeature(positional) {
  const version = positional[0];
  const feature = positional[1];
  const verdict = (positional[2] || 'good').toLowerCase();
  if (!version || !feature) die('Usage: record-feature <version> "<feature>" <good|bad>');
  const man = readManifest(version);
  if (!man) die(`No manifest ${VERSIONS_DIR}/${version}.json — is ${version} a recorded version?`);
  const entry = { feature, recordedAt: new Date().toISOString() };
  man.verifiedFeatures ??= [];
  man.knownIssues ??= [];
  if (verdict === 'bad') man.knownIssues.push(entry);
  else man.verifiedFeatures.push(entry);
  writeManifest(version, man);
  console.log(`Recorded "${feature}" as ${verdict === 'bad' ? 'KNOWN-ISSUE' : 'VERIFIED-GOOD'} in ${version}.`);
}

// --- entry -------------------------------------------------------------------

function die(msg) {
  console.error('Error: ' + msg);
  process.exit(1);
}

const [, , command, ...rest] = process.argv;
const { positional, flags } = parseArgs(rest);

try {
  switch (command) {
    case 'current': cmdCurrent(); break;
    case 'bootstrap': cmdBootstrap(positional, flags); break;
    case 'bump': cmdBump(positional, flags); break;
    case 'set': cmdSet(positional, flags); break;
    case 'verify': cmdVerify(); break;
    case 'compare': cmdCompare(positional); break;
    case 'record-feature': cmdRecordFeature(positional); break;
    default:
      console.log(`version.mjs — Version Management engine

Commands:
  current                                  print the canonical version
  bootstrap <X.Y.Z> [--rationale "..."]    adopt current state as the first managed version
  bump <patch|minor|major|X.Y.Z>           bump every location + CHANGELOG + manifest
        [--rationale "..."] [--commit] [--tag] [--force-retag] [--allow-downgrade] [--date YYYY-MM-DD]
  set  <X.Y.Z> [--reason "..."]            write locations only (rollback/correction)
  verify                                   assert all locations agree + report artifacts
  compare <a> <b>                          git diff --stat + migration delta + ledger
  record-feature <version> "<f>" <good|bad>  append to the known-good / known-issue ledger`);
      if (command) process.exitCode = 2;
  }
} catch (e) {
  die(e.message);
}
