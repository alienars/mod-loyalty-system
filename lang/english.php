<?php
/**
 * Loyalty System — English language pack.
 *
 * All keys used by admin controllers/views, client hooks, and templates.
 * Read by LoyaltySystem\Support\Lang. Persian translations live in farsi.php.
 *
 * Placeholders use {name} syntax (str_replace).
 */

// ─── Module identity ──────────────────────────────────────────────────
$_ADDONLANG['module_name'] = 'Loyalty System';
$_ADDONLANG['module_description'] = 'Tiering, FIFO loyalty credit, discount matrix, and customer-built coupons.';

// ─── Common ───────────────────────────────────────────────────────────
$_ADDONLANG['common_save'] = 'Save Changes';
$_ADDONLANG['common_cancel'] = 'Cancel';
$_ADDONLANG['common_delete'] = 'Delete';
$_ADDONLANG['common_edit'] = 'Edit';
$_ADDONLANG['common_create'] = 'Create';
$_ADDONLANG['common_back'] = '← Back';
$_ADDONLANG['common_actions'] = 'Actions';
$_ADDONLANG['common_status'] = 'Status';
$_ADDONLANG['common_active'] = 'active';
$_ADDONLANG['common_inactive'] = 'inactive';
$_ADDONLANG['common_yes'] = 'Yes';
$_ADDONLANG['common_no'] = 'No';
$_ADDONLANG['common_never'] = 'never';
$_ADDONLANG['common_optional'] = 'optional';
$_ADDONLANG['common_required'] = 'required';
$_ADDONLANG['common_name'] = 'Name';
$_ADDONLANG['common_description'] = 'Description';
$_ADDONLANG['common_amount'] = 'Amount';
$_ADDONLANG['common_date'] = 'Date';
$_ADDONLANG['common_type'] = 'Type';
$_ADDONLANG['common_source'] = 'Source';
$_ADDONLANG['common_search'] = 'Search';
$_ADDONLANG['common_clear'] = 'Clear';
$_ADDONLANG['common_view'] = 'View';
$_ADDONLANG['common_close'] = 'Close';
$_ADDONLANG['common_back_to_list'] = '← Back';
$_ADDONLANG['common_page_x_of_y'] = 'Page {page} of {pages}';
$_ADDONLANG['common_prev'] = '← Prev';
$_ADDONLANG['common_next'] = 'Next →';
$_ADDONLANG['common_confirm_delete'] = 'Delete this item? This cannot be undone.';

// ─── Navigation ───────────────────────────────────────────────────────
$_ADDONLANG['nav_dashboard'] = 'Dashboard';
$_ADDONLANG['nav_tiers'] = 'Tiers';
$_ADDONLANG['nav_product_groups'] = 'Product Groups';
$_ADDONLANG['nav_manage_credit'] = 'Manage Credit';
$_ADDONLANG['nav_discount_codes'] = 'Discount Codes';
$_ADDONLANG['nav_reports'] = 'Reports';
$_ADDONLANG['nav_audit_log'] = 'Audit Log';
$_ADDONLANG['nav_settings'] = 'Settings';
$_ADDONLANG['nav_module_label'] = 'Module';

// ─── Flash messages ───────────────────────────────────────────────────
$_ADDONLANG['flash_saved'] = 'Saved successfully.';
$_ADDONLANG['flash_save_failed'] = 'Save failed: {error}';
$_ADDONLANG['flash_deleted'] = 'Deleted.';
$_ADDONLANG['flash_not_found'] = 'Item not found.';
$_ADDONLANG['flash_csrf_failed'] = 'Security token mismatch. Please reload and try again.';
$_ADDONLANG['flash_status_changed'] = 'Status changed.';

// ─── Dashboard ────────────────────────────────────────────────────────
$_ADDONLANG['dashboard_title'] = 'Dashboard';
$_ADDONLANG['dashboard_subtitle'] = 'Overview of your loyalty program.';
$_ADDONLANG['dashboard_module_version'] = 'Module v{version}';
$_ADDONLANG['dashboard_card_clients'] = 'Enrolled Clients';
$_ADDONLANG['dashboard_card_clients_hint'] = 'assigned to a tier';
$_ADDONLANG['dashboard_card_credit'] = 'Outstanding Credit';
$_ADDONLANG['dashboard_card_credit_hint'] = 'in base currency';
$_ADDONLANG['dashboard_card_tiers'] = 'Active Tiers';
$_ADDONLANG['dashboard_card_tiers_hint'] = 'tier definitions live';
$_ADDONLANG['dashboard_card_groups'] = 'Product Groups';
$_ADDONLANG['dashboard_card_groups_hint'] = 'configured groupings';
$_ADDONLANG['dashboard_cron_title'] = 'Cron Jobs';
$_ADDONLANG['dashboard_cron_run_due'] = 'Run Due Now';
$_ADDONLANG['dashboard_cron_run_due_tooltip'] = 'Synchronous — runs interval-gated jobs immediately in this request (same as a normal cron tick)';
$_ADDONLANG['dashboard_cron_force_all'] = 'Force Run All';
$_ADDONLANG['dashboard_cron_force_all_tooltip'] = 'Async queue — schedules ALL jobs to run with widened scope on the next cron tick (~5 min). Intervals are ignored.';
$_ADDONLANG['dashboard_cron_force_all_confirm'] = 'Queue a full force-run of ALL jobs? They will execute on the next cron tick (within ~5 minutes).';
$_ADDONLANG['dashboard_cron_force_run'] = 'Force Run';
$_ADDONLANG['dashboard_cron_col_job'] = 'Job';
$_ADDONLANG['dashboard_cron_col_interval'] = 'Interval';
$_ADDONLANG['dashboard_cron_col_last_run'] = 'Last Run';
$_ADDONLANG['dashboard_cron_col_affected'] = 'Affected';
$_ADDONLANG['dashboard_cron_col_next_due'] = 'Next Due';
$_ADDONLANG['dashboard_cron_col_progress'] = 'Progress';
$_ADDONLANG['dashboard_cron_took'] = 'took';
$_ADDONLANG['dashboard_cron_starting'] = 'starting…';
$_ADDONLANG['dashboard_cron_stalled'] = 'stalled';
$_ADDONLANG['dashboard_cron_empty'] = 'No cron jobs registered.';
$_ADDONLANG['dashboard_cron_never'] = 'never';
$_ADDONLANG['dashboard_cron_overdue'] = 'overdue';
$_ADDONLANG['dashboard_cron_success'] = 'success';
$_ADDONLANG['dashboard_cron_failed'] = 'failed';
$_ADDONLANG['dashboard_cron_running'] = 'running';
$_ADDONLANG['dashboard_cron_no_due'] = 'Scheduler ran: no jobs were due.';
$_ADDONLANG['dashboard_cron_no_jobs'] = 'No jobs registered.';
$_ADDONLANG['dashboard_cron_scheduler_ran'] = 'Scheduler ran';
$_ADDONLANG['dashboard_cron_force_ran'] = 'Force-ran all jobs';
$_ADDONLANG['dashboard_cron_unknown_job'] = "Unknown job: {job}";
$_ADDONLANG['dashboard_cron_job_ran'] = "Job '{job}' ran successfully — {summary}";
$_ADDONLANG['dashboard_cron_job_failed'] = "Job '{job}' failed: {error}";
// Phase 16 — Background queue for Force Run
$_ADDONLANG['dashboard_cron_force_queued']  = 'Force run queued — all jobs will execute with widened scope on the next cron tick (within ~5 minutes).';
$_ADDONLANG['dashboard_cron_job_queued']    = "Force run queued for '{job}' — all jobs will execute on the next cron tick (within ~5 minutes).";
$_ADDONLANG['dashboard_cron_queue_notice']  = 'A force run is pending. All jobs will execute with widened scope on the next cron tick. Buttons re-enable automatically once the queue is consumed.';
$_ADDONLANG['dashboard_roadmap_title'] = 'Implementation Roadmap';

// Cron job display names
$_ADDONLANG['cronjob_tier_recalculation'] = 'Tier Recalculation';
$_ADDONLANG['cronjob_expiration_sweep'] = 'Expiration Sweep';
$_ADDONLANG['cronjob_downgrade_warning'] = 'Downgrade Warning';

// ─── Settings ─────────────────────────────────────────────────────────
$_ADDONLANG['settings_title'] = 'Settings';
$_ADDONLANG['settings_subtitle'] = 'Configure how the loyalty program behaves system-wide.';
$_ADDONLANG['settings_saved'] = 'Settings saved successfully.';
$_ADDONLANG['settings_save_failed'] = 'Save failed: {error}';
$_ADDONLANG['settings_tab_rollout'] = 'Rollout';
$_ADDONLANG['settings_tab_logging'] = 'Logging';
$_ADDONLANG['settings_tab_general'] = 'General';
$_ADDONLANG['settings_tab_earn'] = 'Earn Rules';
$_ADDONLANG['settings_tab_codes'] = 'Discount Codes';
$_ADDONLANG['settings_tab_tier_eval'] = 'Tier Evaluation';
$_ADDONLANG['settings_tab_cron_jobs'] = 'Cron Jobs';
$_ADDONLANG['settings_tab_notifications'] = 'Notifications';
$_ADDONLANG['settings_tab_sms'] = 'SMS Gateway';

// Phase 11.2 — Production rollout (feature flag) tab.
$_ADDONLANG['settings_panel_rollout'] = 'Production Rollout';
$_ADDONLANG['settings_panel_rollout_sub'] = 'Stage the loyalty system gradually. By default the module is dormant for every client — change the rollout mode below to expose it to chosen clients, client groups, or everyone.';
$_ADDONLANG['settings_field_rollout_mode'] = 'Rollout mode';
$_ADDONLANG['settings_help_rollout_mode'] = 'Switching modes wipes the inputs of the modes that are no longer active. Pick one mode at a time.';
$_ADDONLANG['settings_field_rollout_client_ids'] = 'Specific client IDs';
$_ADDONLANG['settings_help_rollout_client_ids'] = 'Comma-, space-, or newline-separated WHMCS client IDs. Only these clients see loyalty features. Useful for piloting with 1–5 internal test accounts.';
$_ADDONLANG['settings_field_rollout_groups'] = 'WHMCS Client Groups';
$_ADDONLANG['settings_help_rollout_groups'] = 'Pick one or more WHMCS client groups. Membership is managed in Setup → Client Groups (WHMCS-native); changes there take effect immediately.';
$_ADDONLANG['settings_field_rollout_groups_empty'] = 'No client groups exist in WHMCS yet. Create one at Setup → Client Groups before using this mode.';
$_ADDONLANG['settings_rollout_group_member_count'] = '%d clients';

