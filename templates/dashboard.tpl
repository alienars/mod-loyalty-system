{*
    Phase 9.2 — Unified Loyalty Club Dashboard.
    Smarty template wrapped inside the active WHMCS theme.

    Design system (.lsdash-*) mirrors the spCustomDomainReseller .spdr-*
    patterns: membership card, milestones bar, journey header, progress
    stats grid. Lang-driven copy throughout. RTL/LTR safe.
*}

<style>
.lsdash-root {
    --lsdash-bg: #f5f8fc;
    --lsdash-card-bg: #ffffff;
    --lsdash-card-border: #e8eef6;
    --lsdash-text: #4a4a4a;
    --lsdash-heading: #2c3e50;
    --lsdash-primary: #5374b9;
    --lsdash-accent: #27ae60;
    --lsdash-warn-bg: #fff4e0;
    --lsdash-warn-border: #f0ad4e;
    --lsdash-warn-text: #b06502;
    --lsdash-danger: #d9534f;
    --lsdash-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
    --lsdash-radius: 12px;
    font-family: inherit;
    background-color: transparent;
    color: var(--lsdash-text);
    direction: {$lsDirection};
    line-height: 1.6;
}
.lsdash-root *, .lsdash-root *::before, .lsdash-root *::after { box-sizing: border-box; }
.lsdash-container { padding: 0; display: flex; flex-direction: column; gap: 2rem; }

.lsdash-card { background: var(--lsdash-card-bg); border: 1px solid var(--lsdash-card-border); border-radius: var(--lsdash-radius); padding: 2.5rem; position: relative; overflow: hidden; }
.lsdash-card-title { font-size: 1.5rem; font-weight: 700; color: var(--lsdash-heading); margin: 0 0 2rem; position: relative; padding-inline-start: 20px; display: flex; align-items: center; gap: 10px; }
.lsdash-card-title::before { content: ''; position: absolute; inset-inline-start: -13px; top: 4px; height: calc(100% - 8px); width: 6px; background: var(--lsdash-primary); border-radius: 3px; }

/* ── Membership card ───────────────────────────────────────────── */
/* Phase 9.9 — badge removed; membership card reverts to natural column stacking. */
.lsdash-membership { display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; gap: 1rem; padding: 2.5rem; min-height: 220px;
    background-image: linear-gradient(rgba(83,116,185,0.04) 1px, transparent 1px), linear-gradient(90deg, rgba(83,116,185,0.04) 1px, transparent 1px); background-size: 25px 25px, 25px 25px; }