$_ADDONLANG['settings_rollout_mode_disabled']      = 'Disabled';
$_ADDONLANG['settings_rollout_mode_disabled_desc'] = 'Module is dormant. No client sees any loyalty UI, no cron loyalty work runs, no loyalty hooks fire side-effects.';
$_ADDONLANG['settings_rollout_mode_specific']      = 'Specific clients';
$_ADDONLANG['settings_rollout_mode_specific_desc'] = 'Only clients in the list below see loyalty features. Best for initial live testing.';
$_ADDONLANG['settings_rollout_mode_groups']        = 'Client groups';
$_ADDONLANG['settings_rollout_mode_groups_desc']   = 'Only clients in the chosen WHMCS client groups see loyalty features. Best for staged pilots.';
$_ADDONLANG['settings_rollout_mode_global']        = 'Global (all clients)';
$_ADDONLANG['settings_rollout_mode_global_desc']   = 'Every client sees loyalty features. General Availability.';

$_ADDONLANG['settings_rollout_banner_disabled'] = 'Loyalty System is <strong>disabled</strong> — no client sees any loyalty features.';
$_ADDONLANG['settings_rollout_banner_specific'] = 'Loyalty System is active for <strong>%d specific clients</strong>';
$_ADDONLANG['settings_rollout_banner_groups']   = 'Loyalty System is active across <strong>%d client groups</strong> (%d clients total)';
$_ADDONLANG['settings_rollout_banner_global']   = 'Loyalty System is active for <strong>all clients</strong> — Global rollout (%d total accounts).';
$_ADDONLANG['settings_panel_general'] = 'General';
$_ADDONLANG['settings_panel_earn'] = 'Earn Rules';
$_ADDONLANG['settings_panel_codes'] = 'Discount Codes';
$_ADDONLANG['settings_panel_tier_eval'] = 'Tier Evaluation (Cron)';
$_ADDONLANG['settings_panel_notifications'] = 'Notifications';
$_ADDONLANG['settings_panel_sms'] = 'SMS Gateway (Generic HTTP Driver)';
$_ADDONLANG['settings_field_keep_data'] = 'Keep data on uninstall';
$_ADDONLANG['settings_help_keep_data'] = 'When enabled, deactivating the module preserves all tables and data. Recommended.';
$_ADDONLANG['settings_field_debug'] = 'Debug mode (verbose logging)';
$_ADDONLANG['settings_help_debug'] = 'When ON, the audit log records every high-frequency technical event (cron ticks, job completions, per-client tier evaluations, routine notifications). When OFF, only important events are recorded. Leave OFF in production; turn ON only while troubleshooting.';

// Phase 15 — Two-tier logging explainer (Logging tab).
$_ADDONLANG['settings_panel_log_detail'] = 'Logging Detail Level';
$_ADDONLANG['settings_panel_log_detail_sub'] = 'Control how much the audit log records. This directly affects database size.';
$_ADDONLANG['settings_log_tier_standard_badge'] = 'Standard';
$_ADDONLANG['settings_log_tier_standard_title'] = 'Debug OFF — recommended for production';
$_ADDONLANG['settings_log_tier_standard_desc_html'] = 'Records only high-value events: tier promotions &amp; demotions, every credit change (manual adjustments, wallet conversions, refunds, expirations), discount-code activity, invoice settlements, rollout &amp; permission changes, failed notifications, cron failures, and all system errors. Keeps the database lean.';
$_ADDONLANG['settings_log_tier_debug_badge'] = 'Debug';
$_ADDONLANG['settings_log_tier_debug_title'] = 'Debug ON — troubleshooting only';
$_ADDONLANG['settings_log_tier_debug_desc_html'] = 'Records everything in Standard <strong>plus</strong> high-frequency technical detail: every cron dispatch tick, individual job completions, per-client tier evaluations, routine code expirations, and successful email/SMS sends. The log table grows quickly — enable while diagnosing, then switch back.';
$_ADDONLANG['settings_log_tier_note_label'] = 'Always recorded:';
$_ADDONLANG['settings_log_tier_note'] = 'System errors and every credit add/remove are logged in both modes — financial and failure traceability is never suppressed.';

// Phase 15 — Audit log "Clear All".
$_ADDONLANG['audit_log_clear_btn'] = 'Clear All';
$_ADDONLANG['audit_log_clear_confirm_title'] = 'Permanently delete all audit logs?';
$_ADDONLANG['audit_log_clear_confirm_msg'] = 'This will permanently delete all %s audit log entries. This cannot be undone. A single marker entry recording this action will remain.';
$_ADDONLANG['audit_log_clear_confirm_ack'] = 'I understand this permanently erases the entire audit log and cannot be undone.';
$_ADDONLANG['audit_log_clear_confirm_btn'] = 'Yes, clear all logs';
$_ADDONLANG['audit_log_clear_cancel'] = 'Cancel';
$_ADDONLANG['audit_log_clear_success'] = 'Audit log cleared — {count} entries removed.';
$_ADDONLANG['audit_log_clear_failed'] = 'Could not clear the audit log: {error}';
$_ADDONLANG['audit_log_clear_denied'] = 'Access denied — only Full Administrators may clear the audit log.';
$_ADDONLANG['settings_field_base_currency'] = 'Base currency ID';
$_ADDONLANG['settings_help_base_currency'] = 'WHMCS currency ID used for the loyalty ledger. Typically <code>1</code>.';
$_ADDONLANG['settings_field_admin_language'] = 'Module Admin Language';
$_ADDONLANG['settings_help_admin_language'] = 'Language used for this module\'s admin area. Default is <strong>English</strong>. Select "Default / Auto" to follow your WHMCS admin language.';
// Phase 9.11 — dynamic unit suffix
$_ADDONLANG['settings_field_unit_name'] = 'Unit name';
$_ADDONLANG['settings_help_unit_name'] = 'Suffix appended after every loyalty amount across the client widget, dashboard, admin reports, and manage credit. Type any text (e.g. <code>Credit</code>, <code>Points</code>, <code>تومان</code>). Leave blank to show bare numbers with no suffix.';
$_ADDONLANG['settings_placeholder_unit_name'] = 'e.g. Credit, Points, تومان (blank = none)';
$_ADDONLANG['settings_admin_language_english'] = 'English';
$_ADDONLANG['settings_admin_language_farsi'] = 'Persian (فارسی)';
$_ADDONLANG['settings_admin_language_auto'] = 'Default / Auto (use WHMCS admin language)';
$_ADDONLANG['settings_field_earn_rate'] = 'Global earn rate';
$_ADDONLANG['settings_help_earn_rate'] = 'Decimal rate applied to invoice paid amount (e.g. <code>0.0500</code> = 5%). Overridable per tier.';
$_ADDONLANG['settings_field_lifetime'] = 'Point lifetime (days)';
$_ADDONLANG['settings_help_lifetime'] = 'Each earned bucket expires this many days after creation.';
$_ADDONLANG['settings_field_never_expire'] = 'Points never expire';
$_ADDONLANG['settings_help_never_expire'] = 'Overrides the lifetime above. Earned buckets remain valid indefinitely.';
$_ADDONLANG['settings_field_code_min'] = 'Minimum amount per code';
$_ADDONLANG['settings_help_code_min'] = 'Smallest amount (base currency) a client can convert into a discount code.';
$_ADDONLANG['settings_field_code_lifetime'] = 'Code lifetime (days)';
$_ADDONLANG['settings_help_code_lifetime'] = 'Auto-expiry window for generated discount codes.';
$_ADDONLANG['settings_field_code_products'] = 'Eligible products';
$_ADDONLANG['settings_help_code_products'] = 'Pick the WHMCS products that customer-generated loyalty coupons may apply to. Use the search box to find products quickly — start typing a product name. If no products are selected, code generation is disabled.';
$_ADDONLANG['settings_field_code_products_placeholder'] = 'Select products…';
$_ADDONLANG['settings_field_code_products_empty'] = 'No products found in WHMCS. Add at least one product under Setup → Products/Services first.';
$_ADDONLANG['settings_code_products_hidden_note'] = 'Note: Hidden products are excluded from this list.';
$_ADDONLANG['settings_code_products_select_all'] = 'Select All';
$_ADDONLANG['settings_code_products_deselect_all'] = 'Deselect All';
$_ADDONLANG['settings_field_tier_recheck'] = 'Tier recheck interval (hours)';
$_ADDONLANG['settings_help_tier_recheck'] = 'How often the tier recalculation job inspects each client.';
$_ADDONLANG['settings_field_expiration_sweep'] = 'Expiration sweep interval (hours)';
$_ADDONLANG['settings_help_expiration_sweep'] = 'How often expired loyalty buckets are swept and zeroed.';
$_ADDONLANG['settings_field_downgrade_warning_days'] = 'Downgrade warning lead time (days)';
$_ADDONLANG['settings_help_downgrade_warning_days'] = 'Notify clients this many days before they would lose their current tier.';
$_ADDONLANG['settings_field_expiring_soon_days'] = 'Expiring-soon warning (days)';
$_ADDONLANG['settings_help_expiring_soon_days'] = 'Notify clients this many days before a loyalty bucket expires.';
$_ADDONLANG['settings_field_notify_email'] = 'Send email notifications';
$_ADDONLANG['settings_help_notify_email'] = 'Tier changes, expirations, and discount-code issuance trigger emails via WHMCS Email Templates.';
$_ADDONLANG['settings_field_notify_sms'] = 'Send SMS notifications';
$_ADDONLANG['settings_help_notify_sms'] = 'Requires the SMS Gateway tab to be configured.';
$_ADDONLANG['settings_field_sms_url'] = 'Endpoint URL';
$_ADDONLANG['settings_help_sms_url'] = 'Full HTTPS URL of your SMS provider.';
$_ADDONLANG['settings_field_sms_method'] = 'HTTP method';
$_ADDONLANG['settings_field_sms_payload'] = 'Payload template';
$_ADDONLANG['settings_help_sms_payload'] = 'For POST: JSON body. For GET: query string. Placeholders: <code>{recipient}</code> <code>{message}</code> <code>{sender}</code>.';
$_ADDONLANG['settings_field_sms_headers'] = 'HTTP headers (JSON)';
$_ADDONLANG['settings_help_sms_headers'] = 'JSON object of headers, e.g. <code>{"Authorization":"Bearer XYZ"}</code>.';
$_ADDONLANG['settings_field_sms_sender'] = 'Sender ID';
$_ADDONLANG['settings_help_sms_sender'] = 'Optional sender identifier, injected as <code>{sender}</code> in the payload template.';
$_ADDONLANG['settings_field_sms_success'] = 'Success response contains';
$_ADDONLANG['settings_help_sms_success'] = 'Substring expected in a successful response.';

// ─── Tiers ────────────────────────────────────────────────────────────
$_ADDONLANG['tiers_title'] = 'Tiers';
$_ADDONLANG['tiers_subtitle'] = 'Define customer hierarchy and qualification thresholds. Reorder with the move buttons.';
$_ADDONLANG['tiers_btn_new'] = '+ New Tier';
$_ADDONLANG['tiers_col_order'] = '#';
$_ADDONLANG['tiers_col_tier'] = 'Tier';
$_ADDONLANG['tiers_col_usd_threshold'] = 'USD Threshold';
$_ADDONLANG['tiers_col_base_threshold'] = 'Base-currency (rounded)';
$_ADDONLANG['tiers_col_window'] = 'Window';
$_ADDONLANG['tiers_col_wallet'] = 'Wallet';
$_ADDONLANG['tiers_col_earn'] = 'Earn';
$_ADDONLANG['tiers_col_clients'] = 'Clients';
$_ADDONLANG['tiers_empty'] = 'No tiers configured yet. Create your first tier to start enrolling clients.';
$_ADDONLANG['tiers_usd_missing'] = 'USD currency is not configured in WHMCS. Tier thresholds use USD as the source-of-truth. Add USD under <strong>Setup → Payments → Currencies</strong>.';
$_ADDONLANG['tiers_usd_rate'] = "Today's rate: <strong>1 USD = {rate} {symbol}</strong>. Threshold previews use this rate and the smart-rounding policy.";
$_ADDONLANG['tiers_wallet_on'] = 'on';
$_ADDONLANG['tiers_wallet_off'] = 'off';
$_ADDONLANG['tiers_earn_global'] = 'global';
$_ADDONLANG['tiers_move_up'] = 'Move up';
$_ADDONLANG['tiers_move_down'] = 'Move down';
$_ADDONLANG['tiers_toggle_active'] = 'Toggle active';
$_ADDONLANG['tiers_delete_confirm'] = 'Delete tier "{name}"? This cannot be undone.';
$_ADDONLANG['tiers_form_title_new'] = 'New Tier';
$_ADDONLANG['tiers_form_title_edit'] = 'Edit Tier';
$_ADDONLANG['tiers_form_subtitle'] = 'Configure qualification thresholds and per-tier overrides.';
$_ADDONLANG['tiers_panel_identity'] = 'Identity';
$_ADDONLANG['tiers_panel_qualification'] = 'Qualification Threshold';
$_ADDONLANG['tiers_panel_earn'] = 'Earn Rate Override';
$_ADDONLANG['tiers_field_name'] = 'Name';
$_ADDONLANG['tiers_help_name'] = 'Display name. e.g. <code>Gold</code>, <code>Diamond</code>.';
$_ADDONLANG['tiers_field_slug'] = 'Slug';
$_ADDONLANG['tiers_help_slug'] = 'URL-safe identifier. Leave blank to auto-generate.';
$_ADDONLANG['tiers_field_color'] = 'Color';
$_ADDONLANG['tiers_help_color'] = 'Hex color used in tier badges across the UI.';
$_ADDONLANG['tiers_field_sort_order'] = 'Sort order';
$_ADDONLANG['tiers_help_sort_order'] = 'Lower = lower tier. Leave blank to append.';
$_ADDONLANG['tiers_field_active'] = 'Active';
$_ADDONLANG['tiers_field_window'] = 'Evaluation window (days)';
$_ADDONLANG['tiers_help_window'] = 'Look back this many days when summing client spend.';
$_ADDONLANG['tiers_field_min_usd'] = 'Minimum purchase (USD)';
$_ADDONLANG['tiers_field_max_usd'] = 'Maximum purchase (USD)';
$_ADDONLANG['tiers_help_max_usd'] = 'Leave blank for the highest tier.';
$_ADDONLANG['tiers_field_wallet_shortcut'] = 'Allow wallet shortcut';
$_ADDONLANG['tiers_help_wallet_shortcut'] = 'If on, a client with wallet credit ≥ the threshold qualifies without meeting the purchase amount.';
$_ADDONLANG['tiers_field_earn_override'] = 'Per-tier earn rate';
$_ADDONLANG['tiers_help_earn_override'] = 'Decimal (e.g. <code>0.07</code> = 7%). Leave blank to use the global rate (<strong>{rate}%</strong>) from Settings.';
$_ADDONLANG['tiers_preview_title'] = 'Threshold preview (smart-rounded)';
$_ADDONLANG['tiers_preview_min'] = 'Min (${usd}) × rate';
$_ADDONLANG['tiers_preview_max'] = 'Max (${usd}) × rate';
$_ADDONLANG['tiers_preview_rounded'] = '→ rounded';
$_ADDONLANG['tiers_preview_hint'] = 'Save the form to refresh the preview with new values.';
$_ADDONLANG['tiers_preview_unavailable'] = 'USD currency missing — preview unavailable. Configure USD in WHMCS first.';
$_ADDONLANG['tiers_create_btn'] = 'Create Tier';
$_ADDONLANG['tiers_created'] = "Tier '{name}' created.";
$_ADDONLANG['tiers_updated'] = "Tier '{name}' updated.";
$_ADDONLANG['tiers_deleted'] = 'Tier deleted.';
$_ADDONLANG['tiers_create_failed'] = 'Create failed: {error}';
$_ADDONLANG['tiers_update_failed'] = 'Update failed: {error}';
$_ADDONLANG['tiers_not_found'] = 'Tier not found.';

// ─── Product Groups ───────────────────────────────────────────────────
$_ADDONLANG['groups_title'] = 'Product Groups';
$_ADDONLANG['groups_subtitle'] = 'Bundle WHMCS products, addons, and TLDs into loyalty-aware groups.';
$_ADDONLANG['groups_btn_new'] = '+ New Group';
$_ADDONLANG['groups_btn_items'] = 'Items';
$_ADDONLANG['groups_btn_discounts'] = 'Discounts';
$_ADDONLANG['groups_col_description'] = 'Description';
$_ADDONLANG['groups_col_items'] = 'Items';
$_ADDONLANG['groups_empty'] = 'No product groups yet. Create one to start mapping discounts to your catalog.';
$_ADDONLANG['groups_delete_confirm'] = 'Delete group "{name}"? Items and discount rows will be removed too.';
$_ADDONLANG['groups_form_title_new'] = 'New Product Group';
$_ADDONLANG['groups_form_title_edit'] = 'Edit Product Group';
$_ADDONLANG['groups_form_subtitle_new'] = "After creating, you'll be sent to add items.";
$_ADDONLANG['groups_form_subtitle_edit'] = 'Update name, description, and status.';
$_ADDONLANG['groups_field_name'] = 'Name';
$_ADDONLANG['groups_help_name'] = 'e.g. <code>Web Hosting</code>, <code>VPS Plans</code>.';
$_ADDONLANG['groups_field_description'] = 'Description';
$_ADDONLANG['groups_help_description'] = 'Internal note; not shown to clients.';
$_ADDONLANG['groups_create_btn'] = 'Create Group';
$_ADDONLANG['groups_created'] = "Product group '{name}' created. Add items next.";
$_ADDONLANG['groups_updated'] = 'Product group updated.';
$_ADDONLANG['groups_deleted'] = 'Product group deleted.';
$_ADDONLANG['groups_items_title'] = 'Items — {name}';
$_ADDONLANG['groups_items_subtitle'] = 'Pick the WHMCS products, addons, and TLDs that belong to this loyalty group.';
$_ADDONLANG['groups_items_filter'] = 'Filter by name…';
$_ADDONLANG['groups_items_products'] = 'Products';
$_ADDONLANG['groups_items_addons'] = 'Addons';
$_ADDONLANG['groups_items_tlds'] = 'Domain TLDs';
$_ADDONLANG['groups_items_toggle_all'] = 'toggle all';
$_ADDONLANG['groups_items_save'] = 'Save Items';
$_ADDONLANG['groups_items_saved'] = 'Items updated.';
$_ADDONLANG['groups_items_save_failed'] = 'Save failed: {error}';
$_ADDONLANG['groups_items_count_products'] = 'products';
$_ADDONLANG['groups_items_count_addons'] = 'addons';
$_ADDONLANG['groups_items_count_tlds'] = 'TLDs';
$_ADDONLANG['groups_items_none_products'] = 'No products in WHMCS.';
$_ADDONLANG['groups_items_none_addons'] = 'No addons in WHMCS.';
$_ADDONLANG['groups_items_none_tlds'] = 'No TLDs in WHMCS.';
$_ADDONLANG['groups_items_ungrouped'] = 'Ungrouped';
$_ADDONLANG['groups_matrix_title'] = 'Discount Matrix — {name}';
$_ADDONLANG['groups_matrix_subtitle'] = 'Set new-order and renewal discount percentages, one row per active tier. Zero-zero rows are not stored.';
$_ADDONLANG['groups_matrix_col_new'] = 'New Order %';
$_ADDONLANG['groups_matrix_col_renewal'] = 'Renewal %';
$_ADDONLANG['groups_matrix_save'] = 'Save Matrix';
$_ADDONLANG['groups_matrix_saved'] = 'Discount matrix saved.';
$_ADDONLANG['groups_matrix_no_tiers'] = 'No active tiers configured. Create tiers under <a href="{url}">Tiers</a> first.';
$_ADDONLANG['groups_not_found'] = 'Product group not found.';