.lsdash-membership::before { content: ''; position: absolute; inset: 0; background-image: radial-gradient(circle at 10% 10%, rgba(83,116,185,0.08) 0%, transparent 20%), radial-gradient(circle at 90% 90%, rgba(255,140,0,0.08) 0%, transparent 20%); transition: opacity 0.5s ease-in-out; }
.lsdash-membership > * { position: relative; z-index: 1; }
.lsdash-level-info p { margin: 0; font-size: 1rem; color: var(--lsdash-text); }
.lsdash-level-info h3 { margin: 0.5rem 0 0; font-size: 1.6rem; font-weight: 600; color: var(--lsdash-heading); }
.lsdash-level-info h3 strong { font-size: 1.3em; font-weight: 700; }
.lsdash-level-info .balance { margin-top: 0.75rem; font-size: 1.1rem; color: var(--lsdash-text); }
.lsdash-level-info .balance strong { color: var(--lsdash-heading); font-weight: 700; }
/* Phase 9.9 — badge / shimmer CSS removed; identity carried by the colored tier name. */
.lsdash-member-since { color: #8898aa; font-size: 0.85rem; margin-top: 0.5rem; }
.lsdash-level-badge { overflow: hidden; position: relative; z-index: 1; display: inline-block; margin-bottom: 0.75rem; }
.lsdash-level-badge img { width: 120px; height: auto; display: block; opacity: 0.85; }
.lsdash-level-badge::after { content: ''; position: absolute; top: -50%; left: -60%; width: 30%; height: 200%; background: linear-gradient(to right, rgba(255,255,255,0) 0%, rgba(255,255,255,0.5) 50%, rgba(255,255,255,0) 100%); transform: rotate(25deg); }
.lsdash-level-badge:hover::after { animation: lsdash-shimmer 0.8s 1 linear; }
@keyframes lsdash-shimmer { 0% { left: -60%; } 100% { left: 140%; } }

/* ── Downgrade panel ───────────────────────────────────────────── */
.lsdash-downgrade { display: flex; flex-direction: column; gap: 1rem; padding: 1.5rem 2rem; background: var(--lsdash-warn-bg); border: 1px solid var(--lsdash-warn-border); border-inline-start: 5px solid var(--lsdash-warn-border); border-radius: var(--lsdash-radius); }
.lsdash-downgrade-row { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
.lsdash-downgrade-icon { font-size: 1.5rem; color: var(--lsdash-warn-border); flex-shrink: 0; }
.lsdash-downgrade-text { font-size: 1.05rem; font-weight: 600; color: var(--lsdash-warn-text); flex: 1; min-width: 200px; }
/* Phase 9.3: Bootstrap-modal-triggering pill button. */
.lsdash-stay-btn { margin-inline-start: auto; background: var(--lsdash-accent); color: #fff; border-radius: 999px; padding: 0.5rem 1.5rem; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-size: 0.95rem; border: none; transition: background 150ms; font-family: inherit; }
.lsdash-stay-btn:hover, .lsdash-stay-btn:focus { background: #1e8a4d; color: #fff; outline: none; text-decoration: none; }
/* Modal — works under both Bootstrap 3 (Lagom 2) and Bootstrap 5 (newer themes). */
#lsdashDowngradeModal .modal-content { border-radius: 12px; overflow: hidden; }
#lsdashDowngradeModal .modal-header { background: var(--lsdash-warn-bg); border-bottom: 1px solid var(--lsdash-warn-border); }
#lsdashDowngradeModal .modal-title { color: var(--lsdash-warn-text); font-weight: 700; display: flex; align-items: center; gap: 10px; }
#lsdashDowngradeModal .modal-title i { color: var(--lsdash-warn-border); }
#lsdashDowngradeModal .modal-body { padding: 1.75rem; }
#lsdashDowngradeModal .modal-body p { font-size: 1rem; color: var(--lsdash-heading); margin: 0 0 1rem; }
#lsdashDowngradeModal .modal-body ul { padding-inline-start: 24px; margin: 0; }
#lsdashDowngradeModal .modal-body li { font-size: 1.05rem; color: var(--lsdash-text); padding: 0.5rem 0; line-height: 1.5; }
#lsdashDowngradeModal .modal-body li strong { color: var(--lsdash-heading); }
#lsdashDowngradeModal .modal-body li + li { border-top: 1px dashed var(--lsdash-card-border); }

/* ── Journey / roadmap ─────────────────────────────────────────── */
.lsdash-journey-header { display: flex; align-items: center; gap: 20px; margin-bottom: 2rem; border-bottom: 1px solid var(--lsdash-card-border); padding-bottom: 1.5rem; justify-content: space-between; flex-wrap: wrap; }
.lsdash-journey-header h4 { margin: 0; font-size: 0.95rem; font-weight: 600; color: var(--lsdash-text); }
.lsdash-journey-header strong { display: block; font-size: 1.25rem; font-weight: 700; color: var(--lsdash-heading); margin-top: 4px; }
.lsdash-journey-next { display: flex; align-items: center; gap: 16px; }
.lsdash-journey-badge { display: inline-flex; align-items: center; justify-content: center; width: 60px; height: 60px; border-radius: 50%; color: #fff; font-size: 24px; flex-shrink: 0; }

.lsdash-progress-track-wrap { padding-top: 50px; padding-bottom: 1rem; }
.lsdash-progress-track { position: relative; height: 10px; background-color: #e9ecef; border-radius: 5px; }
.lsdash-progress-fill { position: absolute; top: 0; inset-inline-start: 0; height: 100%; background: linear-gradient(90deg, #6772e5, #5374b9); border-radius: 5px; transition: width 1.5s cubic-bezier(0.23, 1, 0.32, 1); z-index: 1; }
.lsdash-milestone-marker { position: absolute; top: 50%; width: 14px; height: 14px; background: #fff; border: 3px solid #adb5bd; border-radius: 50%; z-index: 2; transition: border-color 0.4s ease; }
.lsdash-milestone-marker.achieved { border-color: var(--lsdash-accent); }
.lsdash-milestone-marker.current { border-color: var(--lsdash-primary); box-shadow: 0 0 0 4px rgba(83,116,185,0.18); }
.lsdash-milestone-label { position: absolute; bottom: 22px; color: #8898aa; font-size: 0.78rem; font-weight: 500; white-space: nowrap; transition: color 0.4s ease; }
.lsdash-milestone-label .level-name { font-weight: 700; }
.lsdash-milestone-marker.achieved .lsdash-milestone-label { color: var(--lsdash-accent); }
.lsdash-milestone-marker.current .lsdash-milestone-label { color: var(--lsdash-primary); }

.lsdash-progress-stats { display: flex; justify-content: space-between; background: #f6f9fc; border-radius: 8px; margin-top: 1.5rem; padding: 0.85rem 1.5rem; flex-wrap: wrap; gap: 1rem; }
.lsdash-stat-item { display: flex; flex-direction: column; align-items: center; flex-grow: 1; text-align: center; }
.lsdash-stat-item .label { font-size: 0.72rem; color: #8898aa; text-transform: uppercase; letter-spacing: 0.04em; }
.lsdash-stat-item .value { font-size: 0.95rem; font-weight: 700; color: var(--lsdash-heading); margin-top: 4px; }
.lsdash-stat-item .value.highlight { color: var(--lsdash-accent); }

.lsdash-wallet-note { margin-top: 1.25rem; background: rgba(83,116,185,0.08); color: var(--lsdash-primary); border-inline-start: 4px solid var(--lsdash-primary); padding: 1rem 1.25rem; border-radius: 8px; font-size: 0.95rem; }
.lsdash-wallet-note strong { color: var(--lsdash-heading); }

/* ── Phase 9.7/9.8 — Dual-metric tier transparency ─────────────── *
 * Phase 9.8 specific fixes:
 *   - Removed the absolute ::before connector line that was poking
 *     through track right-borders at certain widths.
 *   - Default fill is now SOLID GREY (#9ca3af), winner is SOLID GREEN
 *     (#27ae60). No more orange/blue gradient confusion.
 *   - Explicit `width: 100%; box-sizing: border-box;` on every layer
 *     so a parent's padding can't visually clip the right border.
 *   - Bar widths come from controller as int 0-100, so 0 means 0.
 */
/* Phase 9.9 — defensive rewrite:
 *   - Track icon removed (matches the icon-less hero card).
 *   - OR divider gets POSITIVE vertical margin so it can't collide with
 *     the next track's title row (was producing "یامسیر کیف پول" run-on).
 *   - Bar fill colors locked with !important so a theme cascade can't
 *     turn the active bar grey or the inactive bar coloured.
 *   - Width=0 fill is hard-hidden via attribute selector so a 0% bar
 *     literally renders nothing (no faint hairline residue).
 */
.lsdash-tracks { display: flex; flex-direction: column; gap: 1.5rem; width: 100%; }
.lsdash-track { display: block; width: 100%; padding: 1.25rem 1.5rem; border-radius: var(--lsdash-radius); border: 1px solid var(--lsdash-card-border); background: var(--lsdash-card-bg); transition: border-color .25s, box-shadow .25s, background .25s; box-sizing: border-box; }
.lsdash-track-body { width: 100%; }
.lsdash-track-header { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 0.85rem; }
.lsdash-track-title { font-weight: 700; font-size: 1.05rem; color: var(--lsdash-heading); }
.lsdash-track-bar { position: relative; height: 12px; background: #e9ecef !important; border-radius: 6px; overflow: hidden; width: 100%; }
.lsdash-track-fill { position: absolute; inset-inline-start: 0; top: 0; height: 100%; border-radius: 6px; background: #9ca3af !important; transition: width 1.5s cubic-bezier(.23,1,.32,1); }
/* Phase 9.9 — a zero-width fill must render NOTHING (no 1-px residue). */
.lsdash-track-fill[style*="width: 0%"],
.lsdash-track-fill[style*="width:0%"] { display: none !important; }
.lsdash-track-stats { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-top: 0.85rem; padding: 0.6rem 1rem; background: #f6f9fc; border-radius: 8px; }
.lsdash-track-stat { display: flex; flex-direction: column; align-items: center; flex: 1 1 auto; min-width: 90px; text-align: center; }
.lsdash-track-stat .label { font-size: 0.7rem; color: #8898aa; text-transform: uppercase; letter-spacing: 0.04em; }
.lsdash-track-stat .value { font-size: 0.9rem; font-weight: 700; color: var(--lsdash-heading); margin-top: 3px; }
.lsdash-track-stat .value.highlight { color: var(--lsdash-accent); }
/* Active (winning) track — solid green fill, locked. */
.lsdash-track.is-active { border-color: var(--lsdash-accent); box-shadow: 0 0 0 3px rgba(39,174,96,0.12), 0 4px 12px rgba(39,174,96,0.10); background: linear-gradient(180deg, rgba(39,174,96,0.04), var(--lsdash-card-bg) 60%); }
.lsdash-track.is-active .lsdash-track-fill { background: var(--lsdash-accent) !important; }
.lsdash-track-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; }
.lsdash-track-badge.is-active   { background: rgba(39,174,96,0.14); color: var(--lsdash-accent); }
.lsdash-track-badge.is-alt      { background: #f1f5f9; color: #64748b; }
.lsdash-track-badge.is-disabled { background: #f3f4f6; color: #6b7280; }
.lsdash-track-caption { color: #8898aa; font-size: 0.85rem; margin: 0.75rem 0 0; line-height: 1.5; }
/* OR divider — own row, positive vertical breathing room. */
.lsdash-track-or { display: flex; justify-content: center; align-items: center; width: 100%; margin: 0; padding: 0.25rem 0; pointer-events: none; }
.lsdash-track-or span { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; height: 36px; padding: 0 14px; background: var(--lsdash-card-bg); border: 2px dashed #cdd7e4; border-radius: 999px; color: #8898aa; font-weight: 700; font-size: 0.8rem; letter-spacing: 0.05em; }
/* Phase 9.10 — `.is-max` no longer paints all bars green. Each track
   honors its own .is-active state (winner = green, others = grey)
   regardless of whether the client is at max tier. The max caption
   below still renders, but the bars tell the honest visual story. */
.lsdash-max-caption { margin-top: 1rem; padding: 0.85rem 1.1rem; background: rgba(39,174,96,0.10); color: #15803d; border-inline-start: 4px solid var(--lsdash-accent); border-radius: 8px; font-weight: 600; font-size: 0.95rem; }

/* ── Phase 9.14 — Journey-roadmap redesign ────────────────────────
 * Mirrors spCustomDomainReseller's `.spdr-progress-journey-*` pattern:
 * each tier sits as a checkpoint on a single horizontal track, with
 * the fill bar showing the user's exact position. Achieved markers
 * turn green; the current tier carries a glowing ring; the winning
 * track (matches earlier .is-active rules) gets the accent border.
 */
.lsdash-tracks-journey .lsdash-journey { padding: 1.5rem 1.75rem 1.25rem; }
.lsdash-journey-head { display: flex; align-items: center; gap: 12px; margin-bottom: 0.75rem; }
.lsdash-journey-icon { width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #f1f5f9; border: 2px solid #e2e8f0; color: #64748b; font-size: 1.05rem; flex-shrink: 0; }
.lsdash-journey-titles { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.lsdash-journey-title { font-weight: 700; font-size: 1.05rem; color: var(--lsdash-heading); }
.lsdash-journey.is-active .lsdash-journey-icon { background: rgba(39,174,96,0.12); border-color: rgba(39,174,96,0.4); color: var(--lsdash-accent); }
/* Bar wrapper carries the label gutter above the bar. */
.lsdash-journey-bar-wrap { padding: 60px 18px 22px; }
.lsdash-journey-bar { position: relative; height: 10px; background: #e9ecef !important; border-radius: 5px; }
.lsdash-journey-fill { position: absolute; inset-inline-start: 0; top: 0; height: 100%; border-radius: 5px; background: #9ca3af !important; transition: width 1.5s cubic-bezier(.23,1,.32,1); z-index: 1; }
.lsdash-journey-fill[style*="width: 0%"],
.lsdash-journey-fill[style*="width:0%"] { display: none !important; }
.lsdash-journey.is-active .lsdash-journey-fill { background: var(--lsdash-accent) !important; }
/* Markers — one per tier, absolute-positioned along the bar. */
.lsdash-journey-marker { position: absolute; top: 50%; transform: translate(-50%, -50%); width: 16px; height: 16px; border-radius: 50%; background: #fff; border: 3px solid #adb5bd; z-index: 2; transition: border-color .35s ease, box-shadow .35s ease; }
[dir="rtl"] .lsdash-journey-marker { transform: translate(50%, -50%); }
.lsdash-journey-marker .dot { display: none; } /* color encoded on border instead */
.lsdash-journey-marker.is-achieved { border-color: var(--lsdash-accent); background: var(--lsdash-accent); }
.lsdash-journey-marker.is-current { border-color: var(--lsdash-primary); box-shadow: 0 0 0 5px rgba(83,116,185,0.18); background: #fff; }
.lsdash-journey-marker.is-current.is-achieved { background: var(--lsdash-accent); }
.lsdash-journey-marker.is-wallet-off { border-color: #d1d5db; opacity: 0.55; }
/* Label sits above each marker. */
.lsdash-journey-label { position: absolute; bottom: 26px; left: 50%; transform: translateX(-50%); display: flex; flex-direction: column; align-items: center; gap: 1px; white-space: nowrap; pointer-events: none; }
[dir="rtl"] .lsdash-journey-label { right: 50%; left: auto; transform: translateX(50%); }
.lsdash-journey-label .level-name { font-size: 0.78rem; font-weight: 700; color: #8898aa; line-height: 1.2; }
.lsdash-journey-label .level-thr { font-size: 0.7rem; color: #adb5bd; font-variant-numeric: tabular-nums; }
.lsdash-journey-marker.is-achieved .lsdash-journey-label .level-name { color: var(--lsdash-accent); }
.lsdash-journey-marker.is-achieved .lsdash-journey-label .level-thr { color: #15803d; }
.lsdash-journey-marker.is-current .lsdash-journey-label .level-name { color: var(--lsdash-primary); }
.lsdash-journey-marker.is-current .lsdash-journey-label .level-thr { color: var(--lsdash-primary); }
.lsdash-journey-marker.is-wallet-off .lsdash-journey-label .level-name,
.lsdash-journey-marker.is-wallet-off .lsdash-journey-label .level-thr { color: #cbd5e1; }
/* Edge correction so first/last labels don't overflow the card. */
.lsdash-journey-marker[style*="left: 0%"] .lsdash-journey-label,
.lsdash-journey-marker[style*="left:0%"]  .lsdash-journey-label,
.lsdash-journey-marker[style*="right: 0%"] .lsdash-journey-label,
.lsdash-journey-marker[style*="right:0%"]  .lsdash-journey-label  { transform: translateX(0%); align-items: flex-start; left: 0; right: auto; }
[dir="rtl"] .lsdash-journey-marker[style*="right: 0%"] .lsdash-journey-label,
[dir="rtl"] .lsdash-journey-marker[style*="right:0%"]  .lsdash-journey-label { transform: translateX(0%); align-items: flex-end; right: 0; left: auto; }
.lsdash-journey-marker[style*="left: 100%"] .lsdash-journey-label,
.lsdash-journey-marker[style*="left:100%"]  .lsdash-journey-label,
.lsdash-journey-marker[style*="right: 100%"] .lsdash-journey-label,
.lsdash-journey-marker[style*="right:100%"]  .lsdash-journey-label { transform: translateX(-100%); align-items: flex-end; }
[dir="rtl"] .lsdash-journey-marker[style*="right: 100%"] .lsdash-journey-label,
[dir="rtl"] .lsdash-journey-marker[style*="right:100%"]  .lsdash-journey-label { transform: translateX(100%); align-items: flex-start; }

@media (max-width: 640px) {
    .lsdash-tracks-journey .lsdash-journey { padding: 1.25rem 1rem 1rem; }
    .lsdash-journey-bar-wrap { padding: 56px 6px 20px; }
    .lsdash-journey-label .level-thr { display: none; } /* mobile: hide thresholds to save space */
    .lsdash-journey-label .level-name { font-size: 0.7rem; }
}

/* ── Phase 9.10 — Explicit "How to upgrade" CTA card ────────────── */
.lsdash-upgrade-actions { background: linear-gradient(180deg, rgba(83,116,185,0.05), var(--lsdash-card-bg) 60%); border: 1px solid var(--lsdash-card-border); border-radius: var(--lsdash-radius); padding: 1.5rem; margin-top: 1.5rem; }
.lsdash-upgrade-title { display: flex; align-items: center; gap: 10px; margin: 0 0 1rem; font-size: 1.1rem; font-weight: 700; color: var(--lsdash-heading); }
.lsdash-upgrade-title i { color: var(--lsdash-primary); }
.lsdash-upgrade-grid { display: grid; grid-template-columns: 1fr auto 1fr; align-items: stretch; gap: 1rem; }
@media (max-width: 720px) { .lsdash-upgrade-grid { grid-template-columns: 1fr; } }
.lsdash-upgrade-option { background: var(--lsdash-card-bg); border: 1px solid var(--lsdash-card-border); border-radius: 10px; padding: 1.25rem; display: flex; flex-direction: column; gap: 0.65rem; }
.lsdash-upgrade-option .option-tag { display: inline-block; align-self: flex-start; padding: 2px 10px; border-radius: 999px; background: rgba(83,116,185,0.12); color: var(--lsdash-primary); font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; }
.lsdash-upgrade-option .option-title { font-size: 1rem; font-weight: 700; color: var(--lsdash-heading); }
.lsdash-upgrade-option .option-body { color: var(--lsdash-text); font-size: 0.93rem; line-height: 1.55; }
.lsdash-upgrade-option .option-body strong { color: var(--lsdash-heading); }
.lsdash-upgrade-option .option-cta { margin-top: auto; }
.lsdash-upgrade-option .option-cta a { display: inline-flex; align-items: center; gap: 6px; padding: 0.55rem 1rem; background: var(--lsdash-primary); color: #fff; border-radius: 6px; font-size: 0.9rem; font-weight: 600; text-decoration: none; }
.lsdash-upgrade-option .option-cta a:hover { background: #4663a0; color: #fff; text-decoration: none; }
.lsdash-upgrade-option.is-current { border-color: var(--lsdash-accent); box-shadow: 0 0 0 2px rgba(39,174,96,0.10); }
.lsdash-upgrade-option.is-current .option-tag { background: rgba(39,174,96,0.14); color: var(--lsdash-accent); }
.lsdash-upgrade-option.is-disabled { opacity: 0.55; }
.lsdash-upgrade-option .lsdash-upgrade-how-intro { margin: 0.25rem 0 0.35rem; font-size: 0.88rem; color: var(--lsdash-text); font-weight: 600; }
.lsdash-upgrade-option .lsdash-upgrade-how-list { margin: 0 0 0.5rem 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 0.3rem; }
.lsdash-upgrade-option .lsdash-upgrade-how-list li { display: flex; align-items: flex-start; gap: 0.45rem; font-size: 0.88rem; color: var(--lsdash-text); line-height: 1.45; }
.lsdash-upgrade-option .lsdash-upgrade-how-list li .fa-check-circle { color: var(--lsdash-accent); flex-shrink: 0; margin-top: 2px; }
.lsdash-upgrade-or { display: flex; align-items: center; justify-content: center; }
.lsdash-upgrade-or span { display: inline-flex; align-items: center; justify-content: center; min-width: 40px; height: 40px; padding: 0 12px; background: var(--lsdash-card-bg); border: 2px dashed #cdd7e4; border-radius: 999px; color: #8898aa; font-weight: 700; font-size: 0.8rem; }
@media (max-width: 720px) { .lsdash-upgrade-or { transform: rotate(90deg); } }
@media (max-width: 640px) {
    .lsdash-track { padding: 1rem 1.1rem; }
    .lsdash-track-stats { flex-direction: column; }
    .lsdash-track-stat { flex-direction: row; justify-content: space-between; text-align: start; }
}

/* ── Coupon builder ────────────────────────────────────────────── */
.lsdash-coupon-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
@media (max-width: 768px) { .lsdash-coupon-grid { grid-template-columns: 1fr; } }
.lsdash-coupon-stats { background: #f6f9fc; border-radius: 8px; padding: 1.25rem; display: flex; flex-direction: column; gap: 0.75rem; margin-bottom: 1rem; }
.lsdash-coupon-stats-row { display: flex; justify-content: space-between; font-size: 0.95rem; }
.lsdash-coupon-stats-row .label { color: #8898aa; }
.lsdash-coupon-stats-row .value { font-weight: 700; color: var(--lsdash-heading); }
.lsdash-coupon-warning-box { background: var(--lsdash-warn-bg); border: 1px solid var(--lsdash-warn-border); border-inline-start: 4px solid var(--lsdash-warn-border); border-radius: 8px; padding: 1rem 1.25rem; font-size: 0.9rem; color: var(--lsdash-warn-text); margin: 1rem 0; }
.lsdash-checkbox-row { display: flex; align-items: center; gap: 8px; margin: 1rem 0; cursor: pointer; }
.lsdash-checkbox-row input { margin: 0; }
.lsdash-input { width: 100%; padding: 0.65rem 0.9rem; border: 1px solid var(--lsdash-card-border); border-radius: 6px; font-size: 1rem; font-family: inherit; background: #fff; color: var(--lsdash-heading); }
.lsdash-input:focus { outline: none; border-color: var(--lsdash-primary); box-shadow: 0 0 0 3px rgba(83,116,185,0.12); }
.lsdash-btn { display: inline-block; padding: 0.7rem 1.5rem; border-radius: 6px; font-weight: 600; cursor: pointer; border: none; font-family: inherit; font-size: 1rem; text-decoration: none; }
.lsdash-btn-primary { background: var(--lsdash-primary); color: #fff; }
.lsdash-btn-primary:hover { background: #4663a0; color: #fff; }
.lsdash-btn-primary[disabled] { opacity: 0.5; cursor: not-allowed; }
.lsdash-btn-block { display: block; width: 100%; text-align: center; }
.lsdash-disabled-message { padding: 1.25rem; background: #fffaf0; border: 1px solid #f5e0b8; border-radius: 8px; color: #856404; font-size: 0.95rem; }

.lsdash-coupon-history { margin-top: 0; }
.lsdash-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; margin-bottom: 0; }
.lsdash-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
.lsdash-table th { text-align: start; font-weight: 600; color: #8898aa; padding: 8px 12px; background: #f6f9fc; border-bottom: 1px solid var(--lsdash-card-border); font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; }
.lsdash-table td { padding: 12px; border-bottom: 1px solid var(--lsdash-card-border); }
.lsdash-table tr:last-child td { border-bottom: none; }
.lsdash-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.85rem; padding: 2px 6px; background: #f6f9fc; border-radius: 4px; }
.lsdash-status-pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; }
.lsdash-status-success { background: rgba(39,174,96,0.12); color: #1e8a4d; }
.lsdash-status-info    { background: rgba(83,116,185,0.12); color: var(--lsdash-primary); }
.lsdash-status-warning { background: rgba(240,173,78,0.18); color: #b06502; }
.lsdash-status-danger  { background: rgba(217,83,79,0.12); color: var(--lsdash-danger); }
.lsdash-tx-amount-pos { color: var(--lsdash-accent); font-weight: 700; }
.lsdash-tx-amount-neg { color: var(--lsdash-danger); font-weight: 700; }
.lsdash-pagination { display: flex; justify-content: center; align-items: center; gap: 1rem; margin-top: 1.5rem; font-size: 0.9rem; }
.lsdash-empty { text-align: center; padding: 2.5rem 1rem; color: #8898aa; }
.lsdash-flash { padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.5rem; font-weight: 500; }
.lsdash-flash-success { background: rgba(39,174,96,0.12); color: #1e8a4d; border: 1px solid rgba(39,174,96,0.25); }
.lsdash-flash-danger  { background: rgba(217,83,79,0.10); color: var(--lsdash-danger); border: 1px solid rgba(217,83,79,0.25); }

/* ── Guide ─────────────────────────────────────────────────────── */
.lsdash-guide ul { list-style: none; padding: 0; margin: 0; }
.lsdash-guide li { margin-bottom: 1rem; position: relative; padding-inline-start: 24px; line-height: 1.6; }
.lsdash-guide li::before { content: '\2022'; color: var(--lsdash-primary); font-weight: bold; position: absolute; inset-inline-start: 4px; top: 0; font-size: 1.2rem; line-height: 1.4; }

@keyframes lsdash-shimmer { 0% { left: -60%; } 100% { left: 140%; } }
@media (max-width: 768px) { .lsdash-card { padding: 1.5rem; } .lsdash-journey-header { flex-direction: column; align-items: flex-start; } .lsdash-membership { padding: 1.5rem; min-height: 240px; } .lsdash-level-badge { width: 90px; height: 90px; font-size: 40px; } .lsdash-progress-stats { flex-direction: column; align-items: stretch; } .lsdash-stat-item { flex-direction: row; justify-content: space-between; text-align: start; } }

/* ── Spend Credits bento (section 4 redesign) ─────────────────── */
.lsdash-spend-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1.25rem;
    margin-bottom: 2rem;
}
@media (max-width: 768px) { .lsdash-spend-grid { grid-template-columns: 1fr; } }
.lsdash-spend-option {
    display: flex;
    flex-direction: column;
    gap: 0;                /* core + panel are siblings; gap managed inside core */
    padding: 1.5rem;
    border-radius: 10px;
    border: 1px solid var(--lsdash-card-border);
    background: var(--lsdash-card-bg);
    transition: border-color 0.2s, box-shadow 0.2s;
}
.lsdash-spend-option:hover { border-color: #cdd7e4; box-shadow: 0 4px 16px rgba(0,0,0,0.06); }
/* Core holds head/title/body/cta; panel is a sibling so it cannot shift the button */
.lsdash-spend-option-core {
    flex: 1;               /* fills available space above the panel */
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}
/* flex-grow on body pushes cta to the bottom of core without margin-top:auto tricks */
.lsdash-spend-option--invoice { border-top: 3px solid var(--lsdash-accent); }
.lsdash-spend-option--coupon  { border-top: 3px solid var(--lsdash-primary); }
.lsdash-spend-option-head { display: flex; align-items: center; gap: 10px; }
.lsdash-spend-option-icon {
    width: 40px; height: 40px; border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.1rem; flex-shrink: 0;
}
.lsdash-spend-option-icon--invoice { background: rgba(39,174,96,0.12); color: var(--lsdash-accent); }
.lsdash-spend-option-icon--coupon  { background: rgba(83,116,185,0.12); color: var(--lsdash-primary); }
.lsdash-spend-option-tag {
    display: inline-flex; align-items: center; padding: 2px 10px;
    border-radius: 999px; font-size: 0.7rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: 0.04em;
}
.lsdash-spend-option-tag--invoice { background: rgba(39,174,96,0.12); color: var(--lsdash-accent); }
.lsdash-spend-option-tag--coupon  { background: rgba(83,116,185,0.12); color: var(--lsdash-primary); }
.lsdash-spend-option-title { font-size: 1.05rem; font-weight: 700; color: var(--lsdash-heading); margin: 0; }
.lsdash-spend-option-body  { font-size: 0.93rem; color: var(--lsdash-text); line-height: 1.6; margin: 0; flex-grow: 1; }
.lsdash-spend-option-body strong { color: var(--lsdash-heading); }
.lsdash-spend-option-cta   { flex-shrink: 0; }  /* button never shrinks; body grows instead */
.lsdash-btn-outline {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 0.55rem 1rem; border-radius: 6px; font-size: 0.9rem; font-weight: 600;
    text-decoration: none; border: 1px solid var(--lsdash-primary);
    background: transparent; color: var(--lsdash-primary); cursor: pointer;
    font-family: inherit; transition: background 0.15s;
}
.lsdash-btn-outline:hover { background: rgba(83,116,185,0.07); color: var(--lsdash-primary); text-decoration: none; }
.lsdash-spend-toggle-btn {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 0.6rem 1.25rem; border-radius: 6px; background: var(--lsdash-primary);
    color: #fff; font-weight: 600; cursor: pointer; border: none;
    font-family: inherit; font-size: 0.9rem; transition: background 0.15s;
}
.lsdash-spend-toggle-btn:hover { background: #4663a0; }
.lsdash-spend-toggle-btn[aria-expanded="true"] { background: #6b7280; }
.lsdash-spend-toggle-btn[aria-expanded="true"]:hover { background: #4b5563; }
.lsdash-spend-form-panel {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.38s cubic-bezier(0.23,1,0.32,1);
}
.lsdash-spend-form-inner {
    padding-top: 1.25rem;
    border-top: 1px solid var(--lsdash-card-border);
    margin-top: 0.75rem;
}
.lsdash-spend-history {
    margin-top: 1.5rem;
    padding-top: 1.5rem;
    border-top: 1px solid var(--lsdash-card-border);
}
.lsdash-spend-history h4 { margin: 0 0 1rem; font-size: 1rem; font-weight: 700; color: var(--lsdash-heading); }

/* ── Earning Rates matrix table ──────────────────────────────────── */
.lsdash-earn-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; }
.lsdash-earn-table thead th { padding: 0.7rem 1rem; background: #f6f9fc; font-size: 0.72rem; font-weight: 700; color: #8898aa; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--lsdash-card-border); white-space: nowrap; text-align: center; vertical-align: middle; }
.lsdash-earn-table thead th:first-child { border-radius: 8px 0 0 0; text-align: start; }
.lsdash-earn-table thead th:last-child  { border-radius: 0 8px 0 0; }
.lsdash-earn-table tbody tr { transition: background 0.12s; }
.lsdash-earn-table tbody tr:hover { background: #f8fafd; }
.lsdash-earn-table tbody td { padding: 0.75rem 1rem; border-bottom: 1px solid var(--lsdash-card-border); text-align: center; vertical-align: middle; }
.lsdash-earn-table tbody tr:last-child td { border-bottom: none; }
.lsdash-earn-table td:first-child { font-weight: 600; color: var(--lsdash-heading); text-align: start; }
.lsdash-earn-td-actions { text-align: center; }
.lsdash-rate-block { display: inline-block; text-align: center; line-height: 1.4; }
.lsdash-rate-title { font-size: 0.78rem; color: #adb5bd; }
.lsdash-rate-value { font-size: 0.88rem; font-weight: 600; color: var(--lsdash-heading); margin-top: 3px; }
.lsdash-earn-dash { color: #ccd1d9; font-size: 0.85rem; }

/* ── Eligible-products: trigger button + scrollable list ─────────── */
.lsdash-ep-trigger { display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-size: 0.82rem; font-weight: 600; color: var(--lsdash-primary); background: none; border: 1px solid rgba(83,116,185,0.25); border-radius: 6px; padding: 5px 12px; cursor: pointer; transition: background 0.15s, border-color 0.15s; width: max-content; }
.lsdash-ep-trigger:hover { background: rgba(83,116,185,0.07); border-color: var(--lsdash-primary); }
.lsdash-ep-trigger i { font-size: 0.8rem; }
.lsdash-ep-trigger--block { width: 100%; margin-top: 0.75rem; margin-bottom: 20px; }
.lsdash-ep-list { list-style: none; margin: 0; padding: 0; max-height: 300px; overflow-y: auto; scrollbar-width: thin; scrollbar-color: rgba(83,116,185,0.4) transparent; }
.lsdash-ep-list::-webkit-scrollbar { width: 3px; }
.lsdash-ep-list::-webkit-scrollbar-track { background: transparent; }
.lsdash-ep-list::-webkit-scrollbar-thumb { background: rgba(83,116,185,0.4); border-radius: 2px; }
.lsdash-ep-list li { display: flex; align-items: center; gap: 10px; padding: 7px 4px; font-size: 0.875rem; }
.lsdash-ep-list li::before { content: ''; width: 5px; height: 5px; min-width: 5px; border-radius: 50%; background: var(--lsdash-primary); opacity: 0.75; flex-shrink: 0; margin-top: 1px; }

/* ── Earn-rates modal — grouped product layout ───────────────────────── */
.lsdash-em-header { display: flex; flex-direction: column; gap: 0.25rem; padding: 1.25rem 1.5rem 1rem; border-bottom: 1px solid var(--lsdash-card-border); }
.lsdash-em-title-wrap { display: flex; align-items: center; gap: 0.6rem; }
.lsdash-em-title-icon { color: var(--lsdash-primary); font-size: 1rem; }
.lsdash-em-header .modal-title { font-size: 1.05rem; font-weight: 700; color: var(--lsdash-heading); margin: 0; }
.lsdash-em-subtitle { margin: 0; font-size: 0.8rem; color: #8898aa; padding-left: 1.6rem; }
.lsdash-em-body-wrap { padding: 1.25rem 1.5rem; max-height: 70vh; overflow-y: auto; scrollbar-width: thin; scrollbar-color: rgba(83,116,185,0.35) transparent; }
.lsdash-em-body-wrap::-webkit-scrollbar { width: 4px; }
.lsdash-em-body-wrap::-webkit-scrollbar-thumb { background: rgba(83,116,185,0.35); border-radius: 2px; }
.lsdash-em-section { margin-bottom: 1.5rem; }
.lsdash-em-section:last-child { margin-bottom: 0; }
.lsdash-em-section-header { display: flex; align-items: center; justify-content: space-between; padding: 0 0 0.5rem; margin-bottom: 0.5rem; border-bottom: 2px solid var(--lsdash-card-border); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.07em; color: var(--lsdash-primary); }
.lsdash-em-section-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; background: rgba(83,116,185,0.12); color: var(--lsdash-primary); font-size: 0.7rem; font-weight: 700; letter-spacing: 0; }
.lsdash-em-list { list-style: none; margin: 0; padding: 0; }
.lsdash-em-row { border-bottom: 1px solid var(--lsdash-card-border); }
.lsdash-em-row:last-child { border-bottom: none; }
.lsdash-em-row-link { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.6rem 0.5rem; text-decoration: none; color: var(--lsdash-text); border-radius: 6px; transition: background 0.13s; }
.lsdash-em-row-link:hover { background: rgba(83,116,185,0.06); color: var(--lsdash-heading); text-decoration: none; }
.lsdash-em-row-left { display: flex; align-items: center; gap: 0.55rem; min-width: 0; }
.lsdash-em-row-icon { color: var(--lsdash-primary); opacity: 0.65; font-size: 0.75rem; flex-shrink: 0; }
.lsdash-em-row-name { font-size: 0.875rem; line-height: 1.35; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.lsdash-em-row-price { display: inline-flex; align-items: center; gap: 0.35rem; flex-shrink: 0; white-space: nowrap; direction: ltr; }
.lsdash-em-row-price-sym  { font-size: 0.72rem; font-weight: 500; color: #8898aa; }
.lsdash-em-row-price-num  { font-size: 0.78rem; font-weight: 700; color: var(--lsdash-accent); }
</style>

<div class="lsdash-root">
    <div class="lsdash-container">

        {* ── Flash ───────────────────────────────────────────────── *}
        {if $lsFlash}
            <div class="lsdash-flash lsdash-flash-{$lsFlash.type|escape:'html'}">
                {$lsFlash.message}
            </div>
        {/if}

        {* ── 1. Membership card — Phase 9.3 medal redesign:
              flat fa-crown icon, no background circle, dynamic tier color
              applied directly to the icon. Synchronised with the
              ClientAreaHomepageHook widget. ─────────────────────────── *}
        <div class="lsdash-card lsdash-membership">
            {* Phase 9.9 — Tier badge icon removed entirely. The card now
               carries the tier identity through the strongly-colored tier
               name + balance line only. *}
            {if $lsHasTier}
                {if $lsTierIconUrl}
                <div class="lsdash-level-badge">
                    <img src="{$lsTierIconUrl|escape:'html'}" alt="{$lsTierName|escape:'html'}">
                </div>
                {/if}
                <div class="lsdash-level-info">
                    <h3>{$lsStrings.tier_label|escape:'html'}: <strong style="color: {$lsTierColor|escape:'html'};">{$lsTierName|escape:'html'}</strong></h3>
                    <div class="balance">{$lsStrings.balance_label|escape:'html'}: <strong>{$lsBalanceFormatted|escape:'html'}</strong></div>
                    {if $lsMemberSince}<div class="lsdash-member-since">{$lsStrings.member_since|escape:'html'}: {$lsMemberSince|escape:'html'}</div>{/if}
                </div>
            {else}
                <div class="lsdash-level-info">
                    <h3><strong>{$lsStrings.no_tier_heading|escape:'html'}</strong></h3>
                    <div class="balance">{$lsStrings.no_tier_sub|escape:'html'}</div>
                </div>
            {/if}
        </div>

        {* ── 2. Downgrade warning — Phase 9.3: Bootstrap modal trigger
              replaces the inline <details> expansion. Modal body lives
              at the bottom of this template. ─────────────────────── *}
        {if $lsHasRisk}
            <div class="lsdash-downgrade">
                <div class="lsdash-downgrade-row">
                    <div class="lsdash-downgrade-icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="lsdash-downgrade-text">{$lsRiskWarningHtml}</div>
                    <button type="button"
                            class="lsdash-stay-btn"
                            data-toggle="modal"
                            data-target="#lsdashDowngradeModal"
                            data-bs-toggle="modal"
                            data-bs-target="#lsdashDowngradeModal">
                        <i class="fas fa-shield-alt"></i> {$lsRiskStayBtn|escape:'html'}
                    </button>
                </div>
            </div>
        {/if}

        {* ── 3. Progress / roadmap ─────────────────────────────── *}
        {if $lsHasTier and $lsHasProgress}
            <div class="lsdash-card">
                <div class="lsdash-journey-header">
                    <div class="lsdash-journey-next">
                        <div class="lsdash-journey-badge" style="background: {$lsNextTierColor|escape:'html'};">
                            {if $lsIsMaxTier}<i class="fas fa-crown"></i>{else}<i class="fas fa-trophy"></i>{/if}
                        </div>
                        <div>
                            {if $lsIsMaxTier}
                                <h4>{$lsStrings.max_tier_reached|escape:'html'}</h4>
                                <strong>{$lsStrings.max_tier_sub|escape:'html'}</strong>
                            {else}
                                <h4>{$lsStrings.roadmap_title|escape:'html'}</h4>
                                <strong>{$lsStrings.next_tier_label|escape:'html'}: {$lsNextTierName|escape:'html'}</strong>
                            {/if}
                        </div>
                    </div>
                </div>

                {* ── Phase 9.7 — Dual-metric tracks (spend + wallet) ──
                   Renders TWO progress tracks regardless of max-tier
                   state. The "winning" metric (the one currently granting
                   the tier) is styled with the accent border + checkmark
                   badge. At max tier both bars are pinned to 100% with
                   a gold tint instead of being hidden. ────────────── *}
                {if $lsHasBreakdown}
                    {* ── Phase 9.14 — Journey-roadmap redesign ────────────
                       Reference: spCustomDomainReseller `.spdr-milestones-
                       container` + `.spdr-progress-journey-*` patterns.
                       Each track now renders the FULL tier roadmap with
                       per-tier checkpoints (color dot + name + threshold
                       label) rather than a single fill-to-next-tier bar.
                       Achieved milestones turn green; the current tier is
                       emphasised with a glowing ring; the winning track
                       gets the accent border + checkmark badge. ────── *}
                    <div class="lsdash-tracks lsdash-tracks-journey">

                        {* —— Spending journey —— *}
                        <div class="lsdash-journey lsdash-track {if $lsBreakdownWinner eq 'purchase'}is-active{/if}">
                            <div class="lsdash-journey-head">
                                <div class="lsdash-journey-icon"><i class="fas fa-coins"></i></div>
                                <div class="lsdash-journey-titles">
                                    <span class="lsdash-journey-title">{$lsStrings.track_spend_title|escape:'html'}</span>
                                    {if $lsBreakdownWinner eq 'purchase'}
                                        <span class="lsdash-track-badge is-active"><i class="fas fa-check-circle"></i> {$lsStrings.track_winner_badge|escape:'html'}</span>
                                    {elseif $lsShowWalletTrack}
                                        {* Only show the "OR" alternative badge when a wallet
                                           track actually exists to be the alternative. *}
                                        <span class="lsdash-track-badge is-alt">{$lsStrings.track_or_divider|escape:'html'}</span>
                                    {/if}
                                </div>
                            </div>

                            {* Milestones-on-bar: absolutely positioned markers
                               so each tier sits at its (threshold / max) ratio. *}
                            <div class="lsdash-journey-bar-wrap">
                                <div class="lsdash-journey-bar">
                                    <div class="lsdash-journey-fill" style="width: {$lsBreakdownSpendBarWidth|default:0}%;"></div>
                                    {foreach $lsMilestones as $m}
                                        <div class="lsdash-journey-marker
                                                    {if $m->achieved}is-achieved{/if}
                                                    {if $m->is_current}is-current{/if}"
                                             style="{if $lsIsRtl}right{else}left{/if}: {$m->position}%;"
                                             data-tier-color="{$m->color|escape:'html'}">
                                            <span class="dot" style="background: {$m->color|escape:'html'};"></span>
                                            
                                            <span class="lsdash-journey-label">
                                                <strong class="level-name">{$m->name|escape:'html'}</strong>
                                                {*
                                                <span class="level-thr">{$m->threshold_formatted|escape:'html'}</span>
                                                *}
                                            </span>
                                            
                                        </div>
                                    {/foreach}
                                </div>
                            </div>

                            <div class="lsdash-track-stats">
                                <div class="lsdash-track-stat">
                                    <span class="label">{$lsStrings.track_metric_current|escape:'html'}</span>
                                    <span class="value">{$lsBreakdownSpendCurrent|escape:'html'}</span>
                                </div>
                                <div class="lsdash-track-stat">
                                    <span class="label">{$lsStrings.track_metric_target|escape:'html'}</span>
                                    <span class="value">{$lsBreakdownSpendTarget|escape:'html'}</span>
                                </div>
                                {if !$lsBreakdownIsMax}
                                    <div class="lsdash-track-stat">
                                        <span class="label">{$lsStrings.track_metric_needed|escape:'html'}</span>
                                        <span class="value highlight">{$lsBreakdownSpendShort|escape:'html'}</span>
                                    </div>
                                {/if}
                            </div>

                            {if $lsBreakdownWinner eq 'purchase'}
                                <p class="lsdash-track-caption">{$lsStrings.track_active_path|escape:'html'}</p>
                            {else}
                                <p class="lsdash-track-caption">{$lsStrings.track_alt_path|escape:'html'}</p>
                            {/if}
                        </div>

                        {* Phase 9.16 — OR divider + wallet journey render only
                           when at least one active tier permits the wallet
                           shortcut. When the admin has disabled it globally,
                           the spend track is the entire roadmap. *}
                        {if $lsShowWalletTrack}
                        <div class="lsdash-track-or"><span>{$lsStrings.track_or_divider|escape:'html'}</span></div>

                        {* —— Wallet journey —— *}
                        <div class="lsdash-journey lsdash-track {if $lsBreakdownWinner eq 'wallet_shortcut'}is-active{/if}">
                            <div class="lsdash-journey-head">
                                <div class="lsdash-journey-icon"><i class="fas fa-wallet"></i></div>
                                <div class="lsdash-journey-titles">
                                    <span class="lsdash-journey-title">{$lsStrings.track_wallet_title|escape:'html'}</span>
                                    {if $lsBreakdownWinner eq 'wallet_shortcut'}
                                        <span class="lsdash-track-badge is-active"><i class="fas fa-check-circle"></i> {$lsStrings.track_winner_badge|escape:'html'}</span>
                                    {elseif !$lsBreakdownWalletEnabled and !$lsBreakdownIsMax}
                                        <span class="lsdash-track-badge is-disabled"><i class="fas fa-ban"></i> {$lsStrings.track_wallet_disabled|escape:'html'}</span>
                                    {else}
                                        <span class="lsdash-track-badge is-alt">{$lsStrings.track_or_divider|escape:'html'}</span>
                                    {/if}
                                </div>
                            </div>

                            <div class="lsdash-journey-bar-wrap">
                                <div class="lsdash-journey-bar">
                                    <div class="lsdash-journey-fill" style="width: {$lsBreakdownWalletBarWidth|default:0}%;"></div>
                                    {foreach $lsMilestones as $m}
                                        <div class="lsdash-journey-marker
                                                    {if $m->achieved_by_wallet and $m->wallet_shortcut}is-achieved{/if}
                                                    {if $m->is_current}is-current{/if}
                                                    {if !$m->wallet_shortcut}is-wallet-off{/if}"
                                             style="{if $lsIsRtl}right{else}left{/if}: {$m->position}%;"
                                             data-tier-color="{$m->color|escape:'html'}">
                                            <span class="dot" style="background: {$m->color|escape:'html'};"></span>
                                            <span class="lsdash-journey-label">
                                                <strong class="level-name">{$m->name|escape:'html'}</strong>
                                                {*
                                                <span class="level-thr">{$m->threshold_formatted|escape:'html'}</span>
                                                *}
                                            </span>
                                        </div>
                                    {/foreach}
                                </div>
                            </div>

                            <div class="lsdash-track-stats">
                                <div class="lsdash-track-stat">
                                    <span class="label">{$lsStrings.track_metric_current|escape:'html'}</span>
                                    <span class="value">{$lsBreakdownWalletCurrent|escape:'html'}</span>
                                </div>
                                <div class="lsdash-track-stat">
                                    <span class="label">{$lsStrings.track_metric_target|escape:'html'}</span>
                                    <span class="value">{$lsBreakdownWalletTarget|escape:'html'}</span>
                                </div>
                                {if !$lsBreakdownIsMax}
                                    <div class="lsdash-track-stat">
                                        <span class="label">{$lsStrings.track_metric_needed|escape:'html'}</span>
                                        <span class="value highlight">{$lsBreakdownWalletShort|escape:'html'}</span>
                                    </div>
                                {/if}
                            </div>

                            {if $lsBreakdownWinner eq 'wallet_shortcut'}
                                <p class="lsdash-track-caption">{$lsStrings.track_active_path|escape:'html'}</p>
                            {elseif !$lsBreakdownWalletEnabled and !$lsBreakdownIsMax}
                                <p class="lsdash-track-caption">{$lsStrings.track_wallet_disabled|escape:'html'}</p>
                            {else}
                                <p class="lsdash-track-caption">{$lsStrings.track_alt_path|escape:'html'}</p>
                            {/if}
                        </div>
                        {/if}{* /lsShowWalletTrack — Phase 9.16 *}
                    </div>

                    {if $lsBreakdownIsMax}
                        <div class="lsdash-max-caption"><i class="fas fa-crown"></i> {$lsStrings.track_max_caption|escape:'html'}</div>
                    {/if}

                    {* ── Phase 9.10 — explicit "How to upgrade" CTA ────
                       Two side-by-side option cards that spell out
                       exactly what action grows each metric. Shown for
                       every non-max client; for max clients the section
                       is suppressed (no upgrade to pursue). ────────── *}
                    {if !$lsBreakdownIsMax}
                        <div class="lsdash-upgrade-actions">
                            <h3 class="lsdash-upgrade-title">
                                <i class="fas fa-bullseye"></i>
                                {$lsStrings.upgrade_title|escape:'html'}
                            </h3>
                            <div class="lsdash-upgrade-grid">
                                {* Option A — spend more *}
                                <div class="lsdash-upgrade-option {if $lsBreakdownWinner eq 'purchase'}is-current{/if}">
                                    {* "Option A" only makes sense when "Option B" (wallet)
                                       is also shown; otherwise spend is the sole path. *}
                                    {if $lsShowWalletTrack}
                                    <span class="option-tag">{$lsStrings.upgrade_option_a|escape:'html'}</span>
                                    {/if}
                                    <div class="option-title">{$lsStrings.upgrade_spend_title|escape:'html'}</div>
                                    <div class="option-body">{$lsUpgradeSpendBody}</div>
                                    <p class="lsdash-upgrade-how-intro">{$lsUpgradeSpendHowIntro|escape:'html'}</p>
                                    <ul class="lsdash-upgrade-how-list">
                                        <li><i class="fas fa-check-circle"></i> {$lsStrings.upgrade_spend_how_buy|escape:'html'}</li>
                                        <li><i class="fas fa-check-circle"></i> {$lsStrings.upgrade_spend_how_renew|escape:'html'}</li>
                                    </ul>
                                </div>

                                {* Phase 9.16 — Option B + the OR divider hide
                                   entirely when wallet shortcut is globally
                                   off. Spend becomes the only upgrade path. *}
                                {if $lsShowWalletTrack}
                                <div class="lsdash-upgrade-or"><span>{$lsStrings.track_or_divider|escape:'html'}</span></div>

                                {* Option B — top up wallet *}
                                <div class="lsdash-upgrade-option {if $lsBreakdownWinner eq 'wallet_shortcut'}is-current{/if} {if !$lsBreakdownWalletEnabled}is-disabled{/if}">
                                    <span class="option-tag">{$lsStrings.upgrade_option_b|escape:'html'}</span>
                                    <div class="option-title">{$lsStrings.upgrade_wallet_title|escape:'html'}</div>
                                    <div class="option-body">
                                        {if $lsBreakdownWalletEnabled}
                                            {$lsUpgradeWalletBody}
                                        {else}
                                            {$lsStrings.track_wallet_disabled|escape:'html'}
                                        {/if}
                                    </div>
                                    <div class="option-cta">
                                        <a href="clientarea.php?action=addfunds"><i class="fas fa-wallet"></i> {$lsStrings.upgrade_wallet_cta|escape:'html'}</a>
                                    </div>
                                </div>
                                {/if}
                            </div>
                        </div>
                    {/if}

                    {if !$lsBreakdownIsMax and $lsWalletShortcut}
                        <div class="lsdash-wallet-note">{$lsWalletShortcut}</div>
                    {/if}
                {/if}
            </div>
        {/if}

        {* ── 3.5. Earning Rates Overview ──────────────────────────── *}
        {if $lsHasEarnRates}
        <div class="lsdash-card">
            <h2 class="lsdash-card-title">
                <i class="fas fa-percentage"></i>
                {$lsStrings.earn_rates_title|escape:'html'}
            </h2>
            <p style="color:#8898aa;margin:-1.5rem 0 1.75rem;font-size:0.95rem;">
                {$lsStrings.earn_rates_sub|escape:'html'}
            </p>
            <div class="lsdash-table-wrap">
                <table class="lsdash-earn-table">
                    <thead>
                        <tr>
                            <th>{$lsStrings.earn_group_col|escape:'html'}</th>
                            {foreach $lsEarnTiers as $th}
                            <th style="color:{$th->color|escape:'html'};">{$th->name|escape:'html'}</th>
                            {/foreach}
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach $lsEarnRates as $group}
                        <tr>
                            <td>{$group->group_name|escape:'html'}</td>
                            {foreach $group->tiers as $tier}
                            <td>
                                {if $tier->has_row}
                                <div class="lsdash-rate-block">
                                    <div class="lsdash-rate-title">{$lsStrings.earn_label_buy|escape:'html'} / {$lsStrings.earn_label_renew|escape:'html'}</div>
                                    <div class="lsdash-rate-value">{$tier->buy_fmt|escape:'html'} / {$tier->renew_fmt|escape:'html'}</div>
                                </div>
                                {else}
                                <span class="lsdash-earn-dash">—</span>
                                {/if}
                            </td>
                            {/foreach}
                            <td class="lsdash-earn-td-actions">
                                {if $group->item_count gt 0}
                                <button type="button"
                                        class="lsdash-ep-trigger"
                                        style="margin:0;"
                                        data-toggle="modal" data-target="#ls-earn-modal"
                                        data-bs-toggle="modal" data-bs-target="#ls-earn-modal"
                                        data-group="{$group->group_name|escape:'html'}"
                                        data-items="{$group->items_json|escape:'html'}"
                                        onclick="lsdashShowEarnModal(this)">
                                    <i class="fas fa-list"></i>
                                    {$lsStrings.earn_view_products|escape:'html'}
                                </button>
                                {/if}
                            </td>
                        </tr>
                        {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
        {/if}

        {* ── 4. Ways to Spend Your Credits ─────────────────────── *}
        <div class="lsdash-card">
            <h2 class="lsdash-card-title">
                <i class="fas fa-coins"></i>
                {$lsStrings.spend_section_title|escape:'html'}
            </h2>
            <p style="color:#8898aa;margin:-1.5rem 0 1.75rem;font-size:0.95rem;">
                {$lsStrings.spend_section_sub|escape:'html'}
            </p>

            <div class="lsdash-spend-grid">

                {* —— Option A: Direct Invoice Payment —— *}
                <div class="lsdash-spend-option lsdash-spend-option--invoice">
                    <div class="lsdash-spend-option-core">
                        <div class="lsdash-spend-option-head">
                            <div class="lsdash-spend-option-icon lsdash-spend-option-icon--invoice">
                                <i class="fas fa-file-invoice-dollar"></i>
                            </div>
                            <span class="lsdash-spend-option-tag lsdash-spend-option-tag--invoice">
                                {$lsStrings.spend_option_a_tag|escape:'html'}
                            </span>
                        </div>
                        <h3 class="lsdash-spend-option-title">
                            {$lsStrings.spend_option_a_title|escape:'html'}
                        </h3>
                        <p class="lsdash-spend-option-body">
                            {$lsStrings.spend_option_a_body}
                        </p>
                        <div class="lsdash-spend-option-cta">
                            <a href="clientarea.php?action=invoices" class="lsdash-btn-outline">
                                <i class="fas fa-file-invoice"></i>
                                {$lsStrings.spend_option_a_cta|escape:'html'}
                            </a>
                        </div>
                    </div>
                </div>

                {* —— Option B: Generate Discount Code —— *}
                <div class="lsdash-spend-option lsdash-spend-option--coupon">
                    {* Core: head/title/body/cta — panel is a sibling so the button never shifts *}
                    <div class="lsdash-spend-option-core">
                        <div class="lsdash-spend-option-head">
                            <div class="lsdash-spend-option-icon lsdash-spend-option-icon--coupon">
                                <i class="fas fa-ticket-alt"></i>
                            </div>
                            <span class="lsdash-spend-option-tag lsdash-spend-option-tag--coupon">
                                {$lsStrings.spend_option_b_tag|escape:'html'}
                            </span>
                        </div>
                        <h3 class="lsdash-spend-option-title">
                            {$lsStrings.spend_option_b_title|escape:'html'}
                        </h3>
                        <p class="lsdash-spend-option-body">
                            {$lsStrings.spend_option_b_body}
                        </p>

                        {if !$lsCouponCanIssue}
                            <div class="lsdash-disabled-message">
                                {$lsCouponDisabledMessage|escape:'html'}
                            </div>
                        {else}
                            <div class="lsdash-spend-option-cta">
                                <button type="button"
                                        class="lsdash-spend-toggle-btn"
                                        id="lsdash-coupon-toggle"
                                        aria-expanded="false"
                                        aria-controls="lsdash-coupon-panel"
                                        data-open-text="{$lsStrings.spend_create_code_btn|escape:'html'}"
                                        data-close-text="{$lsStrings.spend_cancel_code_btn|escape:'html'}"
                                        onclick="lsdashToggleCouponForm(this)">
                                    <i class="fas fa-plus-circle" id="lsdash-coupon-toggle-icon"></i>
                                    <span id="lsdash-coupon-toggle-label">{$lsStrings.spend_create_code_btn|escape:'html'}</span>
                                </button>
                            </div>
                        {/if}
                    </div>{* /lsdash-spend-option-core *}

                    {* Collapsible form panel — sibling of core, expands below button without shifting it *}
                    {if $lsCouponCanIssue}
                    <div class="lsdash-spend-form-panel" id="lsdash-coupon-panel" aria-hidden="true">
                        <div class="lsdash-spend-form-inner">
                                <div class="lsdash-coupon-stats">
                                    <div class="lsdash-coupon-stats-row">
                                        <span class="label">{$lsStrings.balance_label|escape:'html'}</span>
                                        <span class="value">{$lsBalanceFormatted|escape:'html'}</span>
                                    </div>
                                    <div class="lsdash-coupon-stats-row">
                                        <span class="label">{$lsStrings.coupon_min_label|escape:'html'}</span>
                                        <span class="value">{$lsCouponMinAmount|escape:'html'}</span>
                                    </div>
                                    <div class="lsdash-coupon-stats-row">
                                        <span class="label">{$lsStrings.coupon_lifetime_label|escape:'html'}</span>
                                        <span class="value">{$lsStrings.coupon_lifetime_value|escape:'html'}</span>
                                    </div>
                                </div>
                                {if $lsHasEligibleProducts}
                                <button type="button" class="lsdash-ep-trigger lsdash-ep-trigger--block"
                                        data-toggle="modal" data-target="#ls-ep-modal"
                                        data-bs-toggle="modal" data-bs-target="#ls-ep-modal"
                                        data-items="{$lsEligibleProductsJson|escape:'html'}"
                                        onclick="lsdashShowEpModal(this)">
                                    <i class="fas fa-tags"></i> {$lsStrings.eligible_services_btn|escape:'html'}
                                </button>
                                {/if}
                                <form method="post" action="{$lsCouponActionUrl|escape:'html'}">
                                    <input type="hidden" name="token" value="{$lsCsrfToken|escape:'html'}">
                                    <div style="margin-bottom: 1rem;">
                                        <label for="lsdash-coupon-amount" style="display:block; margin-bottom: 0.5rem; font-weight: 600;">{$lsStrings.coupon_amount_label|escape:'html'}</label>
                                        <input type="number"
                                               id="lsdash-coupon-amount"
                                               name="amount"
                                               class="lsdash-input"
                                               min="{$lsCouponMinRaw}"
                                               max="{$lsCouponMaxRaw}"
                                               step="0.01"
                                               required
                                               placeholder="{$lsCouponMinAmount|escape:'html'}">
                                    </div>
                                    <div class="lsdash-coupon-warning-box">{$lsStrings.coupon_warning}</div>
                                    <label class="lsdash-checkbox-row">
                                        <input type="checkbox" name="confirm" value="1" required>
                                        <span>{$lsStrings.coupon_confirm|escape:'html'}</span>
                                    </label>
                                    <button type="submit" class="lsdash-btn lsdash-btn-primary lsdash-btn-block">
                                        <i class="fas fa-ticket-alt"></i> {$lsStrings.coupon_submit|escape:'html'}
                                    </button>
                                </form>
                            </div>
                        </div>
                    {/if}
                </div>

            </div>{* /lsdash-spend-grid *}

            {* —— Coupon history — shown below the bento grid —— *}
            {if $lsCouponCanIssue}
                <div class="lsdash-spend-history">
                    <h4>{$lsStrings.coupon_history_title|escape:'html'}</h4>
                    {if $lsCouponHasHistory}
                        <div class="lsdash-table-wrap">
                        <table class="lsdash-table">
                            <thead>
                                <tr>
                                    <th>{$lsStrings.col_code|escape:'html'}</th>
                                    <th>{$lsStrings.col_amount|escape:'html'}</th>
                                    <th>{$lsStrings.col_status|escape:'html'}</th>
                                </tr>
                            </thead>
                            <tbody>
                            {foreach $lsCouponHistory as $c}
                                <tr>
                                    <td><span class="lsdash-code">{$c->code|escape:'html'}</span></td>
                                    <td>{$c->amount_formatted|escape:'html'}</td>
                                    <td><span class="lsdash-status-pill lsdash-status-{$c->status_class|escape:'html'}">{$c->status_label|escape:'html'}</span></td>
                                </tr>
                            {/foreach}
                            </tbody>
                        </table>
                        </div>
                    {else}
                        <div class="lsdash-empty">{$lsStrings.coupon_no_codes|escape:'html'}</div>
                    {/if}
                </div>
            {/if}

            {* Eligible services modal — Bootstrap native *}
            {if $lsHasEligibleProducts}
            <div class="modal fade" id="ls-ep-modal" tabindex="-1" role="dialog"
                 aria-labelledby="ls-ep-modal-title">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header lsdash-em-header">
                            <div class="lsdash-em-title-wrap">
                                <i class="fas fa-tags lsdash-em-title-icon"></i>
                                <h4 class="modal-title" id="ls-ep-modal-title">
                                    {$lsStrings.eligible_services_title|escape:'html'}
                                </h4>
                            </div>
                            <p class="lsdash-em-subtitle" id="ls-ep-modal-subtitle"></p>
                        </div>
                        <div class="modal-body lsdash-em-body-wrap">
                            <div class="lsdash-em-body" id="ls-ep-modal-body"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default"
                                    data-dismiss="modal" data-bs-dismiss="modal">
                                {$lsModalClose|escape:'html'}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            {/if}

            {* Earning rates "View Products" modal — populated by JS *}
            {if $lsHasEarnRates}
            <div class="modal fade" id="ls-earn-modal" tabindex="-1" role="dialog"
                 aria-labelledby="ls-earn-modal-title">
                <div class="modal-dialog modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header lsdash-em-header">
                            <div class="lsdash-em-title-wrap">
                                <i class="fas fa-layer-group lsdash-em-title-icon"></i>
                                <h4 class="modal-title" id="ls-earn-modal-title"></h4>
                            </div>
                            <p class="lsdash-em-subtitle" id="ls-earn-modal-subtitle"></p>
                        </div>
                        <div class="modal-body lsdash-em-body-wrap">
                            <div class="lsdash-em-body" id="ls-earn-modal-body"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default"
                                    data-dismiss="modal" data-bs-dismiss="modal">
                                {$lsModalClose|escape:'html'}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            {/if}

        </div>

        {* ── 5. Active buckets ─────────────────────────────────── *}
        {* Phase 15 — gated by the admin "Show Active Credits" toggle
           (lsShowBuckets); hidden by default. *}
        {if $lsShowBuckets and $lsHasBuckets}
            <div class="lsdash-card">
                <h2 class="lsdash-card-title"><i class="fas fa-coins"></i> {$lsStrings.buckets_title|escape:'html'}</h2>
                <div class="lsdash-table-wrap">
                <table class="lsdash-table">
                    <thead>
                        <tr>
                            <th>{$lsStrings.col_remaining|escape:'html'}</th>
                            <th>{$lsStrings.col_expires|escape:'html'}</th>
                            <th>{$lsStrings.col_source|escape:'html'}</th>
                        </tr>
                    </thead>
                    <tbody>
                    {foreach $lsBuckets as $b}
                        <tr>
                            <td><strong>{$b->remaining_formatted|escape:'html'}</strong></td>
                            <td>
                                {if $b->expires_at}
                                    <span style="color:#666;font-size:0.85rem;">{$b->expires_at|escape:'html'}</span>
                                    <div style="color:#8898aa;font-size:0.75rem;">{$b->expires_label|escape:'html'}</div>
                                {else}
                                    <span class="lsdash-status-pill lsdash-status-info">{$lsStrings.never|escape:'html'}</span>
                                {/if}
                            </td>
                            <td>{$b->source_label|escape:'html'}</td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                </div>
            </div>
        {/if}

        {* ── 6. Transaction history ────────────────────────────── *}
        <div class="lsdash-card">
            <h2 class="lsdash-card-title"><i class="fas fa-history"></i> {$lsStrings.history_title|escape:'html'}</h2>
            {if $lsHasTransactions}
                <div class="lsdash-table-wrap">
                <table class="lsdash-table">
                    <thead>
                        <tr>
                            <th>{$lsStrings.col_date|escape:'html'}</th>
                            <th>{$lsStrings.col_type|escape:'html'}</th>
                            <th>{$lsStrings.col_amount|escape:'html'}</th>
                            <th>{$lsStrings.col_source|escape:'html'}</th>
                            <th>{$lsStrings.col_description|escape:'html'}</th>
                        </tr>
                    </thead>
                    <tbody>
                    {foreach $lsTransactions as $t}
                        <tr>
                            <td><span style="color:#666;font-size:0.85rem;">{$t->created_at|escape:'html'}</span></td>
                            <td><span class="lsdash-status-pill lsdash-status-{$t->type_class|escape:'html'}">{$t->type_label|escape:'html'}</span></td>
                            <td>
                                {if $t->is_positive}
                                    <span class="lsdash-tx-amount-pos">+ {$t->amount_formatted|escape:'html'}</span>
                                {else}
                                    <span class="lsdash-tx-amount-neg">− {$t->amount_formatted|escape:'html'}</span>
                                {/if}
                            </td>
                            <td>{$t->source_label|escape:'html'}</td>
                            <td style="color:#8898aa; max-width: 280px;">{$t->description|escape:'html'}</td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                </div>

                {if $lsPageCount > 1}
                    <div class="lsdash-pagination">
                        {if $lsPrevPage}
                            <a href="{$lsActionUrl|escape:'html'}&page={$lsPrevPage}" class="lsdash-btn" style="background:#f6f9fc;color:var(--lsdash-text);">{$lsStrings.prev|escape:'html'}</a>
                        {/if}
                        <span style="color:#8898aa;">{$lsStrings.page_x_of_y|replace:'{page}':$lsPage|replace:'{pages}':$lsPageCount}</span>
                        {if $lsNextPage}
                            <a href="{$lsActionUrl|escape:'html'}&page={$lsNextPage}" class="lsdash-btn" style="background:#f6f9fc;color:var(--lsdash-text);">{$lsStrings.next|escape:'html'}</a>
                        {/if}
                    </div>
                {/if}
            {else}
                <div class="lsdash-empty">{$lsStrings.no_transactions|escape:'html'}</div>
            {/if}
        </div>

        {* ── 7. Guide ──────────────────────────────────────────── *}
        <div class="lsdash-card lsdash-guide">
            <h2 class="lsdash-card-title"><i class="fas fa-book-open"></i> {$lsStrings.guide_title|escape:'html'}</h2>
            <ul>
                <li>{$lsStrings.guide_rule_1}</li>
                <li>{$lsStrings.guide_rule_2}</li>
                <li>{$lsStrings.guide_rule_3}</li>
                <li>{$lsStrings.guide_rule_4}</li>
            </ul>
        </div>

    </div>
</div>

<script>
function lsdashShowEarnModal(btn) {
    var groupName  = btn.getAttribute('data-group') || '';
    var raw        = btn.getAttribute('data-items') || '{}';
    var currSym    = '{$lsCurrencySymbol|escape:'javascript'}';
    var grouped;
    try { grouped = JSON.parse(raw); } catch(e) { grouped = {}; }

    var SENTINEL_LABELS = {
        '__addons__': '{$lsStrings.earn_modal_group_addons|escape:'javascript'}',
        '__tlds__':   '{$lsStrings.earn_modal_group_tlds|escape:'javascript'}'
    };
    var SENTINEL_ICONS = {
        '__addons__': 'fas fa-puzzle-piece',
        '__tlds__':   'fas fa-globe'
    };

    var titleEl    = document.getElementById('ls-earn-modal-title');
    var subtitleEl = document.getElementById('ls-earn-modal-subtitle');
    var bodyEl     = document.getElementById('ls-earn-modal-body');

    if (titleEl) titleEl.textContent = groupName;
    if (!bodyEl) return;
    bodyEl.innerHTML = '';

    var categories = Object.keys(grouped);
    if (categories.length === 0) return;

    var total = 0;
    categories.forEach(function(cat) { total += (grouped[cat] || []).length; });
    if (subtitleEl) {
        subtitleEl.textContent = total + ' {$lsStrings.earn_modal_product_count_suffix|escape:'javascript'}';
    }

    categories.forEach(function(cat) {
        var items = grouped[cat] || [];
        if (items.length === 0) return;

        var label    = SENTINEL_LABELS[cat] || cat;
        var iconCls  = SENTINEL_ICONS[cat]  || 'fas fa-box';

        // Section
        var section = document.createElement('div');
        section.className = 'lsdash-em-section';

        // Header
        var header = document.createElement('div');
        header.className = 'lsdash-em-section-header';
        var headText = document.createElement('span');
        headText.textContent = label;
        var badge = document.createElement('span');
        badge.className = 'lsdash-em-section-badge';
        badge.textContent = items.length;
        header.appendChild(headText);
        header.appendChild(badge);
        section.appendChild(header);

        // Row list — one product per row
        var list = document.createElement('ul');
        list.className = 'lsdash-em-list';

        items.forEach(function(item) {
            var li = document.createElement('li');
            li.className = 'lsdash-em-row';

            var anchor = document.createElement('a');
            anchor.href = item.url || '#';
            anchor.className = 'lsdash-em-row-link';
            anchor.target = '_blank';
            anchor.rel = 'noopener';

            var left = document.createElement('span');
            left.className = 'lsdash-em-row-left';

            var icon = document.createElement('i');
            icon.className = iconCls + ' lsdash-em-row-icon';

            var name = document.createElement('span');
            name.className = 'lsdash-em-row-name';
            name.textContent = item.name || '';

            left.appendChild(icon);
            left.appendChild(name);
            anchor.appendChild(left);

            if (item.price != null && item.price > 0) {
                var priceWrap = document.createElement('span');
                priceWrap.className = 'lsdash-em-row-price';

                var num = parseFloat(item.price);
                var formatted = Math.round(num).toLocaleString('en-US');

                var symEl = document.createElement('span');
                symEl.className = 'lsdash-em-row-price-sym';
                symEl.textContent = currSym;

                var numEl = document.createElement('span');
                numEl.className = 'lsdash-em-row-price-num';
                numEl.textContent = formatted;

                priceWrap.appendChild(symEl);
                priceWrap.appendChild(numEl);
                anchor.appendChild(priceWrap);
            }

            li.appendChild(anchor);
            list.appendChild(li);
        });

        section.appendChild(list);
        bodyEl.appendChild(section);
    });
}

function lsdashShowEpModal(btn) {
    var raw     = btn.getAttribute('data-items') || '{}';
    var currSym = '{$lsCurrencySymbol|escape:'javascript'}';
    var grouped;
    try { grouped = JSON.parse(raw); } catch(e) { grouped = {}; }

    var subtitleEl = document.getElementById('ls-ep-modal-subtitle');
    var bodyEl     = document.getElementById('ls-ep-modal-body');
    if (!bodyEl) return;
    bodyEl.innerHTML = '';

    var categories = Object.keys(grouped);
    if (categories.length === 0) return;

    var total = 0;
    categories.forEach(function(cat) { total += (grouped[cat] || []).length; });
    if (subtitleEl) {
        subtitleEl.textContent = total + ' {$lsStrings.earn_modal_product_count_suffix|escape:'javascript'}';
    }

    categories.forEach(function(cat) {
        var items = grouped[cat] || [];
        if (items.length === 0) return;

        var section = document.createElement('div');
        section.className = 'lsdash-em-section';

        var header = document.createElement('div');
        header.className = 'lsdash-em-section-header';
        var headText = document.createElement('span');
        headText.textContent = cat;
        var badge = document.createElement('span');
        badge.className = 'lsdash-em-section-badge';
        badge.textContent = items.length;
        header.appendChild(headText);
        header.appendChild(badge);
        section.appendChild(header);

        var list = document.createElement('ul');
        list.className = 'lsdash-em-list';

        items.forEach(function(item) {
            var li = document.createElement('li');
            li.className = 'lsdash-em-row';

            var anchor = document.createElement('a');
            anchor.href = item.url || '#';
            anchor.className = 'lsdash-em-row-link';
            anchor.target = '_blank';
            anchor.rel = 'noopener';

            var left = document.createElement('span');
            left.className = 'lsdash-em-row-left';

            var icon = document.createElement('i');
            icon.className = 'fas fa-box lsdash-em-row-icon';

            var name = document.createElement('span');
            name.className = 'lsdash-em-row-name';
            name.textContent = item.name || '';

            left.appendChild(icon);
            left.appendChild(name);
            anchor.appendChild(left);

            if (item.price != null && item.price > 0) {
                var priceWrap = document.createElement('span');
                priceWrap.className = 'lsdash-em-row-price';

                var num = parseFloat(item.price);
                var formatted = Math.round(num).toLocaleString('en-US');

                var symEl = document.createElement('span');
                symEl.className = 'lsdash-em-row-price-sym';
                symEl.textContent = currSym;

                var numEl = document.createElement('span');
                numEl.className = 'lsdash-em-row-price-num';
                numEl.textContent = formatted;

                priceWrap.appendChild(symEl);
                priceWrap.appendChild(numEl);
                anchor.appendChild(priceWrap);
            }

            li.appendChild(anchor);
            list.appendChild(li);
        });

        section.appendChild(list);
        bodyEl.appendChild(section);
    });
}

function lsdashToggleCouponForm(btn) {
    var panel  = document.getElementById('lsdash-coupon-panel');
    var icon   = document.getElementById('lsdash-coupon-toggle-icon');
    var label  = document.getElementById('lsdash-coupon-toggle-label');
    var isOpen = btn.getAttribute('aria-expanded') === 'true';

    if (isOpen) {
        panel.style.maxHeight = '0';
        btn.setAttribute('aria-expanded', 'false');
        panel.setAttribute('aria-hidden', 'true');
        icon.className = 'fas fa-plus-circle';
        if (label) label.textContent = btn.getAttribute('data-open-text') || label.textContent;
    } else {
        /* Measure scrollHeight while panel is still collapsed for an accurate transition end */
        var inner = panel.querySelector('.lsdash-spend-form-inner');
        panel.style.maxHeight = (inner ? inner.scrollHeight + 40 : 600) + 'px';
        btn.setAttribute('aria-expanded', 'true');
        panel.setAttribute('aria-hidden', 'false');
        icon.className = 'fas fa-minus-circle';
        if (label) label.textContent = btn.getAttribute('data-close-text') || label.textContent;
        /* Smooth-scroll panel into view on mobile */
        if (window.innerWidth <= 768) {
            setTimeout(function() { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 60);
        }
    }
}
</script>

{* ── Phase 9.3: Bootstrap downgrade modal ───────────────────────────────
   - Triggered by the "Stay {tier}" button in the downgrade warning section.
   - Dual-attribute markup (`data-toggle` + `data-bs-toggle`) so the modal
     works on both Bootstrap 3 (Lagom 2) and Bootstrap 5 (Six, Twenty-One,
     custom themes).
   - All copy lang-driven via $lsModal* and $lsStrings.* placeholders.
*}
{if $lsHasRisk}
    <div class="modal fade" id="lsdashDowngradeModal" tabindex="-1" role="dialog"
         aria-labelledby="lsdashDowngradeModalLabel" aria-hidden="true"
         dir="{$lsDirection}">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                {* Phase 9.15 — Top-right `×` button removed. Positioning
                   was inconsistent across BS3 (Lagom 2) and BS5 themes,
                   and the modal footer already carries an explicit
                   localized Close button. *}
                <div class="modal-header">
                    <h4 class="modal-title" id="lsdashDowngradeModalLabel">
                        <i class="fas fa-shield-alt"></i> {$lsModalTitle|escape:'html'}
                    </h4>
                </div>
                <div class="modal-body">
                    {* Phase 11.1 — Path-aware dynamic recommendations.
                       Three blocks rendered in order:
                         1. Intro paragraph — why this warning fires,
                            tailored to qualification path.
                         2. Action bullets — ordered so the action that
                            matches the user's current path comes first.
                         3. Status block — verifiable live numbers
                            (current spend, wallet, deadline date). *}
                    {if $lsRiskKeepRecommendation}
                        <p>{$lsRiskKeepRecommendation.intro_html}</p>
                        <ul>
                            {foreach from=$lsRiskKeepRecommendation.bullets_html item=bullet}
                                <li>{$bullet}</li>
                            {/foreach}
                        </ul>
                        <hr style="margin:14px 0;">
                        <div style="font-size:13px; color:#64748b; line-height:1.75;">
                            {foreach from=$lsRiskKeepRecommendation.status_html item=line}
                                <div>{$line}</div>
                            {/foreach}
                        </div>
                    {/if}
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default"
                            data-dismiss="modal" data-bs-dismiss="modal">
                        {$lsModalClose|escape:'html'}
                    </button>
                </div>
            </div>
        </div>
    </div>
{/if}