// ─── Manage Credit ────────────────────────────────────────────────────
$_ADDONLANG['credit_title'] = 'Manage Credit';
$_ADDONLANG['credit_subtitle'] = "Inspect any client's loyalty ledger, grant or debit credit, refund spends, expire buckets.";
$_ADDONLANG['credit_search_placeholder'] = 'Search by client ID, name, email, or company…';
$_ADDONLANG['credit_list_top_by_balance'] = 'Clients by balance';
$_ADDONLANG['credit_list_results'] = 'Search results';
$_ADDONLANG['credit_list_count_suffix'] = '— {n} total';
$_ADDONLANG['credit_empty_default'] = 'No clients with active loyalty balance yet.';
$_ADDONLANG['credit_empty_search'] = 'No clients match your search.';
$_ADDONLANG['credit_col_id'] = 'ID';
$_ADDONLANG['credit_col_client'] = 'Client';
$_ADDONLANG['credit_col_email'] = 'Email';
$_ADDONLANG['credit_col_tier'] = 'Tier';
$_ADDONLANG['credit_col_balance'] = 'Balance';
$_ADDONLANG['credit_unassigned'] = 'unassigned';
$_ADDONLANG['credit_btn_manage'] = 'Manage →';
$_ADDONLANG['credit_back_to_clients'] = '← Back to clients';
$_ADDONLANG['credit_card_balance'] = 'Available Balance';
$_ADDONLANG['credit_card_buckets'] = 'Active Buckets';
$_ADDONLANG['credit_card_buckets_hint'] = 'unexpired with remainder &gt; 0';
$_ADDONLANG['credit_card_tx_count'] = 'Total Transactions';
$_ADDONLANG['credit_card_tx_count_hint'] = 'across all time';
$_ADDONLANG['credit_grant_title'] = 'Grant Credit';
$_ADDONLANG['credit_grant_amount'] = 'Amount ({symbol})';
$_ADDONLANG['credit_grant_expiry'] = 'Expiry';
$_ADDONLANG['credit_grant_default_lifetime'] = 'Default lifetime ({days} days)';
$_ADDONLANG['credit_grant_custom_date'] = 'Custom date';
$_ADDONLANG['credit_grant_never'] = 'Never expires';
$_ADDONLANG['credit_grant_description'] = 'Description (optional)';
$_ADDONLANG['credit_grant_description_ph'] = 'e.g. Apology credit for ticket #1234';
$_ADDONLANG['credit_grant_btn'] = 'Grant Credit';
$_ADDONLANG['credit_grant_success'] = 'Granted {amount} to client.';
$_ADDONLANG['credit_grant_failed'] = 'Grant failed: {error}';
$_ADDONLANG['credit_debit_title'] = 'Manual Debit';
$_ADDONLANG['credit_debit_hint'] = "Removes credit FIFO-style from the client's available buckets. Blocked if balance is insufficient.";
$_ADDONLANG['credit_debit_amount_help'] = 'Maximum: {max}';
$_ADDONLANG['credit_debit_description'] = 'Description (required)';
$_ADDONLANG['credit_debit_description_ph'] = 'e.g. Correcting wrong grant from yesterday';
$_ADDONLANG['credit_debit_btn'] = 'Debit';
$_ADDONLANG['credit_debit_confirm'] = 'Debit this amount from the client?';
$_ADDONLANG['credit_debit_success'] = 'Debited {amount} from client.';
$_ADDONLANG['credit_debit_insufficient'] = 'Debit failed: client has {available} available, {requested} requested (short by {shortfall}).';
$_ADDONLANG['credit_debit_failed'] = 'Debit failed: {error}';
$_ADDONLANG['credit_tab_buckets'] = 'Active Buckets ({n})';
$_ADDONLANG['credit_tab_transactions'] = 'All Transactions ({n})';
$_ADDONLANG['credit_buckets_empty'] = 'No active buckets. The client has no spendable credit right now.';
$_ADDONLANG['credit_buckets_col_id'] = '#';
$_ADDONLANG['credit_buckets_col_type'] = 'Type';
$_ADDONLANG['credit_buckets_col_original'] = 'Original';
$_ADDONLANG['credit_buckets_col_remaining'] = 'Remaining';
$_ADDONLANG['credit_buckets_col_expires'] = 'Expires';
$_ADDONLANG['credit_buckets_col_source'] = 'Source';
$_ADDONLANG['credit_buckets_col_desc'] = 'Description';
$_ADDONLANG['credit_buckets_view_detail'] = 'View detail';
$_ADDONLANG['credit_buckets_force_expire'] = 'Force-expire';
$_ADDONLANG['credit_buckets_expire_confirm'] = 'Force-expire bucket #{id}? Remaining {amount} will be removed.';
$_ADDONLANG['credit_buckets_state_never'] = 'never';
$_ADDONLANG['credit_buckets_state_expired'] = 'expired';
$_ADDONLANG['credit_buckets_state_days_left'] = '{days}d left';
$_ADDONLANG['credit_expire_success'] = 'Bucket #{id} expired.';
$_ADDONLANG['credit_expire_empty'] = 'Bucket #{id} had no remaining amount.';
$_ADDONLANG['credit_expire_failed'] = 'Expire failed: {error}';
$_ADDONLANG['credit_tx_filter_label'] = 'Filter by type';
$_ADDONLANG['credit_tx_filter_all'] = 'All types';
$_ADDONLANG['credit_tx_empty'] = 'No transactions match.';
$_ADDONLANG['credit_tx_col_id'] = '#';
$_ADDONLANG['credit_tx_col_when'] = 'When';
$_ADDONLANG['credit_tx_btn_detail'] = 'Detail';
$_ADDONLANG['credit_tx_not_found'] = 'Transaction not found for this client.';
$_ADDONLANG['credit_tx_title'] = 'Transaction #{id}';
$_ADDONLANG['credit_tx_details_title'] = 'Details';
$_ADDONLANG['credit_tx_field_type'] = 'Type';
$_ADDONLANG['credit_tx_field_amount'] = 'Amount';
$_ADDONLANG['credit_tx_field_remaining'] = 'Remaining';
$_ADDONLANG['credit_tx_field_expires_at'] = 'Expires at';
$_ADDONLANG['credit_tx_field_expired_at'] = 'Expired at';
$_ADDONLANG['credit_tx_field_source_type'] = 'Source type';
$_ADDONLANG['credit_tx_field_source_id'] = 'Source ID';
$_ADDONLANG['credit_tx_field_admin_id'] = 'Admin ID';
$_ADDONLANG['credit_tx_field_created'] = 'Created at';
$_ADDONLANG['credit_tx_field_description'] = 'Description';
$_ADDONLANG['credit_breakdown_title'] = 'Consumption Breakdown';
$_ADDONLANG['credit_breakdown_subtitle'] = '— which buckets this spend drew from';
$_ADDONLANG['credit_breakdown_col_source'] = 'Source bucket';
$_ADDONLANG['credit_breakdown_col_drawn'] = 'Drawn';
$_ADDONLANG['credit_breakdown_col_src_expiry'] = 'Source expiry';
$_ADDONLANG['credit_breakdown_col_src_desc'] = 'Source description';
$_ADDONLANG['credit_breakdown_bucket_only'] = 'This is a bucket row — it provides credit to be consumed by future spend transactions.';
$_ADDONLANG['credit_client_not_found'] = 'Client not found.';

// ─── Placeholder pages (Phase N labels) ───────────────────────────────
$_ADDONLANG['ph_discount_codes_title'] = 'Discount Codes';
$_ADDONLANG['ph_discount_codes_desc'] = 'View customer-built discount codes (backed by their loyalty credit) and their status across the WHMCS promotions system.';
$_ADDONLANG['ph_reports_title'] = 'Reports';
$_ADDONLANG['ph_reports_desc'] = 'Aggregate analytics: tier distribution, credit liability, redemption patterns, expiration forecasts.';
$_ADDONLANG['ph_arrives_in'] = '{title} arrives in {phase}';

// ─── Client area — Wallet panel (Invoice page) ────────────────────────
$_ADDONLANG['wallet_title'] = 'Use Loyalty Wallet';
$_ADDONLANG['wallet_balance_label'] = 'Your Balance';
$_ADDONLANG['wallet_amount_label'] = 'Enter Amount';
$_ADDONLANG['wallet_apply_button'] = 'Apply Credit';
$_ADDONLANG['wallet_applied_title'] = 'Loyalty Credit Applied';
$_ADDONLANG['wallet_applied_msg'] = 'Amount applied to this invoice: {amount}';
$_ADDONLANG['wallet_csrf_failed'] = 'Security token mismatch. Please reload the invoice and try again.';
$_ADDONLANG['wallet_invalid_invoice'] = 'Invalid invoice reference.';
$_ADDONLANG['wallet_success'] = 'Credit successfully applied.';
$_ADDONLANG['wallet_insufficient'] = 'Insufficient loyalty balance. Available: {available}, requested: {requested}.';
$_ADDONLANG['wallet_unexpected'] = 'Unexpected error. Please contact support.';

// Phase 10.9 — Confirmation + validation modals on the invoice apply panel.
$_ADDONLANG['wallet_confirm_title']     = 'Confirm Loyalty Credit Application';
$_ADDONLANG['wallet_confirm_intro']     = 'Please review the following before continuing:';
$_ADDONLANG['wallet_confirm_point_once'] = 'Loyalty credit can be applied to an invoice <strong>only once</strong>.';
$_ADDONLANG['wallet_confirm_point_review'] = 'Carefully review the amount you entered. The deduction is final.';
$_ADDONLANG['wallet_confirm_point_irreversible'] = 'Once applied, this action <strong>cannot be reversed or undone</strong>.';
$_ADDONLANG['wallet_confirm_amount_label'] = 'Amount to apply';
$_ADDONLANG['wallet_confirm_button']    = 'Confirm and Apply';
$_ADDONLANG['wallet_confirm_cancel']    = 'Cancel';

$_ADDONLANG['wallet_invalid_title']     = 'Invalid Amount';
$_ADDONLANG['wallet_invalid_close']     = 'Close';
$_ADDONLANG['wallet_invalid_not_numeric']  = 'Please enter a valid numeric amount.';
$_ADDONLANG['wallet_invalid_not_positive'] = 'The amount must be greater than zero.';
$_ADDONLANG['wallet_invalid_over_balance'] = 'The amount exceeds your available loyalty balance ({available}).';
$_ADDONLANG['wallet_invalid_over_invoice'] = 'The amount exceeds the remaining invoice balance ({invoice}).';

// ─── Client area — Gamified club widget ───────────────────────────────
$_ADDONLANG['tier_widget_title'] = 'Loyalty Club';
$_ADDONLANG['tier_widget_level_prefix'] = 'Your Tier:';
$_ADDONLANG['tier_widget_balance_prefix'] = 'Loyalty Balance:';
$_ADDONLANG['tier_widget_progress_label'] = 'Progress to {tier}';
// Phase 10.1 — navbar loyalty-balance button
$_ADDONLANG['navbar_balance_label']       = 'Loyalty';
$_ADDONLANG['navbar_balance_empty_hint']  = 'My Loyalty';
$_ADDONLANG['navbar_balance_title']       = 'Loyalty balance: {amount}';
// Phase 10.4 — Cart tier-discount badge
$_ADDONLANG['cart_badge_title']           = '{tier} Tier Discount Applied';
$_ADDONLANG['cart_badge_subtitle']        = 'Up to {pct}% off eligible items in your cart ({count}).';
// Phase 9.17 — homepage widget single-bar dominant-track caption
$_ADDONLANG['tier_widget_based_on_spend']  = 'Based on your spending';
$_ADDONLANG['tier_widget_based_on_wallet'] = 'Based on your wallet balance';
$_ADDONLANG['tier_widget_view_tx'] = 'View Transactions';
$_ADDONLANG['tier_widget_view_details'] = 'View full details';
$_ADDONLANG['tier_widget_max_tier'] = 'You have reached the highest tier!';
$_ADDONLANG['tier_widget_no_tier'] = 'Not yet ranked';
$_ADDONLANG['tier_widget_no_tier_hint'] = 'Make a purchase to qualify for your first tier.';

// ─── Client area — Downgrade banner ───────────────────────────────────
$_ADDONLANG['downgrade_title'] = 'Tier Downgrade Warning';
$_ADDONLANG['downgrade_message'] = 'You may lose your {tier} tier within the next {days} days.';
$_ADDONLANG['downgrade_keep'] = 'To maintain your current tier you can:';
$_ADDONLANG['downgrade_spend'] = 'Spend an additional {amount}';
$_ADDONLANG['downgrade_wallet'] = 'Or top up your wallet to at least {amount}';

// ─── Client area — Transactions page ──────────────────────────────────
$_ADDONLANG['tx_title'] = 'Loyalty Transactions';
$_ADDONLANG['tx_balance_title'] = 'Your Loyalty Balance';
$_ADDONLANG['tx_balance_subtitle'] = 'This credit can be applied to your unpaid invoices.';
$_ADDONLANG['tx_tier_label'] = 'Tier';
$_ADDONLANG['tx_buckets_title'] = 'Active Buckets (FIFO order)';
$_ADDONLANG['tx_history_title'] = 'Transaction History';
$_ADDONLANG['tx_col_date'] = 'Date';
$_ADDONLANG['tx_col_type'] = 'Type';
$_ADDONLANG['tx_col_amount'] = 'Amount';
$_ADDONLANG['tx_col_source'] = 'Source';
$_ADDONLANG['tx_col_description'] = 'Description';
$_ADDONLANG['tx_col_remaining'] = 'Remaining';
$_ADDONLANG['tx_col_expires'] = 'Expires';
$_ADDONLANG['tx_no_data'] = 'No transactions yet.';
$_ADDONLANG['tx_never'] = 'Never expires';
$_ADDONLANG['tx_expired'] = 'Expired';
$_ADDONLANG['tx_days_left'] = '{days} days left';
$_ADDONLANG['tx_page_x_of_y'] = 'Page {page} of {pages}';
$_ADDONLANG['tx_prev'] = '‹ Previous';
$_ADDONLANG['tx_next'] = 'Next ›';

// ─── Transaction type labels ──────────────────────────────────────────
$_ADDONLANG['type_earn'] = 'Earned';
$_ADDONLANG['type_manual_credit'] = 'Manual Credit';
$_ADDONLANG['type_refund'] = 'Refunded';
$_ADDONLANG['type_consume'] = 'Used';
$_ADDONLANG['type_manual_debit'] = 'Manual Debit';
$_ADDONLANG['type_expire'] = 'Expired';

// ─── Client area — Discount Code Builder ─────────────────────────────
$_ADDONLANG['builder_title'] = 'Build a Discount Code';
$_ADDONLANG['builder_subtitle'] = 'Convert your loyalty credit into a one-time discount coupon.';
$_ADDONLANG['builder_balance_label'] = 'Available loyalty balance';
$_ADDONLANG['builder_min_amount_label'] = 'Minimum amount per code';
$_ADDONLANG['builder_lifetime_label'] = 'Code lifetime';
$_ADDONLANG['builder_lifetime_value'] = '{days} days';
$_ADDONLANG['builder_amount_label'] = 'Amount to convert';
$_ADDONLANG['builder_amount_hint'] = 'Between {min} and {max}';
$_ADDONLANG['builder_warning_title'] = 'Important — please read before continuing';
$_ADDONLANG['builder_warning_irrevocable'] = 'Once generated, the loyalty credit used is <strong>non-refundable</strong>.';
$_ADDONLANG['builder_warning_onetime'] = 'The code can be used <strong>only once</strong>.';
$_ADDONLANG['builder_warning_clientlock'] = 'The code is locked to <strong>your account</strong>; other clients cannot use it.';
$_ADDONLANG['builder_warning_products'] = 'The code applies only to the eligible products listed below.';
$_ADDONLANG['builder_confirm_checkbox'] = 'I understand and accept these conditions.';
$_ADDONLANG['builder_submit_button'] = 'Generate Discount Code';
$_ADDONLANG['builder_no_eligible_products'] = 'No products are currently eligible for loyalty discount codes. Please contact support.';
$_ADDONLANG['builder_eligible_products_title'] = 'Eligible products';
$_ADDONLANG['builder_no_balance'] = 'You do not have enough loyalty credit to generate a discount code right now.';
$_ADDONLANG['builder_history_title'] = 'Your Discount Codes';
$_ADDONLANG['builder_no_codes'] = 'You have not generated any discount codes yet.';
$_ADDONLANG['builder_col_code'] = 'Code';
$_ADDONLANG['builder_col_amount'] = 'Amount';
$_ADDONLANG['builder_col_status'] = 'Status';
$_ADDONLANG['builder_col_expires'] = 'Expires';
$_ADDONLANG['builder_col_created'] = 'Created';
$_ADDONLANG['builder_status_active'] = 'Active';
$_ADDONLANG['builder_status_used'] = 'Used';
$_ADDONLANG['builder_status_expired'] = 'Expired';
$_ADDONLANG['builder_status_revoked'] = 'Revoked';
$_ADDONLANG['builder_success'] = 'Discount code {code} generated. It is valid until {expires}.';
$_ADDONLANG['builder_csrf_failed'] = 'Security token mismatch. Please reload the page and try again.';
$_ADDONLANG['builder_confirm_required'] = 'You must confirm the conditions to continue.';
$_ADDONLANG['builder_amount_too_low'] = 'Amount must be at least {min}.';
$_ADDONLANG['builder_amount_too_high'] = 'Amount must not exceed your available balance ({balance}).';
$_ADDONLANG['builder_amount_invalid'] = 'Please enter a valid amount.';
$_ADDONLANG['builder_no_products_configured'] = 'Discount code generation is currently disabled by the administrator.';
$_ADDONLANG['builder_back_to_transactions'] = '← Back to transactions';
$_ADDONLANG['builder_link_label'] = 'Convert balance to a discount code';

// ─── Admin — Discount Codes log ───────────────────────────────────────
$_ADDONLANG['admin_codes_title'] = 'Discount Codes';
$_ADDONLANG['admin_codes_subtitle'] = 'All customer-generated loyalty discount codes and their status.';
$_ADDONLANG['admin_codes_filter_status'] = 'Filter by status';
$_ADDONLANG['admin_codes_filter_all'] = 'All statuses';
$_ADDONLANG['admin_codes_filter_search'] = 'Search code or client ID';
$_ADDONLANG['admin_codes_btn_search'] = 'Search';
$_ADDONLANG['admin_codes_btn_clear'] = 'Clear';
$_ADDONLANG['admin_codes_col_id'] = '#';
$_ADDONLANG['admin_codes_col_code'] = 'Code';
$_ADDONLANG['admin_codes_col_client'] = 'Client';
$_ADDONLANG['admin_codes_col_amount'] = 'Amount';
$_ADDONLANG['admin_codes_col_status'] = 'Status';
$_ADDONLANG['admin_codes_col_created'] = 'Created';
$_ADDONLANG['admin_codes_col_expires'] = 'Expires';
$_ADDONLANG['admin_codes_col_used_at'] = 'Used at';
$_ADDONLANG['admin_codes_col_promotion'] = 'WHMCS Promo';
$_ADDONLANG['admin_codes_empty'] = 'No discount codes have been generated yet.';
$_ADDONLANG['admin_codes_action_revoke'] = 'Revoke';
$_ADDONLANG['admin_codes_revoke_confirm'] = 'Revoke code {code}? The underlying WHMCS promotion will be deleted. This cannot be undone.';
$_ADDONLANG['admin_codes_revoked'] = 'Code {code} revoked.';
$_ADDONLANG['admin_codes_revoke_failed'] = 'Revoke failed: {error}';
$_ADDONLANG['admin_codes_not_found'] = 'Code not found.';
$_ADDONLANG['admin_codes_card_total'] = 'Total Codes';
$_ADDONLANG['admin_codes_card_active'] = 'Active';
$_ADDONLANG['admin_codes_card_used'] = 'Used';
$_ADDONLANG['admin_codes_card_expired'] = 'Expired';

// ─── Cron job display name ────────────────────────────────────────────
$_ADDONLANG['cronjob_discount_code_cleanup'] = 'Discount Code Cleanup';

// ─── Unified Dashboard (Phase 9.2) ───────────────────────────────────
$_ADDONLANG['dashboard_title'] = 'Loyalty Club Dashboard';
$_ADDONLANG['dashboard_breadcrumb'] = 'Loyalty Club';
$_ADDONLANG['dashboard_tier_label'] = 'Your tier';
$_ADDONLANG['dashboard_tier_label_short'] = 'Tier';
$_ADDONLANG['dashboard_no_tier_heading'] = 'Welcome to the Loyalty Club';
$_ADDONLANG['dashboard_no_tier_sub'] = 'Make your first purchase to unlock your starter tier.';
$_ADDONLANG['dashboard_balance_label'] = 'Loyalty balance';
$_ADDONLANG['dashboard_member_since'] = 'Member since';
$_ADDONLANG['dashboard_lose_status_in'] = 'You\'ll lose {tier} status in {days} days';
$_ADDONLANG['dashboard_stay_btn'] = 'Stay {tier}';
$_ADDONLANG['dashboard_modal_title'] = 'Keep your {tier} tier';
$_ADDONLANG['dashboard_modal_intro'] = 'To keep your <strong>{tier}</strong> tier, complete <strong>ONE</strong> of the following actions before the deadline:';
$_ADDONLANG['dashboard_modal_close'] = 'Close';
$_ADDONLANG['dashboard_modal_aria_close'] = 'Close';
$_ADDONLANG['dashboard_keep_tier_actions'] = 'To keep your {tier} tier you can:';
$_ADDONLANG['dashboard_action_spend'] = 'Spend an additional {amount}';
$_ADDONLANG['dashboard_action_topup'] = 'Or top up your wallet to at least {amount}';

// Phase 11.1 — Dynamic, path-aware keep-tier recommendations.
// These replace the old static {dashboard_action_spend, dashboard_action_topup}
// pair. The dashboard controller picks which intro + bullet set fits the
// user's qualifying path (purchases vs wallet shortcut) and the tier's
// own settings.
$_ADDONLANG['dashboard_keep_intro_qualified_purchase'] = 'You qualified for <strong>{tier}</strong> through your purchases. Your eligibility is checked over a rolling <strong>{days}-day window</strong>, and recent purchases will soon roll out of it.';
$_ADDONLANG['dashboard_keep_intro_qualified_wallet']   = 'You qualified for <strong>{tier}</strong> by holding loyalty/wallet credit. Your wallet has now dropped below the threshold for this tier.';
$_ADDONLANG['dashboard_keep_intro_qualified_unknown']  = 'Your <strong>{tier}</strong> tier needs renewing. Either option below will keep it active past the deadline.';
$_ADDONLANG['dashboard_keep_intro_no_wallet_path']     = 'Your <strong>{tier}</strong> tier is a purchase-only tier. Top-ups don\'t count toward keeping it — you need real spend within the window.';

$_ADDONLANG['dashboard_keep_bullet_spend']        = 'Spend an additional <strong>{amount}</strong> on paid invoices on or before <strong>{date}</strong>.';
$_ADDONLANG['dashboard_keep_bullet_wallet_topup'] = 'Top up your wallet by <strong>{amount}</strong> to reach <strong>{target}</strong> (your tier\'s wallet-shortcut threshold).';
$_ADDONLANG['dashboard_keep_bullet_wallet_restore'] = 'Restore your wallet to at least <strong>{target}</strong> — that alone re-anchors your tier indefinitely. You currently hold {current}; you need to add <strong>{amount}</strong>.';

$_ADDONLANG['dashboard_keep_status_spend']  = 'Window spend so far: <strong>{current}</strong> of <strong>{target}</strong> required.';
$_ADDONLANG['dashboard_keep_status_wallet'] = 'Wallet balance: <strong>{current}</strong>{wallet_extra}.';
$_ADDONLANG['dashboard_keep_status_wallet_target'] = ' (tier shortcut threshold: {target})';
$_ADDONLANG['dashboard_keep_status_deadline'] = 'Deadline: <strong>{date}</strong> ({days} days left).';
$_ADDONLANG['dashboard_roadmap_title'] = 'Your roadmap to the next tier';
$_ADDONLANG['dashboard_next_tier_label'] = 'Next tier';
$_ADDONLANG['dashboard_max_tier_reached'] = 'You\'ve reached the highest tier!';
$_ADDONLANG['dashboard_max_tier_sub'] = 'Top of the club — congratulations.';
$_ADDONLANG['dashboard_current_spend_label'] = 'Current spend';
$_ADDONLANG['dashboard_target_label'] = 'Target';
$_ADDONLANG['dashboard_needed_label'] = 'Needed';
// Phase 9.7 — dual-metric tracks
$_ADDONLANG['dashboard_track_spend_title'] = 'Spending path';
$_ADDONLANG['dashboard_track_wallet_title'] = 'Wallet balance path';
$_ADDONLANG['dashboard_track_winner_badge'] = 'Active path';
$_ADDONLANG['dashboard_track_active_path'] = 'This is the metric currently granting your tier.';
$_ADDONLANG['dashboard_track_alt_path'] = 'Alternative path — either one is enough to reach the next tier.';
$_ADDONLANG['dashboard_track_or_divider'] = 'OR';
$_ADDONLANG['dashboard_track_metric_current'] = 'Current';
$_ADDONLANG['dashboard_track_metric_target'] = 'Target';
$_ADDONLANG['dashboard_track_metric_needed'] = 'Still needed';
$_ADDONLANG['dashboard_track_max_caption'] = 'Maxed out — both paths conquered.';
$_ADDONLANG['dashboard_track_wallet_disabled'] = 'Wallet shortcut not available for this tier.';
// Phase 9.10 — explicit "How to upgrade" CTA card
$_ADDONLANG['dashboard_upgrade_title'] = 'How do I reach the next tier?';
$_ADDONLANG['dashboard_upgrade_option_a'] = 'Option A';
$_ADDONLANG['dashboard_upgrade_option_b'] = 'Option B';
$_ADDONLANG['dashboard_upgrade_spend_title'] = 'Grow your purchases';
$_ADDONLANG['dashboard_upgrade_spend_body'] = 'You need {amount} more in purchases to reach {tier}.';
$_ADDONLANG['dashboard_upgrade_spend_how_intro'] = 'Your tier is calculated from your total purchases over the past {days} days:';
$_ADDONLANG['dashboard_upgrade_spend_how_buy']   = 'Ordering a new service';
$_ADDONLANG['dashboard_upgrade_spend_how_renew'] = 'Renewing an active service';
$_ADDONLANG['dashboard_upgrade_wallet_title'] = 'Top up your wallet';
$_ADDONLANG['dashboard_upgrade_wallet_body'] = 'Add {amount} to your WHMCS wallet balance — once your wallet reaches the threshold, you instantly qualify for {tier}.';
$_ADDONLANG['dashboard_upgrade_wallet_cta'] = 'Add funds';
$_ADDONLANG['dashboard_wallet_shortcut_note'] = 'Or top up your wallet to <strong>{amount}</strong> to qualify for <strong>{tier}</strong> instantly.';
$_ADDONLANG['dashboard_coupon_section_title'] = 'Convert credit to discount code';
$_ADDONLANG['dashboard_coupon_section_sub'] = 'Turn your loyalty balance into a one-time discount coupon.';
// ─── Spend Credits bento section ─────────────────────────────────────
$_ADDONLANG['dashboard_spend_section_title']  = 'Ways to Spend Your Credits';
$_ADDONLANG['dashboard_spend_section_sub']    = 'Your credit balance can be used in two ways — apply it directly on any invoice, or convert it into a shareable discount code.';
$_ADDONLANG['dashboard_spend_option_a_tag']   = 'Direct Payment';
$_ADDONLANG['dashboard_spend_option_a_title'] = 'Pay Invoices Directly';
$_ADDONLANG['dashboard_spend_option_a_body']  = 'You can apply your credit balance <strong>directly on any unpaid invoice</strong> — no code required. Open an invoice, look for the credit/apply-credit option, and your balance of <strong>{balance}</strong> will be deducted automatically.';
$_ADDONLANG['dashboard_spend_option_a_cta']   = 'View My Invoices';
$_ADDONLANG['dashboard_spend_option_b_tag']   = 'Discount Code';
$_ADDONLANG['dashboard_spend_option_b_title'] = 'Convert to Discount Code';
$_ADDONLANG['dashboard_spend_option_b_body']  = 'Prefer a reusable code? Convert part of your credit into a <strong>one-time discount code</strong> you can apply at checkout or save for a future order.';
$_ADDONLANG['dashboard_spend_create_code_btn'] = 'Create a Code';
$_ADDONLANG['dashboard_spend_cancel_code_btn'] = 'Cancel';
$_ADDONLANG['dashboard_coupon_min_label'] = 'Minimum amount';
$_ADDONLANG['dashboard_coupon_lifetime_label'] = 'Code lifetime';
$_ADDONLANG['dashboard_coupon_lifetime_value'] = '{days} days';
$_ADDONLANG['dashboard_coupon_amount_label'] = 'Amount to convert';
$_ADDONLANG['dashboard_coupon_warning'] = 'Once generated, the loyalty credit used is <strong>non-refundable</strong> and can be used only once.';
$_ADDONLANG['dashboard_coupon_confirm'] = 'I understand and accept these conditions';
$_ADDONLANG['dashboard_coupon_submit'] = 'Generate Discount Code';
$_ADDONLANG['dashboard_coupon_history_title']    = 'Your previous codes';
$_ADDONLANG['dashboard_eligible_services_btn']   = 'View Eligible Services';
$_ADDONLANG['dashboard_eligible_services_title'] = 'Eligible Services';
$_ADDONLANG['dashboard_eligible_services_intro'] = 'Your discount code is valid for the following services.';
$_ADDONLANG['dashboard_coupon_no_codes'] = 'You haven\'t generated any codes yet.';
$_ADDONLANG['dashboard_coupon_disabled_no_balance'] = 'You need at least {min} of loyalty balance to generate a code.';
$_ADDONLANG['dashboard_coupon_disabled_no_products'] = 'Coupon generation is currently disabled — please contact support.';
// ─── Earning Rates overview (client dashboard) ───────────────────────
$_ADDONLANG['dashboard_earn_rates_title']    = 'Earning Rates';
$_ADDONLANG['dashboard_earn_rates_sub']      = 'See how many loyalty credits you earn per product group, based on your tier.';
$_ADDONLANG['dashboard_earn_col_new']        = 'New Order';
$_ADDONLANG['dashboard_earn_col_renew']      = 'Renewal';
$_ADDONLANG['dashboard_earn_label_buy']      = 'Buy';
$_ADDONLANG['dashboard_earn_label_renew']    = 'Renew';
$_ADDONLANG['dashboard_earn_products_label'] = 'Included services';
$_ADDONLANG['dashboard_earn_no_rates']       = 'No earning rates have been configured yet.';
$_ADDONLANG['dashboard_earn_group_col']      = 'Product Group';
$_ADDONLANG['dashboard_earn_view_products']        = 'View Products';
$_ADDONLANG['dashboard_earn_modal_title']          = 'Products in Group';
$_ADDONLANG['dashboard_earn_modal_group_addons']   = 'Add-ons';
$_ADDONLANG['dashboard_earn_modal_group_tlds']     = 'Domain Extensions';
$_ADDONLANG['dashboard_earn_modal_product_count_suffix'] = 'eligible products';
$_ADDONLANG['dashboard_history_title'] = 'Transaction history';
$_ADDONLANG['dashboard_buckets_title'] = 'Active credit buckets (FIFO order)';
$_ADDONLANG['dashboard_guide_title'] = 'Loyalty Club rules';
$_ADDONLANG['dashboard_guide_rule_1'] = '<strong>Earn:</strong> every paid invoice contributes to your loyalty balance based on the configured earn rate.';
$_ADDONLANG['dashboard_guide_rule_2'] = '<strong>Tier qualification:</strong> tiers are evaluated based on your spend in the configured window. Higher tiers unlock larger discounts on eligible products.';
$_ADDONLANG['dashboard_guide_rule_3'] = '<strong>Expiration:</strong> credits expire after their configured lifetime. Use them or convert them into coupons before then.';
$_ADDONLANG['dashboard_guide_rule_4'] = '<strong>Coupon codes:</strong> codes generated from your balance are one-time use, locked to your account, and apply only to eligible products.';

// ─── Reports (Phase 9) ───────────────────────────────────────────────
$_ADDONLANG['reports_title'] = 'Reports';
$_ADDONLANG['reports_subtitle'] = 'Aggregate analytics across tiers, credit liability, redemptions, and discount codes.';
$_ADDONLANG['reports_section_tier_dist'] = 'Tier Distribution';
$_ADDONLANG['reports_section_liability'] = 'Outstanding Credit Liability';
$_ADDONLANG['reports_section_redemption'] = 'Redemption Patterns — Last 30 Days';
$_ADDONLANG['reports_section_top_clients'] = 'Top 10 Clients by Balance';
$_ADDONLANG['reports_section_code_stats'] = 'Discount Code Statistics';
$_ADDONLANG['reports_col_tier'] = 'Tier';
$_ADDONLANG['reports_col_type'] = 'Type';
$_ADDONLANG['reports_col_clients'] = 'Clients';
$_ADDONLANG['reports_col_percentage'] = '%';
$_ADDONLANG['reports_col_amount'] = 'Amount';
$_ADDONLANG['reports_col_count'] = 'Count';
$_ADDONLANG['reports_col_balance'] = 'Balance';
$_ADDONLANG['reports_col_client'] = 'Client';
$_ADDONLANG['reports_col_email'] = 'Email';
$_ADDONLANG['reports_liability_label_total'] = 'Total Liability';
$_ADDONLANG['reports_liability_label_buckets'] = 'Active Buckets';
$_ADDONLANG['reports_liability_label_clients'] = 'Clients with Balance';
$_ADDONLANG['reports_liability_label_avg'] = 'Avg';
$_ADDONLANG['reports_redemption_earned'] = 'Earned';
$_ADDONLANG['reports_redemption_consumed'] = 'Consumed';
$_ADDONLANG['reports_redemption_expired'] = 'Expired';
$_ADDONLANG['reports_redemption_refunded'] = 'Refunded';
$_ADDONLANG['reports_redemption_net'] = 'Net change';
$_ADDONLANG['reports_codes_total'] = 'Total Codes';
$_ADDONLANG['reports_codes_active'] = 'Active';
$_ADDONLANG['reports_codes_used'] = 'Used';
$_ADDONLANG['reports_codes_expired'] = 'Expired';
$_ADDONLANG['reports_codes_revoked'] = 'Revoked';
$_ADDONLANG['reports_codes_total_value'] = 'Total Value Issued';
$_ADDONLANG['reports_codes_total_value_used'] = 'Total Value Redeemed';
$_ADDONLANG['reports_no_data'] = 'No data yet.';
$_ADDONLANG['reports_view_client'] = 'View';
$_ADDONLANG['cronjob_expiring_soon_notification'] = 'Expiring-Soon Notification';

// ─── Phase 8 — SMS bodies (160-char-friendly) ─────────────────────────
$_ADDONLANG['sms_tier_promoted'] = 'Congrats! Your loyalty tier has been upgraded to {tier}.';
$_ADDONLANG['sms_downgrade_warning'] = 'Heads-up: your {tier} tier expires in {days} days. Top up to keep it.';
$_ADDONLANG['sms_expiring_soon'] = 'Reminder: {amount} of loyalty credit expires in {days} days. Use it before then.';
$_ADDONLANG['sms_discount_code_issued'] = 'Your loyalty discount code {code} for {amount} is ready.';

// ─── Phase 8 — cart validation error messages ─────────────────────────
$_ADDONLANG['cart_code_belongs_to_another_client'] = 'This loyalty discount code is locked to another account and cannot be used here.';
$_ADDONLANG['cart_code_not_active'] = 'This loyalty discount code is no longer active (expired, used, or revoked).';

// ─── Source labels ────────────────────────────────────────────────────
$_ADDONLANG['source_invoice'] = 'Invoice';
$_ADDONLANG['source_manual'] = 'Admin';
$_ADDONLANG['source_expiration'] = 'System (expiration)';
$_ADDONLANG['source_discount_code'] = 'Discount Code';
$_ADDONLANG['source_refund'] = 'Refund';
$_ADDONLANG['source_migration'] = 'Data Migration';

// ─── Phase 11.3 — Audit Logging (Settings → Logging tab) ──────────
$_ADDONLANG['settings_panel_logging']     = 'Audit Log Settings';
$_ADDONLANG['settings_panel_logging_sub'] = 'Control whether high-signal events are recorded and how long they are retained. The viewer with full filtering lives on the dedicated <a href="addonmodules.php?module=loyaltySystem&action=audit-log">Audit Log</a> page.';
$_ADDONLANG['settings_field_audit_enabled']  = 'Enable audit logging (master switch)';
$_ADDONLANG['settings_help_audit_enabled']   = 'When off, the module records NO audit events to the database. Every <code>AuditLogger::record()</code> call short-circuits at line 1 without any DB I/O. Use this only when you need maximum performance under load or temporary forensic silence — the default is ON.';
$_ADDONLANG['settings_field_audit_retention']= 'Retention (days)';
$_ADDONLANG['settings_help_audit_retention'] = 'Rows older than this are deleted by the daily auto-prune cron. Chunked deletion (500 rows / 50ms sleep / 100k row cap per run) so the prune never locks the table. Range: 7–3650 days. Default 90.';
$_ADDONLANG['settings_logging_stat_total']   = 'Total rows';
$_ADDONLANG['settings_logging_window_range'] = 'Current window: %s → %s';

// ─── Phase 11.3 — Audit Log viewer page ───────────────────────────
$_ADDONLANG['audit_log_title']            = 'Audit Log';
$_ADDONLANG['audit_log_subtitle']         = 'High-signal events from across the module. Filter by client, event type, severity, or date.';
$_ADDONLANG['audit_log_export_csv']       = 'Export current view (CSV)';
$_ADDONLANG['audit_log_disabled_title']   = 'Audit logging is currently disabled.';
$_ADDONLANG['audit_log_disabled_msg_html']= 'No new events will be recorded until the master switch is re-enabled at <a href="addonmodules.php?module=loyaltySystem&action=settings&tab=logging">Settings → Logging</a>. Existing rows remain queryable.';
$_ADDONLANG['audit_log_total_rows']       = 'Total rows';
$_ADDONLANG['audit_log_retention_label']  = 'Retention';
$_ADDONLANG['audit_log_filter_client']    = 'Client ID';
$_ADDONLANG['audit_log_filter_severity']  = 'Severity';
$_ADDONLANG['audit_log_filter_severity_any'] = 'Any';
$_ADDONLANG['audit_log_filter_from']      = 'From date';
$_ADDONLANG['audit_log_filter_to']        = 'To date';
$_ADDONLANG['audit_log_filter_search']    = 'Search text (message / context)';
$_ADDONLANG['audit_log_filter_search_placeholder'] = 'invoice id, transid, error keyword…';
$_ADDONLANG['audit_log_filter_event_types']= 'Event types';
$_ADDONLANG['audit_log_apply_filters']    = 'Apply filters';
$_ADDONLANG['audit_log_clear_filters']    = 'Clear';
$_ADDONLANG['audit_log_result_count']     = '%s rows match';
$_ADDONLANG['audit_log_col_time']         = 'Time';
$_ADDONLANG['audit_log_col_event']        = 'Event';
$_ADDONLANG['audit_log_col_client']       = 'Client';
$_ADDONLANG['audit_log_col_amount']       = 'Amount';
$_ADDONLANG['audit_log_col_related']      = 'Related';
$_ADDONLANG['audit_log_col_message']      = 'Message / Context';
$_ADDONLANG['audit_log_empty']            = 'No matching events. Try widening the filters or check that audit logging is enabled.';
$_ADDONLANG['audit_log_page_of']          = 'Page %d of %d';
$_ADDONLANG['audit_log_page_prev']        = 'Previous';
$_ADDONLANG['audit_log_page_next']        = 'Next';

// View-link helper rendered inside the Logging settings tab body.
$_ADDONLANG['settings_logging_view_link_html'] = 'Open the full <a href="addonmodules.php?module=loyaltySystem&action=audit-log"><strong>Audit Log viewer</strong></a> for filterable search by client, event type, severity, and date.';

// ─── Phase 12 — Marketing Segments page ───────────────────────────
$_ADDONLANG['nav_marketing_segments']         = 'Marketing Segments';
$_ADDONLANG['marketing_page_title']           = 'Marketing Segments';
$_ADDONLANG['marketing_page_subtitle']        = 'Build customer segments by combining filters, preview results, and export to CSV for email and SMS campaigns.';
$_ADDONLANG['marketing_rollout_scope']        = 'Segments are restricted to %s — customers outside the rollout are invisible to this engine.';
$_ADDONLANG['marketing_builder_title']        = 'Filter Builder';
$_ADDONLANG['marketing_builder_sub']          = 'Pick one or more filters. All filters AND together by default. Run a preview before exporting.';
$_ADDONLANG['marketing_no_filters_yet']       = 'No filters added yet. Click "+ Add Filter" to begin.';
$_ADDONLANG['marketing_add_filter']           = 'Add Filter';
$_ADDONLANG['marketing_pick_filter']          = 'Browse available filters';
$_ADDONLANG['marketing_run_preview']          = 'Run Preview';
$_ADDONLANG['marketing_export_csv']           = 'Export CSV';
$_ADDONLANG['marketing_mandatory_title']      = 'Always enforced';
$_ADDONLANG['marketing_mandatory_rollout']    = 'Only customers in the current rollout scope are visible.';
$_ADDONLANG['marketing_mandatory_optout']     = 'Customers who have opted out of marketing emails are excluded automatically.';
$_ADDONLANG['marketing_preview_title']        = 'Preview (first 100)';
$_ADDONLANG['marketing_preview_empty']        = 'Run a preview to see matching customers.';
// Phase 13 hotfix — Sort By controls
$_ADDONLANG['marketing_sort_by']              = 'Sort by';
$_ADDONLANG['marketing_sort_client_id']       = 'Client ID';
$_ADDONLANG['marketing_sort_first_name']      = 'First name';
$_ADDONLANG['marketing_sort_last_name']       = 'Last name';
$_ADDONLANG['marketing_sort_email']           = 'Email';
$_ADDONLANG['marketing_sort_signup_date']     = 'Signup date';
$_ADDONLANG['marketing_sort_country']         = 'Country';
$_ADDONLANG['marketing_sort_status']          = 'Status';
$_ADDONLANG['marketing_sort_asc']             = 'Ascending';
$_ADDONLANG['marketing_sort_desc']            = 'Descending';
// Phase 13 hotfix — compiled-SQL debug panel
$_ADDONLANG['marketing_debug_summary']        = 'Compiled SQL (debug)';
$_ADDONLANG['marketing_recent_exports']       = 'Recent Exports (last 7 days)';
$_ADDONLANG['marketing_no_recent_exports']    = 'No recent exports.';
$_ADDONLANG['marketing_jobs_col_id']          = 'Job';
$_ADDONLANG['marketing_jobs_col_created']     = 'Created';
$_ADDONLANG['marketing_jobs_col_status']      = 'Status';
$_ADDONLANG['marketing_jobs_col_rows']        = 'Rows';
$_ADDONLANG['marketing_jobs_col_action']      = 'Action';
$_ADDONLANG['marketing_download']             = 'Download';
$_ADDONLANG['marketing_view_error']           = 'View error';
$_ADDONLANG['marketing_export_queued']        = 'Export of %s customers has been queued as background job #%d. It will be ready to download within 5 minutes.';
$_ADDONLANG['marketing_export_failed']        = 'Export failed: %s';
$_ADDONLANG['marketing_export_missing_id']    = 'Missing or invalid job ID.';
$_ADDONLANG['marketing_export_access_denied'] = 'You do not have access to this export.';
$_ADDONLANG['marketing_export_not_ready']     = 'This export is not yet ready or its file is no longer available.';

// Filter group labels
$_ADDONLANG['segment_group_identity']     = 'Client Identity';
$_ADDONLANG['segment_group_tier']         = 'Loyalty Tier';
$_ADDONLANG['segment_group_points']       = 'Points Balance';
$_ADDONLANG['segment_group_spending']     = 'Spending Behavior';
$_ADDONLANG['segment_group_services']     = 'Services & Products';
$_ADDONLANG['segment_group_engagement']   = 'Engagement';
$_ADDONLANG['segment_group_segmentation'] = 'Custom Segmentation';

// Filter labels — Group A (Identity)
$_ADDONLANG['segment_filter_client_status']     = 'Client Status';
$_ADDONLANG['segment_filter_country']           = 'Country';
$_ADDONLANG['segment_filter_state']             = 'State / Region';
$_ADDONLANG['segment_filter_currency']          = 'Currency';
$_ADDONLANG['segment_filter_language']          = 'Language';
$_ADDONLANG['segment_filter_email_domain']      = 'Email Domain';
$_ADDONLANG['segment_filter_email_domain_help'] = 'e.g. gmail.com — matches anything after @';
$_ADDONLANG['segment_filter_signup_date']       = 'Signup Date Range';
$_ADDONLANG['segment_filter_last_login_days']   = 'Logged in within N days';
$_ADDONLANG['segment_filter_client_group']      = 'WHMCS Client Group';

// Filter labels — Group B (Tier)
$_ADDONLANG['segment_filter_current_tier']            = 'Current Tier';
$_ADDONLANG['segment_filter_tier_assigned_days']      = 'Tier assigned within N days';
$_ADDONLANG['segment_filter_tier_assigned_days_help'] = 'Recently-promoted customers';
$_ADDONLANG['segment_filter_tier_method']             = 'Qualification Method';
$_ADDONLANG['segment_filter_at_risk_downgrade']       = 'At risk of downgrade';
$_ADDONLANG['segment_filter_no_tier']                 = 'No tier assigned';

// Filter labels — Group C (Points)
$_ADDONLANG['segment_filter_available_balance']        = 'Available Points Balance';
$_ADDONLANG['segment_filter_available_balance_help']   = 'Sum of all unused buckets';
$_ADDONLANG['segment_filter_lifetime_earned']          = 'Lifetime Points Earned';
$_ADDONLANG['segment_filter_lifetime_spent']           = 'Lifetime Points Spent';
$_ADDONLANG['segment_filter_has_unused_balance']       = 'Has unused balance';
$_ADDONLANG['segment_filter_has_expiring_within_days'] = 'Has points expiring within N days';
$_ADDONLANG['segment_filter_last_earn_days']           = 'Earned points within N days';
$_ADDONLANG['segment_filter_last_spend_days']          = 'Spent points within N days';
$_ADDONLANG['segment_filter_never_spent']              = 'Never spent any points';

// Filter labels — Group D (Spending)
$_ADDONLANG['segment_filter_lifetime_spend']            = 'Lifetime Spend';
$_ADDONLANG['segment_filter_spend_last_days']           = 'Spend in last N days';
$_ADDONLANG['segment_filter_spend_last_days_help']      = 'Combined with a min/max amount';
$_ADDONLANG['segment_filter_qualifying_spend_last_days']      = 'Min. qualifying spend in last N days';
$_ADDONLANG['segment_filter_qualifying_spend_last_days_help'] = 'Uses the exact tier-engine calculation (net payments, converted to base currency) — matches tier evaluation. Enter days + minimum spend.';
$_ADDONLANG['segment_filter_paid_invoice_count']        = 'Paid invoice count';
$_ADDONLANG['segment_filter_days_since_last_invoice']   = 'Paid an invoice within N days';
$_ADDONLANG['segment_filter_has_overdue']               = 'Has overdue invoice';

// Filter labels — Group E (Services)
$_ADDONLANG['segment_filter_owns_loyalty_group']     = 'Owns product in loyalty group';
$_ADDONLANG['segment_filter_active_services_count']  = 'Active services count';
$_ADDONLANG['segment_filter_hosting_status']         = 'Has hosting in status';
$_ADDONLANG['segment_filter_domain_expiring_days']   = 'Has domain expiring within N days';

// Filter labels — Group F (Engagement)
$_ADDONLANG['segment_filter_has_redeemed_coupon']         = 'Has redeemed a loyalty coupon';
$_ADDONLANG['segment_filter_has_active_coupon']           = 'Has an active loyalty coupon';
$_ADDONLANG['segment_filter_received_downgrade_warning']  = 'Received downgrade warning';

// Filter labels — Group G (Segmentation)
$_ADDONLANG['segment_filter_in_specific_whmcs_group'] = 'In specific WHMCS client group';

// Option labels
$_ADDONLANG['segment_status_active']        = 'Active';
$_ADDONLANG['segment_status_inactive']      = 'Inactive';
$_ADDONLANG['segment_status_closed']        = 'Closed';
$_ADDONLANG['segment_tier_method_purchase'] = 'By Purchase';
$_ADDONLANG['segment_tier_method_wallet']   = 'By Wallet Balance';

// Rollout-scope display labels
$_ADDONLANG['segment_rollout_label_disabled']         = 'no customers (rollout disabled)';
$_ADDONLANG['segment_rollout_label_specific_clients'] = 'specific clients only';
$_ADDONLANG['segment_rollout_label_client_groups']    = 'specific WHMCS client groups';
$_ADDONLANG['segment_rollout_label_global']           = 'all customers (global rollout)';

// ─── Phase 13 — RBAC ──────────────────────────────────────────────
$_ADDONLANG['nav_permissions']                = 'Permissions';

$_ADDONLANG['rbac_page_title']                = 'Permissions';
$_ADDONLANG['rbac_page_subtitle']             = 'Grant granular access to module sections based on WHMCS admin roles and specific admins.';

$_ADDONLANG['rbac_bootstrap_title']           = 'Bootstrap mode';
$_ADDONLANG['rbac_bootstrap_message']         = 'No permissions are assigned yet. Every admin who can reach this module currently has full access. Save your first assignment below to enable RBAC enforcement.';

$_ADDONLANG['rbac_configured_title']          = 'RBAC active';
$_ADDONLANG['rbac_configured_message']        = 'Permissions configured for %d roles and %d admins. Unassigned roles default to no access.';

$_ADDONLANG['rbac_section_roles']             = 'Role permissions';
$_ADDONLANG['rbac_section_roles_sub']         = 'Grant scopes to WHMCS admin roles. Every admin with that role inherits these scopes.';
$_ADDONLANG['rbac_section_admins']            = 'Admin-specific overrides';
$_ADDONLANG['rbac_section_admins_sub']        = 'Additional per-admin scope grants. These add to (do not replace) the admin\'s role scopes.';

$_ADDONLANG['rbac_col_role']                  = 'WHMCS Role';
$_ADDONLANG['rbac_col_admin']                 = 'Admin';
$_ADDONLANG['rbac_col_wildcard']              = 'All scopes (*)';
$_ADDONLANG['rbac_col_autofull']              = 'Auto Full';
$_ADDONLANG['rbac_wildcard_all']              = 'All';

$_ADDONLANG['rbac_no_roles_in_whmcs']         = 'No WHMCS admin roles found.';
$_ADDONLANG['rbac_no_admins']                 = 'No WHMCS admins found.';

$_ADDONLANG['rbac_save_button']               = 'Save permissions';
$_ADDONLANG['rbac_save_success']              = 'Permissions saved.';
$_ADDONLANG['rbac_save_failed']               = 'Failed to save permissions: {error}';
$_ADDONLANG['rbac_settings_tab_denied']       = 'Your role does not have permission to save the {tab} tab (requires scope: {scope}).';

// Scope group labels (matrix UI column headers)
$_ADDONLANG['rbac_scope_group_dashboard']     = 'Dashboard & Visibility';
$_ADDONLANG['rbac_scope_group_config']        = 'Loyalty Configuration';
$_ADDONLANG['rbac_scope_group_credit']        = 'Customer Credit';
$_ADDONLANG['rbac_scope_group_system']        = 'System Configuration';
$_ADDONLANG['rbac_scope_group_marketing']     = 'Marketing';
$_ADDONLANG['rbac_scope_group_rbac']          = 'RBAC';

// Individual scope labels
$_ADDONLANG['rbac_scope_view_dashboard']           = 'View Dashboard';
$_ADDONLANG['rbac_scope_view_reports']             = 'View Reports';
$_ADDONLANG['rbac_scope_view_audit_log']           = 'View Audit Log';
$_ADDONLANG['rbac_scope_purge_audit_log']          = 'Clear All Audit Logs (Full Admins only)';
$_ADDONLANG['rbac_scope_manage_tiers']             = 'Manage Tiers';
$_ADDONLANG['rbac_scope_manage_product_groups']    = 'Manage Product Groups';
$_ADDONLANG['rbac_scope_manage_discount_codes']    = 'Manage Discount Codes';
$_ADDONLANG['rbac_scope_view_credit']              = 'View Credit (read-only)';
$_ADDONLANG['rbac_scope_manage_credit']                  = 'Manage Credit (grant/debit)';
$_ADDONLANG['rbac_scope_manage_client_loyalty_popup']    = 'Client Credit Popup (view & manage per-client)';
$_ADDONLANG['rbac_scope_view_settings']                  = 'View Settings';
$_ADDONLANG['rbac_scope_manage_settings']          = 'Save Settings (most tabs)';
$_ADDONLANG['rbac_scope_manage_rollout']           = 'Save Rollout tab';
$_ADDONLANG['rbac_scope_manage_logging']           = 'Save Logging tab';
$_ADDONLANG['rbac_scope_view_marketing_segments']  = 'View Marketing Segments';
$_ADDONLANG['rbac_scope_export_marketing_data']    = 'Export Marketing Data (CSV)';
$_ADDONLANG['rbac_scope_manage_permissions']       = 'Manage Permissions (RBAC)';

// Access-denied page
$_ADDONLANG['rbac_denied_title']             = 'Access Denied';
$_ADDONLANG['rbac_denied_subtitle']          = 'You do not have permission for the requested section.';
$_ADDONLANG['rbac_denied_none_title']        = 'No permissions assigned';
$_ADDONLANG['rbac_denied_none_message']      = 'Your role %s does not have any scopes assigned in this module. Please contact a Loyalty System administrator to request access.';
$_ADDONLANG['rbac_denied_specific_title']    = 'Section access required';
$_ADDONLANG['rbac_denied_specific_message']  = 'This section requires the %s scope, which your role %s does not currently have.';
$_ADDONLANG['rbac_denied_accessible_title']  = 'Sections you can access';
$_ADDONLANG['rbac_denied_help_attempted']    = 'Attempted action';
$_ADDONLANG['rbac_denied_help_required']     = 'Required scope';
