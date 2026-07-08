<?php
/**
 * بسته زبان فارسی — سیستم وفاداری.
 * تمامی کلیدها در english.php تعریف شده‌اند. کلیدهای فاقد ترجمه به انگلیسی برمی‌گردند.
 */

// ─── Module identity ──────────────────────────────────────────────────
$_ADDONLANG['module_name'] = 'سیستم وفاداری';
$_ADDONLANG['module_description'] = 'دسته‌بندی کاربران، اعتبار وفاداری (FIFO)، ماتریس تخفیف و کدهای تخفیف ساخت کاربر.';

// ─── Common ───────────────────────────────────────────────────────────
$_ADDONLANG['common_save'] = 'ذخیره تغییرات';
$_ADDONLANG['common_cancel'] = 'انصراف';
$_ADDONLANG['common_delete'] = 'حذف';
$_ADDONLANG['common_edit'] = 'ویرایش';
$_ADDONLANG['common_create'] = 'ایجاد';
$_ADDONLANG['common_back'] = '← بازگشت';
$_ADDONLANG['common_actions'] = 'عملیات';
$_ADDONLANG['common_status'] = 'وضعیت';
$_ADDONLANG['common_active'] = 'فعال';
$_ADDONLANG['common_inactive'] = 'غیرفعال';
$_ADDONLANG['common_yes'] = 'بله';
$_ADDONLANG['common_no'] = 'خیر';
$_ADDONLANG['common_never'] = 'هیچ‌گاه';
$_ADDONLANG['common_optional'] = 'اختیاری';
$_ADDONLANG['common_required'] = 'الزامی';
$_ADDONLANG['common_name'] = 'نام';
$_ADDONLANG['common_description'] = 'توضیحات';
$_ADDONLANG['common_amount'] = 'مبلغ';
$_ADDONLANG['common_date'] = 'تاریخ';
$_ADDONLANG['common_type'] = 'نوع';
$_ADDONLANG['common_source'] = 'منبع';
$_ADDONLANG['common_search'] = 'جستجو';
$_ADDONLANG['common_clear'] = 'پاک کردن';
$_ADDONLANG['common_view'] = 'مشاهده';
$_ADDONLANG['common_close'] = 'بستن';
$_ADDONLANG['common_back_to_list'] = '← بازگشت';
$_ADDONLANG['common_page_x_of_y'] = 'صفحه {page} از {pages}';
$_ADDONLANG['common_prev'] = '← قبلی';
$_ADDONLANG['common_next'] = 'بعدی →';
$_ADDONLANG['common_confirm_delete'] = 'این مورد حذف شود؟ این عملیات قابل بازگشت نیست.';

// ─── Navigation ───────────────────────────────────────────────────────
$_ADDONLANG['nav_dashboard'] = 'داشبورد';
$_ADDONLANG['nav_tiers'] = 'سطوح';
$_ADDONLANG['nav_product_groups'] = 'گروه‌های محصول';
$_ADDONLANG['nav_manage_credit'] = 'مدیریت اعتبار';
$_ADDONLANG['nav_discount_codes'] = 'کدهای تخفیف';
$_ADDONLANG['nav_reports'] = 'گزارش‌ها';
$_ADDONLANG['nav_audit_log'] = 'تاریخچه رویدادها';
$_ADDONLANG['nav_settings'] = 'تنظیمات';
$_ADDONLANG['nav_module_label'] = 'افزونه';

// ─── Flash messages ───────────────────────────────────────────────────
$_ADDONLANG['flash_saved'] = 'با موفقیت ذخیره شد.';
$_ADDONLANG['flash_save_failed'] = 'خطا در ذخیره: {error}';
$_ADDONLANG['flash_deleted'] = 'حذف شد.';
$_ADDONLANG['flash_not_found'] = 'مورد یافت نشد.';
$_ADDONLANG['flash_csrf_failed'] = 'توکن امنیتی نامعتبر است. لطفاً صفحه را بارگذاری مجدد کنید.';
$_ADDONLANG['flash_status_changed'] = 'وضعیت تغییر کرد.';

// ─── Dashboard ────────────────────────────────────────────────────────
$_ADDONLANG['dashboard_title'] = 'داشبورد';
$_ADDONLANG['dashboard_subtitle'] = 'نمای کلی از برنامه وفاداری شما.';
$_ADDONLANG['dashboard_module_version'] = 'افزونه نسخه {version}';
$_ADDONLANG['dashboard_card_clients'] = 'مشتریان ثبت‌شده';
$_ADDONLANG['dashboard_card_clients_hint'] = 'دارای سطح کاربری';
$_ADDONLANG['dashboard_card_credit'] = 'اعتبار در گردش';
$_ADDONLANG['dashboard_card_credit_hint'] = 'بر مبنای ارز پایه';
$_ADDONLANG['dashboard_card_tiers'] = 'سطوح فعال';
$_ADDONLANG['dashboard_card_tiers_hint'] = 'تعاریف سطح فعال';
$_ADDONLANG['dashboard_card_groups'] = 'گروه‌های محصول';
$_ADDONLANG['dashboard_card_groups_hint'] = 'گروه‌های پیکربندی‌شده';
$_ADDONLANG['dashboard_cron_title'] = 'وظایف زمان‌بندی شده';
$_ADDONLANG['dashboard_cron_run_due'] = 'اجرای موارد در صف';
$_ADDONLANG['dashboard_cron_run_due_tooltip'] = 'همزمان — وظایفی که فاصله زمانی‌شان گذشته را فوری اجرا می‌کند (مانند تیک عادی کرون)';
$_ADDONLANG['dashboard_cron_force_all'] = 'اجرای اجباری همه';
$_ADDONLANG['dashboard_cron_force_all_tooltip'] = 'صف ناهمزمان — همه وظایف را با محدوده گسترده در تیک بعدی کرون اجرا می‌کند (~۵ دقیقه)';
$_ADDONLANG['dashboard_cron_force_all_confirm'] = 'اجرای اجباری همه وظایف در صف قرار گیرد؟ در تیک بعدی کرون اجرا خواهد شد (حداکثر ~۵ دقیقه).';
$_ADDONLANG['dashboard_cron_force_run'] = 'اجرای اجباری';
$_ADDONLANG['dashboard_cron_col_job'] = 'وظیفه';
$_ADDONLANG['dashboard_cron_col_interval'] = 'فاصله';
$_ADDONLANG['dashboard_cron_col_last_run'] = 'آخرین اجرا';
$_ADDONLANG['dashboard_cron_col_affected'] = 'تأثیر';
$_ADDONLANG['dashboard_cron_col_next_due'] = 'اجرای بعدی';
$_ADDONLANG['dashboard_cron_col_progress'] = 'پیشرفت';
$_ADDONLANG['dashboard_cron_took'] = 'مدت';
$_ADDONLANG['dashboard_cron_starting'] = 'در حال شروع…';
$_ADDONLANG['dashboard_cron_stalled'] = 'متوقف‌شده';
$_ADDONLANG['dashboard_cron_empty'] = 'وظیفه‌ای ثبت نشده است.';
$_ADDONLANG['dashboard_cron_never'] = 'هرگز';
$_ADDONLANG['dashboard_cron_overdue'] = 'گذشته';
$_ADDONLANG['dashboard_cron_success'] = 'موفق';
$_ADDONLANG['dashboard_cron_failed'] = 'ناموفق';
$_ADDONLANG['dashboard_cron_running'] = 'در حال اجرا';
$_ADDONLANG['dashboard_cron_no_due'] = 'زمان‌بند اجرا شد: هیچ وظیفه‌ای آماده اجرا نبود.';
$_ADDONLANG['dashboard_cron_no_jobs'] = 'وظیفه‌ای ثبت نشده است.';
$_ADDONLANG['dashboard_cron_scheduler_ran'] = 'زمان‌بند اجرا شد';
$_ADDONLANG['dashboard_cron_force_ran'] = 'تمام وظایف اجرا شدند';
$_ADDONLANG['dashboard_cron_unknown_job'] = 'وظیفه ناشناخته: {job}';
$_ADDONLANG['dashboard_cron_job_ran'] = 'وظیفه «{job}» با موفقیت اجرا شد — {summary}';
$_ADDONLANG['dashboard_cron_job_failed'] = 'وظیفه «{job}» با خطا مواجه شد: {error}';
// Phase 16 — صف ناهمزمان برای اجرای اجباری
$_ADDONLANG['dashboard_cron_force_queued']  = 'اجرای اجباری در صف قرار گرفت — تمام وظایف در تیک بعدی کرون با محدوده گسترده اجرا می‌شوند (~۵ دقیقه).';
$_ADDONLANG['dashboard_cron_job_queued']    = 'اجرای اجباری «{job}» در صف قرار گرفت — تمام وظایف در تیک بعدی کرون اجرا می‌شوند (~۵ دقیقه).';
$_ADDONLANG['dashboard_cron_queue_notice']  = 'یک اجرای اجباری در انتظار است. تمام وظایف با محدوده گسترده در تیک بعدی کرون اجرا می‌شوند. دکمه‌ها پس از پردازش صف به‌طور خودکار فعال می‌شوند.';
$_ADDONLANG['dashboard_roadmap_title'] = 'نقشه راه پیاده‌سازی';

$_ADDONLANG['cronjob_tier_recalculation'] = 'بازارزیابی سطوح';
$_ADDONLANG['cronjob_expiration_sweep'] = 'پاک‌سازی منقضی‌ها';
$_ADDONLANG['cronjob_downgrade_warning'] = 'هشدار افت سطح';

// ─── Settings ─────────────────────────────────────────────────────────
$_ADDONLANG['settings_title'] = 'تنظیمات';
$_ADDONLANG['settings_subtitle'] = 'پیکربندی رفتار سراسری برنامه وفاداری.';
$_ADDONLANG['settings_saved'] = 'تنظیمات با موفقیت ذخیره شد.';
$_ADDONLANG['settings_save_failed'] = 'خطا در ذخیره: {error}';
$_ADDONLANG['settings_tab_rollout'] = 'فعال‌سازی مرحله‌ای';
$_ADDONLANG['settings_tab_logging'] = 'گزارش‌گیری';
$_ADDONLANG['settings_tab_general'] = 'عمومی';
$_ADDONLANG['settings_tab_earn'] = 'قوانین کسب امتیاز';
$_ADDONLANG['settings_tab_codes'] = 'کدهای تخفیف';
$_ADDONLANG['settings_tab_tier_eval'] = 'ارزیابی سطوح';
$_ADDONLANG['settings_tab_cron_jobs'] = 'وظایف زمان‌بندی';
$_ADDONLANG['settings_tab_notifications'] = 'اطلاع‌رسانی';
$_ADDONLANG['settings_tab_sms'] = 'درگاه پیامک';

// فاز 11.2 — تب فعال‌سازی مرحله‌ای در محیط عملیاتی.
$_ADDONLANG['settings_panel_rollout'] = 'فعال‌سازی مرحله‌ای محصول';
$_ADDONLANG['settings_panel_rollout_sub'] = 'ماژول وفاداری را به‌صورت کنترل‌شده در محیط زنده فعال کنید. به‌صورت پیش‌فرض، ماژول برای همه کاربران غیرفعال است — برای نمایش امکانات، یکی از حالت‌های زیر را انتخاب کنید.';
$_ADDONLANG['settings_field_rollout_mode'] = 'حالت فعال‌سازی';
$_ADDONLANG['settings_help_rollout_mode'] = 'با تغییر حالت، مقادیر مربوط به سایر حالت‌ها به‌صورت خودکار پاک می‌شود. در هر زمان فقط یک حالت فعال است.';
$_ADDONLANG['settings_field_rollout_client_ids'] = 'شناسه کاربران خاص';
$_ADDONLANG['settings_help_rollout_client_ids'] = 'شناسه‌های مشتری WHMCS را با کاما، فاصله یا خط جدید جدا کنید. تنها این کاربران امکانات وفاداری را می‌بینند. مناسب برای تست با ۱ تا ۵ حساب داخلی.';
$_ADDONLANG['settings_field_rollout_groups'] = 'گروه‌های مشتری WHMCS';
$_ADDONLANG['settings_help_rollout_groups'] = 'یک یا چند گروه مشتری WHMCS را انتخاب کنید. عضویت در این گروه‌ها از طریق Setup → Client Groups مدیریت می‌شود و تغییرات بلافاصله اعمال می‌شوند.';
$_ADDONLANG['settings_field_rollout_groups_empty'] = 'هیچ گروه مشتری در WHMCS تعریف نشده است. ابتدا از مسیر Setup → Client Groups یک گروه ایجاد کنید.';
$_ADDONLANG['settings_rollout_group_member_count'] = '%d کاربر';

$_ADDONLANG['settings_rollout_mode_disabled']      = 'غیرفعال';
$_ADDONLANG['settings_rollout_mode_disabled_desc'] = 'ماژول کاملاً غیرفعال است. هیچ کاربری امکانات وفاداری را نمی‌بیند، عملیات Cron مرتبط با وفاداری اجرا نمی‌شود و هیچ هوک جانبی ماژول اثر نمی‌گذارد.';
$_ADDONLANG['settings_rollout_mode_specific']      = 'کاربران خاص';
$_ADDONLANG['settings_rollout_mode_specific_desc'] = 'تنها کاربران فهرست‌شده، امکانات وفاداری را می‌بینند. بهترین گزینه برای تست اولیه روی محیط زنده.';
$_ADDONLANG['settings_rollout_mode_groups']        = 'گروه‌های مشتری';
$_ADDONLANG['settings_rollout_mode_groups_desc']   = 'تنها کاربران داخل گروه‌های انتخاب‌شده WHMCS، امکانات وفاداری را می‌بینند. مناسب برای فعال‌سازی آزمایشی گسترده‌تر.';
$_ADDONLANG['settings_rollout_mode_global']        = 'سراسری (همه کاربران)';
$_ADDONLANG['settings_rollout_mode_global_desc']   = 'ماژول برای تمام کاربران فعال است. حالت رسمی (General Availability).';

$_ADDONLANG['settings_rollout_banner_disabled'] = 'سامانه وفاداری <strong>غیرفعال</strong> است — هیچ کاربری امکانات وفاداری را نمی‌بیند.';
$_ADDONLANG['settings_rollout_banner_specific'] = 'سامانه وفاداری برای <strong>%d کاربر مشخص</strong> فعال است';
$_ADDONLANG['settings_rollout_banner_groups']   = 'سامانه وفاداری در <strong>%d گروه مشتری</strong> فعال است (مجموع %d کاربر)';
$_ADDONLANG['settings_rollout_banner_global']   = 'سامانه وفاداری برای <strong>همه کاربران</strong> فعال است — حالت سراسری (%d حساب کاربری).';
$_ADDONLANG['settings_panel_general'] = 'عمومی';
$_ADDONLANG['settings_panel_earn'] = 'قوانین کسب امتیاز';
$_ADDONLANG['settings_panel_codes'] = 'کدهای تخفیف';
$_ADDONLANG['settings_panel_tier_eval'] = 'ارزیابی سطوح (Cron)';
$_ADDONLANG['settings_panel_notifications'] = 'اطلاع‌رسانی';
$_ADDONLANG['settings_panel_sms'] = 'درگاه پیامک (درایور عمومی HTTP)';
$_ADDONLANG['settings_field_keep_data'] = 'حفظ داده‌ها هنگام غیرفعال‌سازی';
$_ADDONLANG['settings_help_keep_data'] = 'با فعال بودن این گزینه، غیرفعال‌سازی افزونه تمام جداول و داده‌ها را حفظ می‌کند. توصیه می‌شود.';
$_ADDONLANG['settings_field_debug'] = 'حالت اشکال‌زدایی (ثبت کامل رویدادها)';
$_ADDONLANG['settings_help_debug'] = 'وقتی روشن باشد، گزارش رویدادها همهٔ رویدادهای پرتکرار فنی را ثبت می‌کند (اجرای کران، تکمیل وظایف، ارزیابی سطح هر مشتری، اعلان‌های روتین). وقتی خاموش باشد، فقط رویدادهای مهم ثبت می‌شوند. در محیط عملیاتی خاموش بگذارید؛ تنها هنگام عیب‌یابی روشن کنید.';

// Phase 15 — توضیح دو سطحی بودن گزارش‌گیری (تب گزارش‌گیری).
$_ADDONLANG['settings_panel_log_detail'] = 'سطح جزئیات گزارش‌گیری';
$_ADDONLANG['settings_panel_log_detail_sub'] = 'میزان ثبت در گزارش رویدادها را کنترل می‌کند. این مستقیماً بر حجم پایگاه‌داده اثر می‌گذارد.';
$_ADDONLANG['settings_log_tier_standard_badge'] = 'استاندارد';
$_ADDONLANG['settings_log_tier_standard_title'] = 'اشکال‌زدایی خاموش — توصیه‌شده برای محیط عملیاتی';
$_ADDONLANG['settings_log_tier_standard_desc_html'] = 'فقط رویدادهای مهم را ثبت می‌کند: ارتقا و تنزل سطح، هر تغییر اعتبار (تنظیم دستی، تبدیل کیف پول، بازگشت وجه، انقضا)، فعالیت کدهای تخفیف، تسویهٔ فاکتورها، تغییرات Rollout و مجوزها، اعلان‌های ناموفق، خطاهای کران و همهٔ خطاهای سیستمی. پایگاه‌داده را سبک نگه می‌دارد.';
$_ADDONLANG['settings_log_tier_debug_badge'] = 'اشکال‌زدایی';
$_ADDONLANG['settings_log_tier_debug_title'] = 'اشکال‌زدایی روشن — فقط برای عیب‌یابی';
$_ADDONLANG['settings_log_tier_debug_desc_html'] = 'علاوه بر موارد استاندارد، جزئیات فنی پرتکرار را نیز ثبت می‌کند: هر اجرای کران، تکمیل تک‌تک وظایف، ارزیابی سطح هر مشتری، انقضای روتین کدها و ارسال موفق ایمیل/پیامک. جدول گزارش به‌سرعت بزرگ می‌شود — هنگام عیب‌یابی روشن کنید و سپس خاموش نمایید.';
$_ADDONLANG['settings_log_tier_note_label'] = 'همیشه ثبت می‌شود:';
$_ADDONLANG['settings_log_tier_note'] = 'خطاهای سیستمی و هر افزایش/کاهش اعتبار در هر دو حالت ثبت می‌شوند — ردگیری مالی و خطاها هرگز حذف نمی‌شود.';

// Phase 15 — پاک‌سازی کامل گزارش رویدادها.
$_ADDONLANG['audit_log_clear_btn'] = 'پاک‌سازی همه';
$_ADDONLANG['audit_log_clear_confirm_title'] = 'حذف دائمی تمام گزارش‌های رویداد؟';
$_ADDONLANG['audit_log_clear_confirm_msg'] = 'این کار تمام %s ردیف گزارش رویداد را برای همیشه حذف می‌کند. این عمل قابل بازگشت نیست. تنها یک ردیف نشانگر برای ثبت همین اقدام باقی می‌ماند.';
$_ADDONLANG['audit_log_clear_confirm_ack'] = 'می‌دانم که این کار کل گزارش رویدادها را برای همیشه پاک می‌کند و قابل بازگشت نیست.';
$_ADDONLANG['audit_log_clear_confirm_btn'] = 'بله، همه را پاک کن';
$_ADDONLANG['audit_log_clear_cancel'] = 'انصراف';
$_ADDONLANG['audit_log_clear_success'] = 'گزارش رویدادها پاک شد — {count} ردیف حذف گردید.';
$_ADDONLANG['audit_log_clear_failed'] = 'پاک‌سازی گزارش رویدادها ممکن نشد: {error}';
$_ADDONLANG['audit_log_clear_denied'] = 'دسترسی رد شد — تنها مدیران کل می‌توانند گزارش رویدادها را پاک کنند.';
$_ADDONLANG['settings_field_base_currency'] = 'شناسه ارز پایه';
$_ADDONLANG['settings_help_base_currency'] = 'شناسه ارز در WHMCS که برای دفتر اعتبار استفاده می‌شود. معمولاً <code>1</code>.';
$_ADDONLANG['settings_field_admin_language'] = 'زبان پنل مدیریت افزونه';
$_ADDONLANG['settings_help_admin_language'] = 'زبان پنل مدیریت این افزونه. مقدار پیش‌فرض <strong>انگلیسی</strong> است. گزینه «خودکار» از زبان پنل مدیریت WHMCS تبعیت می‌کند.';
// Phase 9.11 — dynamic unit suffix
$_ADDONLANG['settings_field_unit_name'] = 'نام واحد';
$_ADDONLANG['settings_help_unit_name'] = 'این متن بعد از هر مبلغ وفاداری در ویجت مشتری، داشبورد، گزارش‌های مدیریت و مدیریت اعتبار نمایش داده می‌شود. هر متنی وارد کنید (مثلاً <code>تومان</code>، <code>کردیت</code>، <code>Points</code>). برای نمایش عدد بدون پسوند، خالی بگذارید.';
$_ADDONLANG['settings_placeholder_unit_name'] = 'مثال: تومان، کردیت، Credit (خالی = بدون پسوند)';
$_ADDONLANG['settings_admin_language_english'] = 'English';
$_ADDONLANG['settings_admin_language_farsi'] = 'فارسی';
$_ADDONLANG['settings_admin_language_auto'] = 'خودکار (پیروی از زبان WHMCS)';
$_ADDONLANG['settings_field_earn_rate'] = 'نرخ کسب امتیاز سراسری';
$_ADDONLANG['settings_help_earn_rate'] = 'نرخ اعشاری برای مبلغ پرداختی فاکتور (مثلاً <code>0.0500</code> یعنی ۵٪). در هر سطح قابل override است.';
$_ADDONLANG['settings_field_lifetime'] = 'عمر امتیاز (روز)';
$_ADDONLANG['settings_help_lifetime'] = 'هر بُن کسب‌شده پس از این تعداد روز منقضی می‌شود.';
$_ADDONLANG['settings_field_never_expire'] = 'امتیازها هرگز منقضی نشوند';
$_ADDONLANG['settings_help_never_expire'] = 'این گزینه عمر فوق را override می‌کند و امتیازها برای همیشه معتبر می‌مانند.';
$_ADDONLANG['settings_field_code_min'] = 'حداقل مبلغ هر کد';
$_ADDONLANG['settings_help_code_min'] = 'کمترین مبلغی (به ارز پایه) که کاربر می‌تواند به کد تخفیف تبدیل کند.';
$_ADDONLANG['settings_field_code_lifetime'] = 'عمر کد تخفیف (روز)';
$_ADDONLANG['settings_help_code_lifetime'] = 'بازه انقضای خودکار کدهای تخفیف ساخته‌شده.';
$_ADDONLANG['settings_field_code_products'] = 'محصولات مجاز';
$_ADDONLANG['settings_help_code_products'] = 'محصولاتی از WHMCS را انتخاب کنید که کدهای تخفیف وفاداری ساخته‌شده توسط کاربران، روی آن‌ها قابل اعمال باشد. می‌توانید نام محصول را تایپ کنید تا سریع پیدا شود. اگر هیچ محصولی انتخاب نشود، ساخت کد تخفیف غیرفعال می‌شود.';
$_ADDONLANG['settings_field_code_products_placeholder'] = 'محصولات را انتخاب کنید…';
$_ADDONLANG['settings_field_code_products_empty'] = 'هیچ محصولی در WHMCS یافت نشد. ابتدا حداقل یک محصول از Setup → Products/Services اضافه کنید.';
$_ADDONLANG['settings_code_products_hidden_note'] = 'توجه: محصولات مخفی از این فهرست حذف شده‌اند.';
$_ADDONLANG['settings_code_products_select_all'] = 'انتخاب همه';
$_ADDONLANG['settings_code_products_deselect_all'] = 'لغو انتخاب همه';
$_ADDONLANG['settings_field_tier_recheck'] = 'فاصله بازارزیابی سطوح (ساعت)';
$_ADDONLANG['settings_help_tier_recheck'] = 'هر چند ساعت یک‌بار وضعیت سطح هر کاربر بررسی شود.';
$_ADDONLANG['settings_field_expiration_sweep'] = 'فاصله پاک‌سازی منقضی‌ها (ساعت)';
$_ADDONLANG['settings_help_expiration_sweep'] = 'هر چند ساعت یک‌بار بُن‌های منقضی پاک‌سازی شوند.';
$_ADDONLANG['settings_field_downgrade_warning_days'] = 'مهلت هشدار افت سطح (روز)';
$_ADDONLANG['settings_help_downgrade_warning_days'] = 'چند روز قبل از افت سطح به کاربر اطلاع داده شود.';
$_ADDONLANG['settings_field_expiring_soon_days'] = 'هشدار انقضای نزدیک (روز)';
$_ADDONLANG['settings_help_expiring_soon_days'] = 'چند روز قبل از انقضای بُن به کاربر اطلاع داده شود.';
$_ADDONLANG['settings_field_notify_email'] = 'ارسال اطلاع‌رسانی ایمیلی';
$_ADDONLANG['settings_help_notify_email'] = 'تغییر سطح، انقضا و صدور کد تخفیف از طریق قالب‌های ایمیل WHMCS ارسال می‌شوند.';
$_ADDONLANG['settings_field_notify_sms'] = 'ارسال اطلاع‌رسانی پیامکی';
$_ADDONLANG['settings_help_notify_sms'] = 'نیازمند پیکربندی تب درگاه پیامک است.';
$_ADDONLANG['settings_field_sms_url'] = 'آدرس Endpoint';
$_ADDONLANG['settings_help_sms_url'] = 'آدرس کامل HTTPS سرویس پیامک شما.';
$_ADDONLANG['settings_field_sms_method'] = 'متد HTTP';
$_ADDONLANG['settings_field_sms_payload'] = 'قالب Payload';
$_ADDONLANG['settings_help_sms_payload'] = 'برای POST: بدنه JSON. برای GET: querystring. جایگزین‌ها: <code>{recipient}</code> <code>{message}</code> <code>{sender}</code>.';
$_ADDONLANG['settings_field_sms_headers'] = 'هدرهای HTTP (JSON)';
$_ADDONLANG['settings_help_sms_headers'] = 'شیء JSON از هدرها، مثلاً <code>{"Authorization":"Bearer XYZ"}</code>.';
$_ADDONLANG['settings_field_sms_sender'] = 'شناسه فرستنده';
$_ADDONLANG['settings_help_sms_sender'] = 'شناسه اختیاری فرستنده، جایگزین <code>{sender}</code> در payload می‌شود.';
$_ADDONLANG['settings_field_sms_success'] = 'متن پاسخ موفقیت';
$_ADDONLANG['settings_help_sms_success'] = 'رشته‌ای که در پاسخ موفق انتظار می‌رود.';

// ─── Tiers ────────────────────────────────────────────────────────────
$_ADDONLANG['tiers_title'] = 'سطوح کاربری';
$_ADDONLANG['tiers_subtitle'] = 'سلسله‌مراتب مشتریان و آستانه‌های واجد شرایط بودن را تعریف کنید.';
$_ADDONLANG['tiers_btn_new'] = '+ سطح جدید';
$_ADDONLANG['tiers_col_order'] = '#';
$_ADDONLANG['tiers_col_tier'] = 'سطح';
$_ADDONLANG['tiers_col_usd_threshold'] = 'آستانه (دلار)';
$_ADDONLANG['tiers_col_base_threshold'] = 'ارز پایه (رند شده)';
$_ADDONLANG['tiers_col_window'] = 'بازه';
$_ADDONLANG['tiers_col_wallet'] = 'کیف پول';
$_ADDONLANG['tiers_col_earn'] = 'کسب';
$_ADDONLANG['tiers_col_clients'] = 'کاربران';
$_ADDONLANG['tiers_empty'] = 'هیچ سطحی تعریف نشده است. اولین سطح را ایجاد کنید.';
$_ADDONLANG['tiers_usd_missing'] = 'ارز دلار در WHMCS پیکربندی نشده است. آستانه سطوح بر اساس دلار محاسبه می‌شود. لطفاً USD را در <strong>Setup → Payments → Currencies</strong> اضافه کنید.';
$_ADDONLANG['tiers_usd_rate'] = 'نرخ امروز: <strong>۱ دلار = {rate} {symbol}</strong>. پیش‌نمایش آستانه‌ها از این نرخ و قانون رند هوشمند استفاده می‌کند.';
$_ADDONLANG['tiers_wallet_on'] = 'فعال';
$_ADDONLANG['tiers_wallet_off'] = 'غیرفعال';
$_ADDONLANG['tiers_earn_global'] = 'سراسری';
$_ADDONLANG['tiers_move_up'] = 'انتقال به بالا';
$_ADDONLANG['tiers_move_down'] = 'انتقال به پایین';
$_ADDONLANG['tiers_toggle_active'] = 'تغییر وضعیت';
$_ADDONLANG['tiers_delete_confirm'] = 'سطح «{name}» حذف شود؟ این عملیات قابل بازگشت نیست.';
$_ADDONLANG['tiers_form_title_new'] = 'سطح جدید';
$_ADDONLANG['tiers_form_title_edit'] = 'ویرایش سطح';
$_ADDONLANG['tiers_form_subtitle'] = 'آستانه واجد شرایط بودن و override های هر سطح را پیکربندی کنید.';
$_ADDONLANG['tiers_panel_identity'] = 'شناسه';
$_ADDONLANG['tiers_panel_qualification'] = 'آستانه واجد شرایط بودن';
$_ADDONLANG['tiers_panel_earn'] = 'override نرخ کسب امتیاز';
$_ADDONLANG['tiers_field_name'] = 'نام';
$_ADDONLANG['tiers_help_name'] = 'نام نمایشی. مثلاً <code>طلایی</code>، <code>الماس</code>.';
$_ADDONLANG['tiers_field_slug'] = 'شناسه (slug)';
$_ADDONLANG['tiers_help_slug'] = 'شناسه URL-safe. در صورت خالی بودن، خودکار تولید می‌شود.';
$_ADDONLANG['tiers_field_color'] = 'رنگ';
$_ADDONLANG['tiers_help_color'] = 'کد هگزادسیمال رنگ برای نمایش نشان سطح.';
$_ADDONLANG['tiers_field_sort_order'] = 'ترتیب نمایش';
$_ADDONLANG['tiers_help_sort_order'] = 'عدد کمتر = سطح پایین‌تر. خالی = اضافه به انتها.';
$_ADDONLANG['tiers_field_active'] = 'فعال';
$_ADDONLANG['tiers_field_window'] = 'بازه ارزیابی (روز)';
$_ADDONLANG['tiers_help_window'] = 'برای جمع خرید کاربر، این تعداد روز به عقب نگاه کنید.';
$_ADDONLANG['tiers_field_min_usd'] = 'حداقل خرید (دلار)';
$_ADDONLANG['tiers_field_max_usd'] = 'حداکثر خرید (دلار)';
$_ADDONLANG['tiers_help_max_usd'] = 'برای بالاترین سطح خالی بگذارید.';
$_ADDONLANG['tiers_field_wallet_shortcut'] = 'فعال‌سازی میانبر کیف پول';
$_ADDONLANG['tiers_help_wallet_shortcut'] = 'در صورت فعال بودن، کاربری که کیف پولش ≥ آستانه باشد، بدون رسیدن به مبلغ خرید هم واجد شرایط می‌شود.';
$_ADDONLANG['tiers_field_earn_override'] = 'نرخ کسب امتیاز این سطح';
$_ADDONLANG['tiers_help_earn_override'] = 'اعشاری (مثلاً <code>0.07</code> یعنی ۷٪). خالی = استفاده از نرخ سراسری (<strong>{rate}٪</strong>).';
$_ADDONLANG['tiers_preview_title'] = 'پیش‌نمایش آستانه (رند هوشمند)';
$_ADDONLANG['tiers_preview_min'] = 'حداقل (${usd}) × نرخ';
$_ADDONLANG['tiers_preview_max'] = 'حداکثر (${usd}) × نرخ';
$_ADDONLANG['tiers_preview_rounded'] = '← رند شده';
$_ADDONLANG['tiers_preview_hint'] = 'برای بازخوانی پیش‌نمایش، فرم را ذخیره کنید.';
$_ADDONLANG['tiers_preview_unavailable'] = 'ارز دلار در WHMCS تعریف نشده است؛ پیش‌نمایش در دسترس نیست.';
$_ADDONLANG['tiers_create_btn'] = 'ایجاد سطح';
$_ADDONLANG['tiers_created'] = 'سطح «{name}» ایجاد شد.';
$_ADDONLANG['tiers_updated'] = 'سطح «{name}» بروزرسانی شد.';
$_ADDONLANG['tiers_deleted'] = 'سطح حذف شد.';
$_ADDONLANG['tiers_create_failed'] = 'خطا در ایجاد: {error}';
$_ADDONLANG['tiers_update_failed'] = 'خطا در بروزرسانی: {error}';
$_ADDONLANG['tiers_not_found'] = 'سطح یافت نشد.';

// ─── Product Groups ───────────────────────────────────────────────────
$_ADDONLANG['groups_title'] = 'گروه‌های محصول';
$_ADDONLANG['groups_subtitle'] = 'محصولات WHMCS، افزونه‌ها و TLD ها را در گروه‌های هوشمند وفاداری دسته‌بندی کنید.';
$_ADDONLANG['groups_btn_new'] = '+ گروه جدید';
$_ADDONLANG['groups_btn_items'] = 'آیتم‌ها';
$_ADDONLANG['groups_btn_discounts'] = 'تخفیف‌ها';
$_ADDONLANG['groups_col_description'] = 'توضیحات';
$_ADDONLANG['groups_col_items'] = 'آیتم‌ها';
$_ADDONLANG['groups_empty'] = 'هنوز گروهی نساخته‌اید. اولین گروه را ایجاد کنید تا نقشه تخفیف کاتالوگ خود را شروع کنید.';
$_ADDONLANG['groups_delete_confirm'] = 'گروه «{name}» حذف شود؟ آیتم‌ها و ردیف‌های تخفیف نیز حذف خواهند شد.';
$_ADDONLANG['groups_form_title_new'] = 'گروه محصول جدید';
$_ADDONLANG['groups_form_title_edit'] = 'ویرایش گروه محصول';
$_ADDONLANG['groups_form_subtitle_new'] = 'پس از ایجاد، به صفحه افزودن آیتم‌ها هدایت می‌شوید.';
$_ADDONLANG['groups_form_subtitle_edit'] = 'نام، توضیحات و وضعیت را بروزرسانی کنید.';
$_ADDONLANG['groups_field_name'] = 'نام';
$_ADDONLANG['groups_help_name'] = 'مثلاً <code>هاست اشتراکی</code>، <code>پلن‌های VPS</code>.';
$_ADDONLANG['groups_field_description'] = 'توضیحات';
$_ADDONLANG['groups_help_description'] = 'یادداشت داخلی؛ به کاربران نمایش داده نمی‌شود.';
$_ADDONLANG['groups_create_btn'] = 'ایجاد گروه';
$_ADDONLANG['groups_created'] = 'گروه «{name}» ایجاد شد. حالا آیتم‌ها را اضافه کنید.';
$_ADDONLANG['groups_updated'] = 'گروه محصول بروزرسانی شد.';
$_ADDONLANG['groups_deleted'] = 'گروه محصول حذف شد.';
$_ADDONLANG['groups_items_title'] = 'آیتم‌ها — {name}';
$_ADDONLANG['groups_items_subtitle'] = 'محصولات، افزونه‌ها و TLD های متعلق به این گروه را انتخاب کنید.';
$_ADDONLANG['groups_items_filter'] = 'فیلتر بر اساس نام…';
$_ADDONLANG['groups_items_products'] = 'محصولات';
$_ADDONLANG['groups_items_addons'] = 'افزونه‌ها';
$_ADDONLANG['groups_items_tlds'] = 'پسوندهای دامنه';
$_ADDONLANG['groups_items_toggle_all'] = 'انتخاب/لغو همه';
$_ADDONLANG['groups_items_save'] = 'ذخیره آیتم‌ها';
$_ADDONLANG['groups_items_saved'] = 'آیتم‌ها بروزرسانی شد.';
$_ADDONLANG['groups_items_save_failed'] = 'خطا در ذخیره: {error}';
$_ADDONLANG['groups_items_count_products'] = 'محصول';
$_ADDONLANG['groups_items_count_addons'] = 'افزونه';
$_ADDONLANG['groups_items_count_tlds'] = 'پسوند';
$_ADDONLANG['groups_items_none_products'] = 'هیچ محصولی در WHMCS وجود ندارد.';
$_ADDONLANG['groups_items_none_addons'] = 'هیچ افزونه‌ای در WHMCS وجود ندارد.';
$_ADDONLANG['groups_items_none_tlds'] = 'هیچ TLD ای در WHMCS وجود ندارد.';
$_ADDONLANG['groups_items_ungrouped'] = 'بدون گروه';
$_ADDONLANG['groups_matrix_title'] = 'ماتریس تخفیف — {name}';
$_ADDONLANG['groups_matrix_subtitle'] = 'درصد تخفیف خرید جدید و تمدید را برای هر سطح تنظیم کنید. ردیف‌های صفر-صفر ذخیره نمی‌شوند.';
$_ADDONLANG['groups_matrix_col_new'] = 'خرید جدید ٪';
$_ADDONLANG['groups_matrix_col_renewal'] = 'تمدید ٪';
$_ADDONLANG['groups_matrix_save'] = 'ذخیره ماتریس';
$_ADDONLANG['groups_matrix_saved'] = 'ماتریس تخفیف ذخیره شد.';
$_ADDONLANG['groups_matrix_no_tiers'] = 'هیچ سطح فعالی پیکربندی نشده است. ابتدا از بخش <a href="{url}">سطوح</a> یک سطح بسازید.';
$_ADDONLANG['groups_not_found'] = 'گروه محصول یافت نشد.';

// ─── Manage Credit ────────────────────────────────────────────────────
$_ADDONLANG['credit_title'] = 'مدیریت اعتبار';
$_ADDONLANG['credit_subtitle'] = 'دفتر اعتبار هر کاربر را بررسی کنید، اعتبار بدهید یا کسر کنید، مصارف را بازگشت دهید و بُن‌ها را منقضی کنید.';
$_ADDONLANG['credit_search_placeholder'] = 'جستجو با شناسه، نام، ایمیل یا شرکت…';
$_ADDONLANG['credit_list_top_by_balance'] = 'کاربران بر اساس موجودی';
$_ADDONLANG['credit_list_results'] = 'نتایج جستجو';
$_ADDONLANG['credit_list_count_suffix'] = '— مجموع {n}';
$_ADDONLANG['credit_empty_default'] = 'هیچ کاربری با موجودی فعال وجود ندارد.';
$_ADDONLANG['credit_empty_search'] = 'کاربری مطابق با جستجو یافت نشد.';
$_ADDONLANG['credit_col_id'] = 'شناسه';
$_ADDONLANG['credit_col_client'] = 'کاربر';
$_ADDONLANG['credit_col_email'] = 'ایمیل';
$_ADDONLANG['credit_col_tier'] = 'سطح';
$_ADDONLANG['credit_col_balance'] = 'موجودی';
$_ADDONLANG['credit_unassigned'] = 'بدون سطح';
$_ADDONLANG['credit_btn_manage'] = 'مدیریت ←';
$_ADDONLANG['credit_back_to_clients'] = '← بازگشت به کاربران';
$_ADDONLANG['credit_card_balance'] = 'موجودی قابل استفاده';
$_ADDONLANG['credit_card_buckets'] = 'بُن‌های فعال';
$_ADDONLANG['credit_card_buckets_hint'] = 'منقضی‌نشده با باقی‌مانده &gt; ۰';
$_ADDONLANG['credit_card_tx_count'] = 'تعداد کل تراکنش‌ها';
$_ADDONLANG['credit_card_tx_count_hint'] = 'در تمام دوران';
$_ADDONLANG['credit_grant_title'] = 'اعطای اعتبار';
$_ADDONLANG['credit_grant_amount'] = 'مبلغ ({symbol})';
$_ADDONLANG['credit_grant_expiry'] = 'انقضا';
$_ADDONLANG['credit_grant_default_lifetime'] = 'عمر پیش‌فرض ({days} روز)';
$_ADDONLANG['credit_grant_custom_date'] = 'تاریخ دلخواه';
$_ADDONLANG['credit_grant_never'] = 'بدون انقضا';
$_ADDONLANG['credit_grant_description'] = 'توضیحات (اختیاری)';
$_ADDONLANG['credit_grant_description_ph'] = 'مثلاً اعتبار جبران بابت تیکت #1234';
$_ADDONLANG['credit_grant_btn'] = 'اعطای اعتبار';
$_ADDONLANG['credit_grant_success'] = 'مبلغ {amount} به کاربر اعطا شد.';
$_ADDONLANG['credit_grant_failed'] = 'خطا در اعطا: {error}';
$_ADDONLANG['credit_debit_title'] = 'کسر دستی';
$_ADDONLANG['credit_debit_hint'] = 'به ترتیب FIFO از موجودی کاربر کم می‌کند. در صورت نبود موجودی کافی، عملیات متوقف می‌شود.';
$_ADDONLANG['credit_debit_amount_help'] = 'حداکثر: {max}';
$_ADDONLANG['credit_debit_description'] = 'توضیحات (الزامی)';
$_ADDONLANG['credit_debit_description_ph'] = 'مثلاً اصلاح اعتبار اشتباه روز قبل';
$_ADDONLANG['credit_debit_btn'] = 'کسر';
$_ADDONLANG['credit_debit_confirm'] = 'آیا این مبلغ از کاربر کسر شود؟';
$_ADDONLANG['credit_debit_success'] = 'مبلغ {amount} از کاربر کسر شد.';
$_ADDONLANG['credit_debit_insufficient'] = 'خطای کسر: موجودی کاربر {available}، درخواست {requested} (کسری {shortfall}).';
$_ADDONLANG['credit_debit_failed'] = 'خطا در کسر: {error}';
$_ADDONLANG['credit_tab_buckets'] = 'بُن‌های فعال ({n})';
$_ADDONLANG['credit_tab_transactions'] = 'همه تراکنش‌ها ({n})';
$_ADDONLANG['credit_buckets_empty'] = 'هیچ بُن فعالی وجود ندارد. اعتبار قابل استفاده‌ای نیست.';
$_ADDONLANG['credit_buckets_col_id'] = '#';
$_ADDONLANG['credit_buckets_col_type'] = 'نوع';
$_ADDONLANG['credit_buckets_col_original'] = 'مبلغ اولیه';
$_ADDONLANG['credit_buckets_col_remaining'] = 'باقی‌مانده';
$_ADDONLANG['credit_buckets_col_expires'] = 'انقضا';
$_ADDONLANG['credit_buckets_col_source'] = 'منبع';
$_ADDONLANG['credit_buckets_col_desc'] = 'توضیحات';
$_ADDONLANG['credit_buckets_view_detail'] = 'مشاهده جزئیات';
$_ADDONLANG['credit_buckets_force_expire'] = 'انقضای اجباری';
$_ADDONLANG['credit_buckets_expire_confirm'] = 'بُن #{id} منقضی شود؟ باقی‌مانده {amount} حذف می‌شود.';
$_ADDONLANG['credit_buckets_state_never'] = 'بدون انقضا';
$_ADDONLANG['credit_buckets_state_expired'] = 'منقضی شده';
$_ADDONLANG['credit_buckets_state_days_left'] = '{days} روز مانده';
$_ADDONLANG['credit_expire_success'] = 'بُن #{id} منقضی شد.';
$_ADDONLANG['credit_expire_empty'] = 'بُن #{id} باقی‌مانده‌ای نداشت.';
$_ADDONLANG['credit_expire_failed'] = 'خطا در انقضا: {error}';
$_ADDONLANG['credit_tx_filter_label'] = 'فیلتر بر اساس نوع';
$_ADDONLANG['credit_tx_filter_all'] = 'همه انواع';
$_ADDONLANG['credit_tx_empty'] = 'تراکنشی مطابق با فیلتر یافت نشد.';
$_ADDONLANG['credit_tx_col_id'] = '#';
$_ADDONLANG['credit_tx_col_when'] = 'زمان';
$_ADDONLANG['credit_tx_btn_detail'] = 'جزئیات';
$_ADDONLANG['credit_tx_not_found'] = 'تراکنشی برای این کاربر یافت نشد.';
$_ADDONLANG['credit_tx_title'] = 'تراکنش #{id}';
$_ADDONLANG['credit_tx_details_title'] = 'جزئیات';
$_ADDONLANG['credit_tx_field_type'] = 'نوع';
$_ADDONLANG['credit_tx_field_amount'] = 'مبلغ';
$_ADDONLANG['credit_tx_field_remaining'] = 'باقی‌مانده';
$_ADDONLANG['credit_tx_field_expires_at'] = 'تاریخ انقضا';
$_ADDONLANG['credit_tx_field_expired_at'] = 'منقضی شد در';
$_ADDONLANG['credit_tx_field_source_type'] = 'نوع منبع';
$_ADDONLANG['credit_tx_field_source_id'] = 'شناسه منبع';
$_ADDONLANG['credit_tx_field_admin_id'] = 'شناسه ادمین';
$_ADDONLANG['credit_tx_field_created'] = 'زمان ایجاد';
$_ADDONLANG['credit_tx_field_description'] = 'توضیحات';
$_ADDONLANG['credit_breakdown_title'] = 'تفکیک مصرف';
$_ADDONLANG['credit_breakdown_subtitle'] = '— این مصرف از کدام بُن‌ها برداشت کرده است';
$_ADDONLANG['credit_breakdown_col_source'] = 'بُن مبدا';
$_ADDONLANG['credit_breakdown_col_drawn'] = 'برداشت';
$_ADDONLANG['credit_breakdown_col_src_expiry'] = 'انقضای مبدا';
$_ADDONLANG['credit_breakdown_col_src_desc'] = 'توضیحات مبدا';
$_ADDONLANG['credit_breakdown_bucket_only'] = 'این یک ردیف بُن است — اعتباری فراهم می‌کند که در تراکنش‌های مصرف بعدی استفاده می‌شود.';
$_ADDONLANG['credit_client_not_found'] = 'کاربر یافت نشد.';

// ─── Placeholder pages ────────────────────────────────────────────────
$_ADDONLANG['ph_discount_codes_title'] = 'کدهای تخفیف';
$_ADDONLANG['ph_discount_codes_desc'] = 'کدهای تخفیف ساخته‌شده توسط کاربران (پشتیبانی‌شده توسط اعتبار وفاداری آن‌ها) و وضعیت آن‌ها در سیستم کدهای تخفیف WHMCS.';
$_ADDONLANG['ph_reports_title'] = 'گزارش‌ها';
$_ADDONLANG['ph_reports_desc'] = 'تحلیل‌های تجمیعی: توزیع سطوح، تعهد اعتباری، الگوهای استفاده، پیش‌بینی انقضاها.';
$_ADDONLANG['ph_arrives_in'] = '{title} در {phase} ارائه می‌شود';

// ─── Client area — Wallet panel ───────────────────────────────────────
$_ADDONLANG['wallet_title'] = 'استفاده از کیف وفاداری';
$_ADDONLANG['wallet_balance_label'] = 'موجودی شما';
$_ADDONLANG['wallet_amount_label'] = 'مبلغ مورد نظر را وارد کنید';
$_ADDONLANG['wallet_apply_button'] = 'اعمال اعتبار';
$_ADDONLANG['wallet_applied_title'] = 'اعتبار وفاداری اعمال شد';
$_ADDONLANG['wallet_applied_msg'] = 'مبلغ اعمال‌شده بر این فاکتور: {amount}';
$_ADDONLANG['wallet_csrf_failed'] = 'توکن امنیتی نامعتبر. لطفاً صفحه فاکتور را بارگذاری مجدد کنید.';
$_ADDONLANG['wallet_invalid_invoice'] = 'فاکتور نامعتبر.';
$_ADDONLANG['wallet_success'] = 'اعتبار با موفقیت اعمال شد.';
$_ADDONLANG['wallet_insufficient'] = 'موجودی وفاداری کافی نیست. موجود: {available}، درخواست: {requested}.';
$_ADDONLANG['wallet_unexpected'] = 'خطای پیش‌بینی‌نشده. لطفاً با پشتیبانی تماس بگیرید.';

// فاز 10.9 — مودال‌های تأیید و اعتبارسنجی هنگام اعمال اعتبار وفاداری.
$_ADDONLANG['wallet_confirm_title']     = 'تأیید اعمال اعتبار وفاداری';
$_ADDONLANG['wallet_confirm_intro']     = 'لطفاً پیش از ادامه، موارد زیر را با دقت بررسی فرمایید:';
$_ADDONLANG['wallet_confirm_point_once'] = 'اعتبار وفاداری <strong>تنها یک‌بار</strong> می‌تواند روی هر فاکتور اعمال شود.';
$_ADDONLANG['wallet_confirm_point_review'] = 'مبلغ وارد‌شده را با دقت بررسی کنید.';
$_ADDONLANG['wallet_confirm_point_irreversible'] = 'پس از اعمال، این عملیات <strong>به‌هیچ‌وجه قابل بازگرداندن یا لغو نیست</strong>.';
$_ADDONLANG['wallet_confirm_amount_label'] = 'مبلغ قابل اعمال';
$_ADDONLANG['wallet_confirm_button']    = 'تأیید و اعمال';
$_ADDONLANG['wallet_confirm_cancel']    = 'انصراف';

$_ADDONLANG['wallet_invalid_title']     = 'مبلغ نامعتبر';
$_ADDONLANG['wallet_invalid_close']     = 'بستن';
$_ADDONLANG['wallet_invalid_not_numeric']  = 'لطفاً یک مبلغ عددی معتبر وارد کنید.';
$_ADDONLANG['wallet_invalid_not_positive'] = 'مبلغ باید بزرگ‌تر از صفر باشد.';
$_ADDONLANG['wallet_invalid_over_balance'] = 'مبلغ وارد‌شده از موجودی اعتبار وفاداری شما ({available}) بیشتر است.';
$_ADDONLANG['wallet_invalid_over_invoice'] = 'مبلغ وارد‌شده از مانده پرداختی فاکتور ({invoice}) بیشتر است.';

// ─── Client area — Gamified club widget ───────────────────────────────
$_ADDONLANG['tier_widget_title'] = 'باشگاه مشتریان وفادار';
$_ADDONLANG['tier_widget_level_prefix'] = 'سطح شما:';
$_ADDONLANG['tier_widget_balance_prefix'] = 'موجودی اعتبار:';
$_ADDONLANG['tier_widget_progress_label'] = 'پیشرفت تا {tier}';
// Phase 10.1 — navbar loyalty-balance button
$_ADDONLANG['navbar_balance_label']       = 'وفاداری';
$_ADDONLANG['navbar_balance_empty_hint']  = 'باشگاه وفاداری';
$_ADDONLANG['navbar_balance_title']       = 'اعتبار وفاداری: {amount}';
// Phase 10.4 — Cart tier-discount badge
$_ADDONLANG['cart_badge_title']           = 'تخفیف سطح {tier} اعمال شد';
$_ADDONLANG['cart_badge_subtitle']        = 'تا {pct}٪ تخفیف روی اقلام واجد شرایط در سبد ({count} مورد).';
// Phase 9.17 — homepage widget single-bar dominant-track caption
$_ADDONLANG['tier_widget_based_on_spend']  = 'بر اساس مجموع خرید شما';
$_ADDONLANG['tier_widget_based_on_wallet'] = 'بر اساس موجودی کیف پول شما';
$_ADDONLANG['tier_widget_view_tx'] = 'مشاهده تراکنش‌ها';
$_ADDONLANG['tier_widget_view_details'] = 'مشاهده جزئیات کامل';
$_ADDONLANG['tier_widget_max_tier'] = 'شما به بالاترین سطح رسیده‌اید!';
$_ADDONLANG['tier_widget_no_tier'] = 'هنوز در هیچ سطحی نیستید';
$_ADDONLANG['tier_widget_no_tier_hint'] = 'با خرید اولین سرویس وارد باشگاه مشتریان شوید.';

// ─── Client area — Downgrade banner ───────────────────────────────────
$_ADDONLANG['downgrade_title'] = 'هشدار از دست رفتن سطح کاربری';
$_ADDONLANG['downgrade_message'] = 'شما ممکن است در {days} روز آینده سطح {tier} را از دست بدهید.';
$_ADDONLANG['downgrade_keep'] = 'برای حفظ سطح فعلی می‌توانید:';
$_ADDONLANG['downgrade_spend'] = 'مبلغ {amount} خرید کنید';
$_ADDONLANG['downgrade_wallet'] = 'یا کیف پول خود را حداقل به {amount} شارژ کنید';

// ─── Client area — Transactions page ──────────────────────────────────
$_ADDONLANG['tx_title'] = 'تراکنش‌های وفاداری';
$_ADDONLANG['tx_balance_title'] = 'موجودی اعتبار وفاداری شما';
$_ADDONLANG['tx_balance_subtitle'] = 'این اعتبار قابل استفاده در فاکتورهای پرداخت‌نشده شما می‌باشد.';
$_ADDONLANG['tx_tier_label'] = 'سطح';
$_ADDONLANG['tx_buckets_title'] = 'اعتبارهای فعال (به ترتیب استفاده)';
$_ADDONLANG['tx_history_title'] = 'تاریخچه تراکنش‌ها';
$_ADDONLANG['tx_col_date'] = 'تاریخ';
$_ADDONLANG['tx_col_type'] = 'نوع';
$_ADDONLANG['tx_col_amount'] = 'مبلغ';
$_ADDONLANG['tx_col_source'] = 'منبع';
$_ADDONLANG['tx_col_description'] = 'توضیحات';
$_ADDONLANG['tx_col_remaining'] = 'باقی‌مانده';
$_ADDONLANG['tx_col_expires'] = 'انقضا';
$_ADDONLANG['tx_no_data'] = 'تاکنون تراکنشی ثبت نشده است.';
$_ADDONLANG['tx_never'] = 'بدون انقضا';
$_ADDONLANG['tx_expired'] = 'منقضی شده';
$_ADDONLANG['tx_days_left'] = '{days} روز مانده';
$_ADDONLANG['tx_page_x_of_y'] = 'صفحه {page} از {pages}';
$_ADDONLANG['tx_prev'] = '‹ قبلی';
$_ADDONLANG['tx_next'] = 'بعدی ›';

// ─── Transaction type labels ──────────────────────────────────────────
$_ADDONLANG['type_earn'] = 'کسب امتیاز';
$_ADDONLANG['type_manual_credit'] = 'اعتبار دستی';
$_ADDONLANG['type_refund'] = 'بازگشت اعتبار';
$_ADDONLANG['type_consume'] = 'استفاده شده';
$_ADDONLANG['type_manual_debit'] = 'کسر دستی';
$_ADDONLANG['type_expire'] = 'منقضی شده';

// ─── Client area — Discount Code Builder ─────────────────────────────
$_ADDONLANG['builder_title'] = 'ساخت کد تخفیف';
$_ADDONLANG['builder_subtitle'] = 'اعتبار وفاداری خود را به یک کد تخفیف یک‌بار مصرف تبدیل کنید.';
$_ADDONLANG['builder_balance_label'] = 'موجودی قابل استفاده وفاداری';
$_ADDONLANG['builder_min_amount_label'] = 'حداقل مبلغ هر کد';
$_ADDONLANG['builder_lifetime_label'] = 'اعتبار کد';
$_ADDONLANG['builder_lifetime_value'] = '{days} روز';
$_ADDONLANG['builder_amount_label'] = 'مبلغ مورد نظر برای تبدیل';
$_ADDONLANG['builder_amount_hint'] = 'بین {min} و {max}';
$_ADDONLANG['builder_warning_title'] = 'مهم — لطفاً قبل از ادامه مطالعه فرمایید';
$_ADDONLANG['builder_warning_irrevocable'] = 'پس از ایجاد، اعتبار وفاداری مصرف‌شده <strong>قابل بازگشت نیست</strong>.';
$_ADDONLANG['builder_warning_onetime'] = 'این کد <strong>تنها یک بار</strong> قابل استفاده است.';
$_ADDONLANG['builder_warning_clientlock'] = 'این کد به <strong>حساب کاربری شما</strong> قفل است و کاربران دیگر امکان استفاده ندارند.';
$_ADDONLANG['builder_warning_products'] = 'این کد فقط روی محصولات لیست‌شده در پایین قابل اعمال است.';
$_ADDONLANG['builder_confirm_checkbox'] = 'شرایط فوق را مطالعه کرده و می‌پذیرم.';
$_ADDONLANG['builder_submit_button'] = 'ساخت کد تخفیف';
$_ADDONLANG['builder_no_eligible_products'] = 'در حال حاضر هیچ محصولی واجد شرایط استفاده از کد تخفیف وفاداری نیست. لطفاً با پشتیبانی تماس بگیرید.';
$_ADDONLANG['builder_eligible_products_title'] = 'محصولات واجد شرایط';
$_ADDONLANG['builder_no_balance'] = 'موجودی اعتبار وفاداری شما برای ساخت کد تخفیف کافی نیست.';
$_ADDONLANG['builder_history_title'] = 'کدهای تخفیف شما';
$_ADDONLANG['builder_no_codes'] = 'تا کنون هیچ کد تخفیفی ایجاد نکرده‌اید.';
$_ADDONLANG['builder_col_code'] = 'کد';
$_ADDONLANG['builder_col_amount'] = 'مبلغ';
$_ADDONLANG['builder_col_status'] = 'وضعیت';
$_ADDONLANG['builder_col_expires'] = 'انقضا';
$_ADDONLANG['builder_col_created'] = 'تاریخ ایجاد';
$_ADDONLANG['builder_status_active'] = 'فعال';
$_ADDONLANG['builder_status_used'] = 'استفاده شده';
$_ADDONLANG['builder_status_expired'] = 'منقضی شده';
$_ADDONLANG['builder_status_revoked'] = 'لغو شده';
$_ADDONLANG['builder_success'] = 'کد تخفیف {code} ساخته شد. تا تاریخ {expires} معتبر است.';
$_ADDONLANG['builder_csrf_failed'] = 'توکن امنیتی نامعتبر است. لطفاً صفحه را بارگذاری مجدد کنید.';
$_ADDONLANG['builder_confirm_required'] = 'برای ادامه باید پذیرش شرایط را تایید کنید.';
$_ADDONLANG['builder_amount_too_low'] = 'مبلغ نباید کمتر از {min} باشد.';
$_ADDONLANG['builder_amount_too_high'] = 'مبلغ نباید بیشتر از موجودی شما ({balance}) باشد.';
$_ADDONLANG['builder_amount_invalid'] = 'مبلغ وارد شده نامعتبر است.';
$_ADDONLANG['builder_no_products_configured'] = 'ساخت کد تخفیف توسط مدیر سیستم در حال حاضر غیرفعال است.';
$_ADDONLANG['builder_back_to_transactions'] = '← بازگشت به تراکنش‌ها';
$_ADDONLANG['builder_link_label'] = 'تبدیل موجودی به کد تخفیف';

// ─── Admin — Discount Codes log ───────────────────────────────────────
$_ADDONLANG['admin_codes_title'] = 'کدهای تخفیف';
$_ADDONLANG['admin_codes_subtitle'] = 'تمامی کدهای تخفیف وفاداری ساخته‌شده توسط کاربران و وضعیت آن‌ها.';
$_ADDONLANG['admin_codes_filter_status'] = 'فیلتر وضعیت';
$_ADDONLANG['admin_codes_filter_all'] = 'همه وضعیت‌ها';
$_ADDONLANG['admin_codes_filter_search'] = 'جستجوی کد یا شناسه کاربر';
$_ADDONLANG['admin_codes_btn_search'] = 'جستجو';
$_ADDONLANG['admin_codes_btn_clear'] = 'پاک کردن';
$_ADDONLANG['admin_codes_col_id'] = '#';
$_ADDONLANG['admin_codes_col_code'] = 'کد';
$_ADDONLANG['admin_codes_col_client'] = 'کاربر';
$_ADDONLANG['admin_codes_col_amount'] = 'مبلغ';
$_ADDONLANG['admin_codes_col_status'] = 'وضعیت';
$_ADDONLANG['admin_codes_col_created'] = 'تاریخ ایجاد';
$_ADDONLANG['admin_codes_col_expires'] = 'انقضا';
$_ADDONLANG['admin_codes_col_used_at'] = 'زمان استفاده';
$_ADDONLANG['admin_codes_col_promotion'] = 'شناسه پروموشن WHMCS';
$_ADDONLANG['admin_codes_empty'] = 'هنوز هیچ کد تخفیفی ساخته نشده است.';
$_ADDONLANG['admin_codes_action_revoke'] = 'لغو';
$_ADDONLANG['admin_codes_revoke_confirm'] = 'کد {code} لغو شود؟ پروموشن WHMCS مرتبط نیز حذف خواهد شد. این عملیات قابل بازگشت نیست.';
$_ADDONLANG['admin_codes_revoked'] = 'کد {code} لغو شد.';
$_ADDONLANG['admin_codes_revoke_failed'] = 'خطا در لغو: {error}';
$_ADDONLANG['admin_codes_not_found'] = 'کد یافت نشد.';
$_ADDONLANG['admin_codes_card_total'] = 'مجموع کدها';
$_ADDONLANG['admin_codes_card_active'] = 'فعال';
$_ADDONLANG['admin_codes_card_used'] = 'استفاده‌شده';
$_ADDONLANG['admin_codes_card_expired'] = 'منقضی‌شده';

// ─── Cron job display name ────────────────────────────────────────────
$_ADDONLANG['cronjob_discount_code_cleanup'] = 'پاک‌سازی کدهای تخفیف';

// ─── Unified Dashboard (Phase 9.2) ───────────────────────────────────
$_ADDONLANG['dashboard_title'] = 'داشبورد باشگاه وفاداری';
$_ADDONLANG['dashboard_breadcrumb'] = 'باشگاه وفاداری';
$_ADDONLANG['dashboard_tier_label'] = 'سطح شما';
$_ADDONLANG['dashboard_tier_label_short'] = 'سطح';
$_ADDONLANG['dashboard_no_tier_heading'] = 'به باشگاه وفاداری خوش آمدید';
$_ADDONLANG['dashboard_no_tier_sub'] = 'با اولین خرید، سطح کاربری شروع شما فعال می‌شود.';
$_ADDONLANG['dashboard_balance_label'] = 'موجودی وفاداری';
$_ADDONLANG['dashboard_member_since'] = 'عضو از';
$_ADDONLANG['dashboard_lose_status_in'] = 'سطح {tier} شما تا {days} روز دیگر از دست می‌رود';
$_ADDONLANG['dashboard_stay_btn'] = 'حفظ سطح {tier}';
$_ADDONLANG['dashboard_modal_title'] = 'حفظ سطح {tier}';
$_ADDONLANG['dashboard_modal_intro'] = 'برای حفظ سطح <strong>{tier}</strong>، قبل از مهلت پایان، <strong>فقط یکی</strong> از کارهای زیر را انجام دهید:';
$_ADDONLANG['dashboard_modal_close'] = 'بستن';
$_ADDONLANG['dashboard_modal_aria_close'] = 'بستن';
$_ADDONLANG['dashboard_keep_tier_actions'] = 'برای حفظ سطح {tier} می‌توانید:';

// فاز 11.1 — توصیه‌های پویا و دقیق برای حفظ سطح.
$_ADDONLANG['dashboard_keep_intro_qualified_purchase'] = 'شما با خریدهای خود واجد شرایط سطح <strong>{tier}</strong> شده‌اید. این شرایط در یک بازه چرخشی <strong>{days} روزه</strong> بازبینی می‌شود و خریدهای اخیر شما به‌زودی از این بازه خارج می‌شوند.';
$_ADDONLANG['dashboard_keep_intro_qualified_wallet']   = 'شما با موجودی اعتبار/کیف پول واجد شرایط سطح <strong>{tier}</strong> شده‌اید. موجودی فعلی شما اکنون از آستانه این سطح پایین‌تر آمده است.';
$_ADDONLANG['dashboard_keep_intro_qualified_unknown']  = 'سطح <strong>{tier}</strong> شما نیاز به تمدید دارد. هر یک از گزینه‌های زیر، سطح شما را پس از سررسید مهلت نیز فعال نگه می‌دارد.';
$_ADDONLANG['dashboard_keep_intro_no_wallet_path']     = 'سطح <strong>{tier}</strong> شما تنها از مسیر «خرید» قابل حفظ است. شارژ کیف پول در این سطح اثر ندارد — برای حفظ آن باید در بازه ارزیابی خرید واقعی داشته باشید.';

$_ADDONLANG['dashboard_keep_bullet_spend']        = 'مبلغ <strong>{amount}</strong> دیگر در فاکتورهای پرداخت‌شده تا تاریخ <strong>{date}</strong> خرید کنید.';
$_ADDONLANG['dashboard_keep_bullet_wallet_topup'] = 'کیف پول خود را با <strong>{amount}</strong> شارژ کنید تا به <strong>{target}</strong> (آستانه میانبر کیف پول این سطح) برسد.';
$_ADDONLANG['dashboard_keep_bullet_wallet_restore'] = 'موجودی کیف پول خود را حداقل به <strong>{target}</strong> برسانید — همین به‌تنهایی سطح شما را به‌صورت پایدار نگه می‌دارد. موجودی فعلی شما {current} است؛ لازم است <strong>{amount}</strong> اضافه کنید.';

$_ADDONLANG['dashboard_keep_status_spend']  = 'مجموع خرید در بازه فعلی: <strong>{current}</strong> از <strong>{target}</strong> موردنیاز.';
$_ADDONLANG['dashboard_keep_status_wallet'] = 'موجودی کیف پول: <strong>{current}</strong>{wallet_extra}.';
$_ADDONLANG['dashboard_keep_status_wallet_target'] = ' (آستانه میانبر کیف پول این سطح: {target})';
$_ADDONLANG['dashboard_keep_status_deadline'] = 'مهلت: <strong>{date}</strong> ({days} روز باقی‌مانده).';
$_ADDONLANG['dashboard_action_spend'] = 'مبلغ {amount} خرید کنید';
$_ADDONLANG['dashboard_action_topup'] = 'یا کیف پول خود را حداقل به {amount} شارژ کنید';
$_ADDONLANG['dashboard_roadmap_title'] = 'نقشه راه شما به سطح بعدی';
$_ADDONLANG['dashboard_next_tier_label'] = 'سطح بعدی';
$_ADDONLANG['dashboard_max_tier_reached'] = 'شما به بالاترین سطح دست یافته‌اید!';
$_ADDONLANG['dashboard_max_tier_sub'] = 'برترین سطح باشگاه — تبریک می‌گوییم.';
$_ADDONLANG['dashboard_current_spend_label'] = 'خرید فعلی';
$_ADDONLANG['dashboard_target_label'] = 'هدف';
$_ADDONLANG['dashboard_needed_label'] = 'مبلغ مورد نیاز';
// Phase 9.7 — dual-metric tracks
$_ADDONLANG['dashboard_track_spend_title'] = 'مسیر خرید';
$_ADDONLANG['dashboard_track_wallet_title'] = 'مسیر کیف پول';
$_ADDONLANG['dashboard_track_winner_badge'] = 'مسیر فعال';
$_ADDONLANG['dashboard_track_active_path'] = 'این معیار در حال حاضر سطح شما را تأمین می‌کند.';
$_ADDONLANG['dashboard_track_alt_path'] = 'مسیر جایگزین — تکمیل یکی از این دو مسیر برای رسیدن به سطح بعدی کافی است.';
$_ADDONLANG['dashboard_track_or_divider'] = 'یا';
$_ADDONLANG['dashboard_track_metric_current'] = 'فعلی';
$_ADDONLANG['dashboard_track_metric_target'] = 'هدف';
$_ADDONLANG['dashboard_track_metric_needed'] = 'باقی‌مانده';
$_ADDONLANG['dashboard_track_max_caption'] = 'بالاترین سطح — هر دو مسیر تکمیل شده‌اند.';
$_ADDONLANG['dashboard_track_wallet_disabled'] = 'میانبر کیف پول برای این سطح فعال نیست.';
// Phase 9.10 — explicit "How to upgrade" CTA card
$_ADDONLANG['dashboard_upgrade_title'] = 'چگونه به سطح بعدی برسم؟';
$_ADDONLANG['dashboard_upgrade_option_a'] = 'گزینه الف';
$_ADDONLANG['dashboard_upgrade_option_b'] = 'گزینه ب';
$_ADDONLANG['dashboard_upgrade_spend_title'] = 'خریدهای خود را افزایش دهید';
$_ADDONLANG['dashboard_upgrade_spend_body'] = 'برای رسیدن به سطح {tier}، به {amount} خرید بیشتر نیاز دارید.';
$_ADDONLANG['dashboard_upgrade_spend_how_intro'] = 'سطح شما بر اساس مجموع خریدهای {days} روز گذشته محاسبه می‌شود:';
$_ADDONLANG['dashboard_upgrade_spend_how_buy']   = 'ثبت سرویس جدید';
$_ADDONLANG['dashboard_upgrade_spend_how_renew'] = 'تمدید سرویس‌های فعال';
$_ADDONLANG['dashboard_upgrade_wallet_title'] = 'کیف پول خود را شارژ کنید';
$_ADDONLANG['dashboard_upgrade_wallet_body'] = 'مبلغ {amount} به موجودی کیف پول خود اضافه کنید — به محض رسیدن کیف پول به آستانه، فوراً واجد شرایط سطح {tier} می‌شوید.';
$_ADDONLANG['dashboard_upgrade_wallet_cta'] = 'افزایش اعتبار';
$_ADDONLANG['dashboard_wallet_shortcut_note'] = 'یا کیف پول خود را به <strong>{amount}</strong> شارژ کنید تا فوراً واجد شرایط سطح <strong>{tier}</strong> شوید.';
$_ADDONLANG['dashboard_coupon_section_title'] = 'تبدیل اعتبار به کد تخفیف';
$_ADDONLANG['dashboard_coupon_section_sub'] = 'موجودی وفاداری خود را به یک کد تخفیف یکبارمصرف تبدیل کنید.';
// ─── بخش روش‌های استفاده از اعتبار ──────────────────────────────────
$_ADDONLANG['dashboard_spend_section_title']  = 'شیوه‌های استفاده از اعتبار';
$_ADDONLANG['dashboard_spend_section_sub']    = 'موجودی اعتبار شما به دو روش قابل استفاده است — مستقیم روی فاکتور اعمال کنید یا آن را به کد تخفیف تبدیل کنید.';
$_ADDONLANG['dashboard_spend_option_a_tag']   = 'پرداخت مستقیم';
$_ADDONLANG['dashboard_spend_option_a_title'] = 'پرداخت فاکتور با اعتبار';
$_ADDONLANG['dashboard_spend_option_a_body']  = 'می‌توانید موجودی اعتبار خود را <strong>مستقیماً روی هر فاکتور پرداخت‌نشده</strong> اعمال کنید — بدون نیاز به کد. فاکتور را باز کنید، گزینه «اعمال اعتبار» را انتخاب کنید و موجودی <strong>{balance}</strong> شما به‌صورت خودکار کسر می‌شود.';
$_ADDONLANG['dashboard_spend_option_a_cta']   = 'مشاهده فاکتورها';
$_ADDONLANG['dashboard_spend_option_b_tag']   = 'کد تخفیف';
$_ADDONLANG['dashboard_spend_option_b_title'] = 'تبدیل به کد تخفیف';
$_ADDONLANG['dashboard_spend_option_b_body']  = 'ترجیح می‌دهید از کد استفاده کنید؟ بخشی از اعتبار خود را به یک <strong>کد تخفیف یکبارمصرف</strong> تبدیل کنید که می‌توانید در سبد خرید اعمال کنید.';
$_ADDONLANG['dashboard_spend_create_code_btn'] = 'ساخت کد';
$_ADDONLANG['dashboard_spend_cancel_code_btn'] = 'انصراف';
$_ADDONLANG['dashboard_coupon_min_label'] = 'حداقل مبلغ';
$_ADDONLANG['dashboard_coupon_lifetime_label'] = 'اعتبار کد';
$_ADDONLANG['dashboard_coupon_lifetime_value'] = '{days} روز';
$_ADDONLANG['dashboard_coupon_amount_label'] = 'مبلغ تبدیل';
$_ADDONLANG['dashboard_coupon_warning'] = 'پس از ایجاد، اعتبار وفاداری مصرف‌شده <strong>قابل بازگشت نیست</strong> و تنها یک‌بار قابل استفاده است.';
$_ADDONLANG['dashboard_coupon_confirm'] = 'شرایط فوق را مطالعه کرده و می‌پذیرم';
$_ADDONLANG['dashboard_coupon_submit'] = 'ساخت کد تخفیف';
$_ADDONLANG['dashboard_coupon_history_title']    = 'کدهای قبلی شما';
$_ADDONLANG['dashboard_eligible_services_btn']   = 'مشاهده سرویس‌های مشمول';
$_ADDONLANG['dashboard_eligible_services_title'] = 'سرویس‌های مشمول تخفیف';
$_ADDONLANG['dashboard_eligible_services_intro'] = 'کد تخفیف شما برای سرویس‌های زیر قابل استفاده است.';
$_ADDONLANG['dashboard_coupon_no_codes'] = 'هنوز کدی ایجاد نکرده‌اید.';
$_ADDONLANG['dashboard_coupon_disabled_no_balance'] = 'برای ساخت کد به حداقل {min} موجودی وفاداری نیاز دارید.';
$_ADDONLANG['dashboard_coupon_disabled_no_products'] = 'ساخت کد در حال حاضر غیرفعال است — لطفاً با پشتیبانی تماس بگیرید.';
// ─── نرخ‌های کسب اعتبار (داشبورد کلاینت) ──────────────────────────
$_ADDONLANG['dashboard_earn_rates_title']    = 'نرخ‌های کسب اعتبار';
$_ADDONLANG['dashboard_earn_rates_sub']      = 'مشاهده میزان اعتبار کسب‌شده به ازای هر گروه محصول بر اساس سطح وفاداری شما.';
$_ADDONLANG['dashboard_earn_col_new']        = 'سفارش جدید';
$_ADDONLANG['dashboard_earn_col_renew']      = 'تمدید';
$_ADDONLANG['dashboard_earn_label_buy']      = 'خرید';
$_ADDONLANG['dashboard_earn_label_renew']    = 'تمدید';
$_ADDONLANG['dashboard_earn_products_label'] = 'سرویس‌های مشمول';
$_ADDONLANG['dashboard_earn_no_rates']       = 'هنوز نرخ کسب اعتبار تنظیم نشده است.';
$_ADDONLANG['dashboard_earn_group_col']      = 'گروه محصول';
$_ADDONLANG['dashboard_earn_view_products']        = 'مشاهده محصولات';
$_ADDONLANG['dashboard_earn_modal_title']          = 'محصولات گروه';
$_ADDONLANG['dashboard_earn_modal_group_addons']   = 'افزونه‌ها';
$_ADDONLANG['dashboard_earn_modal_group_tlds']     = 'پسوندهای دامنه';
$_ADDONLANG['dashboard_earn_modal_product_count_suffix'] = 'سرویس واجد شرایط';
$_ADDONLANG['dashboard_history_title'] = 'تاریخچه تراکنش‌ها';
$_ADDONLANG['dashboard_buckets_title'] = 'اعتبارهای فعال (به ترتیب FIFO)';
$_ADDONLANG['dashboard_guide_title'] = 'قوانین باشگاه وفاداری';
$_ADDONLANG['dashboard_guide_rule_1'] = '<strong>کسب امتیاز:</strong> هر فاکتور پرداخت‌شده، بر اساس نرخ تعیین‌شده به موجودی وفاداری شما اضافه می‌کند.';
$_ADDONLANG['dashboard_guide_rule_2'] = '<strong>واجد شرایط بودن سطح:</strong> سطوح بر اساس میزان خرید شما در بازه زمانی تعیین‌شده ارزیابی می‌شوند. سطوح بالاتر تخفیف‌های بیشتری روی محصولات واجد شرایط ارائه می‌دهند.';
$_ADDONLANG['dashboard_guide_rule_3'] = '<strong>انقضا:</strong> اعتبارها پس از مدت تعیین‌شده منقضی می‌شوند. قبل از انقضا، آن‌ها را روی فاکتور اعمال کنید یا به کد تخفیف تبدیل کنید.';
$_ADDONLANG['dashboard_guide_rule_4'] = '<strong>کدهای تخفیف:</strong> کدهای ساخته‌شده از موجودی شما، یکبار مصرف، قفل به حساب شما، و فقط روی محصولات واجد شرایط قابل اعمال هستند.';

// ─── Reports (Phase 9) ───────────────────────────────────────────────
$_ADDONLANG['reports_title'] = 'گزارش‌ها';
$_ADDONLANG['reports_subtitle'] = 'تحلیل‌های تجمیعی سطوح، تعهد اعتباری، الگوهای استفاده و کدهای تخفیف.';
$_ADDONLANG['reports_section_tier_dist'] = 'توزیع سطوح';
$_ADDONLANG['reports_section_liability'] = 'تعهد اعتباری در گردش';
$_ADDONLANG['reports_section_redemption'] = 'الگوهای استفاده — ۳۰ روز اخیر';
$_ADDONLANG['reports_section_top_clients'] = '۱۰ کاربر برتر بر اساس موجودی';
$_ADDONLANG['reports_section_code_stats'] = 'آمار کدهای تخفیف';
$_ADDONLANG['reports_col_tier'] = 'سطح';
$_ADDONLANG['reports_col_type'] = 'نوع';
$_ADDONLANG['reports_col_clients'] = 'کاربران';
$_ADDONLANG['reports_col_percentage'] = '٪';
$_ADDONLANG['reports_col_amount'] = 'مبلغ';
$_ADDONLANG['reports_col_count'] = 'تعداد';
$_ADDONLANG['reports_col_balance'] = 'موجودی';
$_ADDONLANG['reports_col_client'] = 'کاربر';
$_ADDONLANG['reports_col_email'] = 'ایمیل';
$_ADDONLANG['reports_liability_label_total'] = 'مجموع تعهد';
$_ADDONLANG['reports_liability_label_buckets'] = 'بُن‌های فعال';
$_ADDONLANG['reports_liability_label_clients'] = 'کاربران با موجودی';
$_ADDONLANG['reports_liability_label_avg'] = 'میانگین';
$_ADDONLANG['reports_redemption_earned'] = 'کسب‌شده';
$_ADDONLANG['reports_redemption_consumed'] = 'مصرف‌شده';
$_ADDONLANG['reports_redemption_expired'] = 'منقضی';
$_ADDONLANG['reports_redemption_refunded'] = 'بازگشتی';
$_ADDONLANG['reports_redemption_net'] = 'تغییر خالص';
$_ADDONLANG['reports_codes_total'] = 'تعداد کل کدها';
$_ADDONLANG['reports_codes_active'] = 'فعال';
$_ADDONLANG['reports_codes_used'] = 'استفاده‌شده';
$_ADDONLANG['reports_codes_expired'] = 'منقضی‌شده';
$_ADDONLANG['reports_codes_revoked'] = 'لغوشده';
$_ADDONLANG['reports_codes_total_value'] = 'مجموع ارزش صادرشده';
$_ADDONLANG['reports_codes_total_value_used'] = 'مجموع ارزش استفاده‌شده';
$_ADDONLANG['reports_no_data'] = 'هنوز داده‌ای ثبت نشده است.';
$_ADDONLANG['reports_view_client'] = 'مشاهده';
$_ADDONLANG['cronjob_expiring_soon_notification'] = 'اطلاع‌رسانی انقضای نزدیک';

// ─── Phase 8 — SMS bodies (مناسب 160 کاراکتر) ────────────────────────
$_ADDONLANG['sms_tier_promoted'] = 'تبریک! سطح وفاداری شما به {tier} ارتقا یافت.';
$_ADDONLANG['sms_downgrade_warning'] = 'هشدار: سطح {tier} شما تا {days} روز دیگر منقضی می‌شود. برای حفظ، شارژ کنید.';
$_ADDONLANG['sms_expiring_soon'] = 'یادآوری: اعتبار وفاداری {amount} تا {days} روز دیگر منقضی می‌شود.';
$_ADDONLANG['sms_discount_code_issued'] = 'کد تخفیف وفاداری {code} به مبلغ {amount} آماده استفاده است.';

// ─── Phase 8 — پیام‌های اعتبارسنجی سبد خرید ────────────────────────
$_ADDONLANG['cart_code_belongs_to_another_client'] = 'این کد تخفیف وفاداری متعلق به حساب کاربری دیگری است و در اینجا قابل استفاده نیست.';
$_ADDONLANG['cart_code_not_active'] = 'این کد تخفیف وفاداری دیگر فعال نیست (منقضی شده، استفاده‌شده یا لغو شده).';

// ─── Source labels ────────────────────────────────────────────────────
$_ADDONLANG['source_invoice'] = 'فاکتور';
$_ADDONLANG['source_manual'] = 'ادمین';
$_ADDONLANG['source_expiration'] = 'سیستم (انقضا)';
$_ADDONLANG['source_discount_code'] = 'کد تخفیف';
$_ADDONLANG['source_refund'] = 'بازگشت';
$_ADDONLANG['source_migration'] = 'مهاجرت داده';

// ─── فاز 11.3 — تب گزارش‌گیری در تنظیمات ───────────────────────────
$_ADDONLANG['settings_panel_logging']     = 'تنظیمات گزارش رویدادها';
$_ADDONLANG['settings_panel_logging_sub'] = 'کنترل ثبت رویدادهای کلیدی و مدت نگه‌داری آن‌ها. صفحه کامل جست‌وجو در <a href="addonmodules.php?module=loyaltySystem&action=audit-log">تاریخچه رویدادها</a> در دسترس است.';
$_ADDONLANG['settings_field_audit_enabled']  = 'فعال‌سازی گزارش رویدادها (سوئیچ اصلی)';
$_ADDONLANG['settings_help_audit_enabled']   = 'در حالت غیرفعال، هیچ رویدادی در پایگاه‌داده ثبت نمی‌شود. هر فراخوانی <code>AuditLogger::record()</code> در همان خط اول، بدون هیچ عملیات دیتابیسی، خاتمه می‌یابد. به‌صورت پیش‌فرض فعال است.';
$_ADDONLANG['settings_field_audit_retention']= 'مدت نگه‌داری (روز)';
$_ADDONLANG['settings_help_audit_retention'] = 'رکوردهای قدیمی‌تر از این مقدار، توسط Cron روزانه حذف می‌شوند. حذف به‌صورت دسته‌ای (۵۰۰ ردیف، با مکث ۵۰ میلی‌ثانیه، حداکثر ۱۰۰٬۰۰۰ ردیف در هر اجرا) انجام می‌شود تا جدول قفل نشود. بازه مجاز: ۷ تا ۳۶۵۰ روز. پیش‌فرض ۹۰.';
$_ADDONLANG['settings_logging_stat_total']   = 'کل ردیف‌ها';
$_ADDONLANG['settings_logging_window_range'] = 'بازه فعلی: %s تا %s';
$_ADDONLANG['settings_logging_view_link_html'] = 'برای جست‌وجوی پیشرفته بر اساس کاربر، نوع رویداد، شدت و تاریخ، صفحه <a href="addonmodules.php?module=loyaltySystem&action=audit-log"><strong>تاریخچه رویدادها</strong></a> را باز کنید.';

// ─── فاز 11.3 — صفحه نمایش تاریخچه رویدادها ─────────────────────────
$_ADDONLANG['audit_log_title']            = 'تاریخچه رویدادها';
$_ADDONLANG['audit_log_subtitle']         = 'رویدادهای کلیدی تمام ماژول. بر اساس کاربر، نوع رویداد، شدت یا تاریخ فیلتر کنید.';
$_ADDONLANG['audit_log_export_csv']       = 'خروجی CSV از فیلتر فعلی';
$_ADDONLANG['audit_log_disabled_title']   = 'گزارش رویدادها در حال حاضر غیرفعال است.';
$_ADDONLANG['audit_log_disabled_msg_html']= 'تا زمانی که سوئیچ اصلی در <a href="addonmodules.php?module=loyaltySystem&action=settings&tab=logging">تنظیمات ← گزارش‌گیری</a> فعال نشود، رویداد جدیدی ثبت نمی‌شود. رکوردهای موجود همچنان قابل جست‌وجو هستند.';
$_ADDONLANG['audit_log_total_rows']       = 'کل ردیف‌ها';
$_ADDONLANG['audit_log_retention_label']  = 'مدت نگه‌داری';
$_ADDONLANG['audit_log_filter_client']    = 'شناسه کاربر';
$_ADDONLANG['audit_log_filter_severity']  = 'شدت';
$_ADDONLANG['audit_log_filter_severity_any'] = 'همه';
$_ADDONLANG['audit_log_filter_from']      = 'از تاریخ';
$_ADDONLANG['audit_log_filter_to']        = 'تا تاریخ';
$_ADDONLANG['audit_log_filter_search']    = 'جست‌وجو در متن';
$_ADDONLANG['audit_log_filter_search_placeholder'] = 'شناسه فاکتور، شناسه تراکنش، کلیدواژه خطا…';
$_ADDONLANG['audit_log_filter_event_types']= 'انواع رویداد';
$_ADDONLANG['audit_log_apply_filters']    = 'اعمال فیلترها';
$_ADDONLANG['audit_log_clear_filters']    = 'پاک‌کردن';
$_ADDONLANG['audit_log_result_count']     = '%s ردیف مطابقت دارد';
$_ADDONLANG['audit_log_col_time']         = 'زمان';
$_ADDONLANG['audit_log_col_event']        = 'رویداد';
$_ADDONLANG['audit_log_col_client']       = 'کاربر';
$_ADDONLANG['audit_log_col_amount']       = 'مبلغ';
$_ADDONLANG['audit_log_col_related']      = 'منبع';
$_ADDONLANG['audit_log_col_message']      = 'پیام / جزئیات';
$_ADDONLANG['audit_log_empty']            = 'رویدادی یافت نشد. فیلترها را بازتر کنید یا از فعال بودن گزارش‌گیری مطمئن شوید.';
$_ADDONLANG['audit_log_page_of']          = 'صفحه %d از %d';
$_ADDONLANG['audit_log_page_prev']        = 'قبلی';
$_ADDONLANG['audit_log_page_next']        = 'بعدی';

// ─── فاز 12 — صفحه «گروه‌های بازاریابی» ──────────────────────────
$_ADDONLANG['nav_marketing_segments']         = 'گروه‌های بازاریابی';
$_ADDONLANG['marketing_page_title']           = 'گروه‌های بازاریابی';
$_ADDONLANG['marketing_page_subtitle']        = 'با ترکیب فیلترها گروه‌های هدف بسازید، نتیجه را پیش‌نمایش بگیرید و برای کمپین‌های ایمیل و پیامک به CSV خروجی بگیرید.';
$_ADDONLANG['marketing_rollout_scope']        = 'این موتور تنها روی %s اجرا می‌شود — کاربران خارج از scope برای این بخش نامرئی هستند.';
$_ADDONLANG['marketing_builder_title']        = 'سازنده فیلتر';
$_ADDONLANG['marketing_builder_sub']          = 'یک یا چند فیلتر انتخاب کنید. به‌صورت پیش‌فرض همه فیلترها با AND ترکیب می‌شوند. قبل از خروجی، پیش‌نمایش بگیرید.';
$_ADDONLANG['marketing_no_filters_yet']       = 'هنوز فیلتری اضافه نشده. برای شروع روی «+ افزودن فیلتر» کلیک کنید.';
$_ADDONLANG['marketing_add_filter']           = 'افزودن فیلتر';
$_ADDONLANG['marketing_pick_filter']          = 'مرور فیلترهای موجود';
$_ADDONLANG['marketing_run_preview']          = 'اجرای پیش‌نمایش';
$_ADDONLANG['marketing_export_csv']           = 'خروجی CSV';
$_ADDONLANG['marketing_mandatory_title']      = 'همیشه اعمال می‌شود';
$_ADDONLANG['marketing_mandatory_rollout']    = 'تنها کاربران داخل scope فعلی Rollout قابل مشاهده هستند.';
$_ADDONLANG['marketing_mandatory_optout']     = 'کاربرانی که از دریافت ایمیل بازاریابی انصراف داده‌اند، به‌صورت خودکار حذف می‌شوند.';
$_ADDONLANG['marketing_preview_title']        = 'پیش‌نمایش (۱۰۰ ردیف اول)';
$_ADDONLANG['marketing_preview_empty']        = 'برای دیدن کاربران منطبق، پیش‌نمایش اجرا کنید.';
// Phase 13 hotfix — Sort By
$_ADDONLANG['marketing_sort_by']              = 'مرتب‌سازی بر اساس';
$_ADDONLANG['marketing_sort_client_id']       = 'شناسه کاربر';
$_ADDONLANG['marketing_sort_first_name']      = 'نام';
$_ADDONLANG['marketing_sort_last_name']       = 'نام خانوادگی';
$_ADDONLANG['marketing_sort_email']           = 'ایمیل';
$_ADDONLANG['marketing_sort_signup_date']     = 'تاریخ ثبت‌نام';
$_ADDONLANG['marketing_sort_country']         = 'کشور';
$_ADDONLANG['marketing_sort_status']          = 'وضعیت';
$_ADDONLANG['marketing_sort_asc']             = 'صعودی';
$_ADDONLANG['marketing_sort_desc']            = 'نزولی';
// Phase 13 hotfix — debug-SQL panel
$_ADDONLANG['marketing_debug_summary']        = 'SQL کامپایل‌شده (دیباگ)';
$_ADDONLANG['marketing_recent_exports']       = 'خروجی‌های اخیر (۷ روز گذشته)';
$_ADDONLANG['marketing_no_recent_exports']    = 'خروجی اخیری وجود ندارد.';
$_ADDONLANG['marketing_jobs_col_id']          = 'شناسه';
$_ADDONLANG['marketing_jobs_col_created']     = 'زمان ایجاد';
$_ADDONLANG['marketing_jobs_col_status']      = 'وضعیت';
$_ADDONLANG['marketing_jobs_col_rows']        = 'تعداد';
$_ADDONLANG['marketing_jobs_col_action']      = 'عملیات';
$_ADDONLANG['marketing_download']             = 'دانلود';
$_ADDONLANG['marketing_view_error']           = 'مشاهده خطا';
$_ADDONLANG['marketing_export_queued']        = 'خروجی %s کاربر در صف کار پس‌زمینه #%d قرار گرفت. تا ۵ دقیقه آینده آماده دانلود خواهد بود.';
$_ADDONLANG['marketing_export_failed']        = 'خطا در خروجی: %s';
$_ADDONLANG['marketing_export_missing_id']    = 'شناسه کار نامعتبر است.';
$_ADDONLANG['marketing_export_access_denied'] = 'شما اجازه دسترسی به این خروجی را ندارید.';
$_ADDONLANG['marketing_export_not_ready']     = 'این خروجی هنوز آماده نیست یا فایل آن دیگر در دسترس نیست.';

// عناوین گروه فیلترها
$_ADDONLANG['segment_group_identity']     = 'هویت کاربر';
$_ADDONLANG['segment_group_tier']         = 'سطح وفاداری';
$_ADDONLANG['segment_group_points']       = 'موجودی امتیاز';
$_ADDONLANG['segment_group_spending']     = 'رفتار خرید';
$_ADDONLANG['segment_group_services']     = 'سرویس و محصول';
$_ADDONLANG['segment_group_engagement']   = 'تعامل';
$_ADDONLANG['segment_group_segmentation'] = 'گروه‌بندی سفارشی';

// فیلترهای گروه A
$_ADDONLANG['segment_filter_client_status']     = 'وضعیت کاربر';
$_ADDONLANG['segment_filter_country']           = 'کشور';
$_ADDONLANG['segment_filter_state']             = 'استان / منطقه';
$_ADDONLANG['segment_filter_currency']          = 'ارز';
$_ADDONLANG['segment_filter_language']          = 'زبان';
$_ADDONLANG['segment_filter_email_domain']      = 'دامنه ایمیل';
$_ADDONLANG['segment_filter_email_domain_help'] = 'مثلاً gmail.com — هر چیزی بعد از @ تطابق دارد';
$_ADDONLANG['segment_filter_signup_date']       = 'تاریخ ثبت‌نام';
$_ADDONLANG['segment_filter_last_login_days']   = 'ورود در N روز گذشته';
$_ADDONLANG['segment_filter_client_group']      = 'گروه مشتری WHMCS';

// فیلترهای گروه B
$_ADDONLANG['segment_filter_current_tier']            = 'سطح فعلی';
$_ADDONLANG['segment_filter_tier_assigned_days']      = 'سطح در N روز گذشته اختصاص یافته';
$_ADDONLANG['segment_filter_tier_assigned_days_help'] = 'کاربرانی که اخیراً ارتقا یافته‌اند';
$_ADDONLANG['segment_filter_tier_method']             = 'روش تأیید سطح';
$_ADDONLANG['segment_filter_at_risk_downgrade']       = 'در خطر کاهش سطح';
$_ADDONLANG['segment_filter_no_tier']                 = 'بدون سطح';

// فیلترهای گروه C
$_ADDONLANG['segment_filter_available_balance']        = 'موجودی امتیاز قابل استفاده';
$_ADDONLANG['segment_filter_available_balance_help']   = 'جمع تمام سطل‌های مصرف‌نشده';
$_ADDONLANG['segment_filter_lifetime_earned']          = 'کل امتیاز کسب‌شده';
$_ADDONLANG['segment_filter_lifetime_spent']           = 'کل امتیاز مصرف‌شده';
$_ADDONLANG['segment_filter_has_unused_balance']       = 'دارای موجودی استفاده‌نشده';
$_ADDONLANG['segment_filter_has_expiring_within_days'] = 'دارای امتیاز در حال انقضا تا N روز';
$_ADDONLANG['segment_filter_last_earn_days']           = 'کسب امتیاز در N روز گذشته';
$_ADDONLANG['segment_filter_last_spend_days']          = 'مصرف امتیاز در N روز گذشته';
$_ADDONLANG['segment_filter_never_spent']              = 'تاکنون امتیازی مصرف نکرده';

// فیلترهای گروه D
$_ADDONLANG['segment_filter_lifetime_spend']            = 'کل خرید';
$_ADDONLANG['segment_filter_spend_last_days']           = 'خرید در N روز گذشته';
$_ADDONLANG['segment_filter_spend_last_days_help']      = 'همراه با حداقل/حداکثر مبلغ';
$_ADDONLANG['segment_filter_qualifying_spend_last_days']      = 'حداقل خرید معتبر در N روز گذشته';
$_ADDONLANG['segment_filter_qualifying_spend_last_days_help'] = 'از همان محاسبهٔ دقیق موتور سطح‌ها استفاده می‌کند (پرداخت خالص، تبدیل‌شده به ارز پایه) و با ارزیابی سطح مطابقت دارد. تعداد روز و حداقل مبلغ را وارد کنید.';
$_ADDONLANG['segment_filter_paid_invoice_count']        = 'تعداد فاکتورهای پرداخت‌شده';
$_ADDONLANG['segment_filter_days_since_last_invoice']   = 'پرداخت فاکتور در N روز گذشته';
$_ADDONLANG['segment_filter_has_overdue']               = 'دارای فاکتور معوق';

// فیلترهای گروه E
$_ADDONLANG['segment_filter_owns_loyalty_group']     = 'دارای محصول در گروه وفاداری';
$_ADDONLANG['segment_filter_active_services_count']  = 'تعداد سرویس فعال';
$_ADDONLANG['segment_filter_hosting_status']         = 'هاست در وضعیت';
$_ADDONLANG['segment_filter_domain_expiring_days']   = 'دامنه در حال انقضا تا N روز';

// فیلترهای گروه F
$_ADDONLANG['segment_filter_has_redeemed_coupon']         = 'کد تخفیف وفاداری استفاده‌کرده';
$_ADDONLANG['segment_filter_has_active_coupon']           = 'دارای کد تخفیف وفاداری فعال';
$_ADDONLANG['segment_filter_received_downgrade_warning']  = 'هشدار کاهش سطح دریافت‌کرده';

// فیلترهای گروه G
$_ADDONLANG['segment_filter_in_specific_whmcs_group'] = 'عضو گروه مشخص WHMCS';

// گزینه‌ها
$_ADDONLANG['segment_status_active']        = 'فعال';
$_ADDONLANG['segment_status_inactive']      = 'غیرفعال';
$_ADDONLANG['segment_status_closed']        = 'بسته';
$_ADDONLANG['segment_tier_method_purchase'] = 'از طریق خرید';
$_ADDONLANG['segment_tier_method_wallet']   = 'از طریق موجودی کیف پول';

// برچسب‌های scope Rollout
$_ADDONLANG['segment_rollout_label_disabled']         = 'هیچ کاربری (Rollout غیرفعال)';
$_ADDONLANG['segment_rollout_label_specific_clients'] = 'فقط کاربران مشخص‌شده';
$_ADDONLANG['segment_rollout_label_client_groups']    = 'گروه‌های مشتری انتخاب‌شده';
$_ADDONLANG['segment_rollout_label_global']           = 'همه کاربران (Rollout سراسری)';

// ─── فاز 13 — کنترل دسترسی نقش‌محور (RBAC) ───────────────────────
$_ADDONLANG['nav_permissions']                = 'مجوزها';

$_ADDONLANG['rbac_page_title']                = 'مجوزها';
$_ADDONLANG['rbac_page_subtitle']             = 'دسترسی دقیق به بخش‌های ماژول را بر اساس نقش‌های ادمین WHMCS و ادمین‌های مشخص تنظیم کنید.';

$_ADDONLANG['rbac_bootstrap_title']           = 'حالت راه‌اندازی اولیه';
$_ADDONLANG['rbac_bootstrap_message']         = 'هنوز هیچ مجوزی تخصیص داده نشده است. تمام ادمین‌هایی که به این ماژول دسترسی دارند در حال حاضر دسترسی کامل دارند. برای فعال‌سازی RBAC اولین تخصیص را در زیر ذخیره کنید.';

$_ADDONLANG['rbac_configured_title']          = 'RBAC فعال';
$_ADDONLANG['rbac_configured_message']        = 'مجوزها برای %d نقش و %d ادمین تنظیم شده‌اند. نقش‌های بدون تخصیص هیچ دسترسی‌ای ندارند.';

$_ADDONLANG['rbac_section_roles']             = 'مجوز نقش‌ها';
$_ADDONLANG['rbac_section_roles_sub']         = 'به نقش‌های ادمین WHMCS scope اختصاص دهید. تمام ادمین‌های آن نقش این مجوزها را به ارث می‌برند.';
$_ADDONLANG['rbac_section_admins']            = 'استثناهای ادمین خاص';
$_ADDONLANG['rbac_section_admins_sub']        = 'تخصیص اضافی scope برای هر ادمین. این موارد به scopeهای نقش اضافه می‌شوند (نه جایگزین آن‌ها).';

$_ADDONLANG['rbac_col_role']                  = 'نقش WHMCS';
$_ADDONLANG['rbac_col_admin']                 = 'ادمین';
$_ADDONLANG['rbac_col_wildcard']              = 'همه scopeها (*)';
$_ADDONLANG['rbac_col_autofull']              = 'دسترسی کامل خودکار';
$_ADDONLANG['rbac_wildcard_all']              = 'همه';

$_ADDONLANG['rbac_no_roles_in_whmcs']         = 'نقش ادمینی در WHMCS یافت نشد.';
$_ADDONLANG['rbac_no_admins']                 = 'ادمینی در WHMCS یافت نشد.';

$_ADDONLANG['rbac_save_button']               = 'ذخیره مجوزها';
$_ADDONLANG['rbac_save_success']              = 'مجوزها ذخیره شدند.';
$_ADDONLANG['rbac_save_failed']               = 'خطا در ذخیره مجوزها: {error}';
$_ADDONLANG['rbac_settings_tab_denied']       = 'نقش شما اجازه ذخیره تب {tab} را ندارد (scope موردنیاز: {scope}).';

// عناوین گروه‌های scope
$_ADDONLANG['rbac_scope_group_dashboard']     = 'داشبورد و مشاهده';
$_ADDONLANG['rbac_scope_group_config']        = 'پیکربندی وفاداری';
$_ADDONLANG['rbac_scope_group_credit']        = 'اعتبار کاربر';
$_ADDONLANG['rbac_scope_group_system']        = 'پیکربندی سیستم';
$_ADDONLANG['rbac_scope_group_marketing']     = 'بازاریابی';
$_ADDONLANG['rbac_scope_group_rbac']          = 'RBAC';

// برچسب‌های scope
$_ADDONLANG['rbac_scope_view_dashboard']           = 'مشاهده داشبورد';
$_ADDONLANG['rbac_scope_view_reports']             = 'مشاهده گزارش‌ها';
$_ADDONLANG['rbac_scope_view_audit_log']           = 'مشاهده تاریخچه رویدادها';
$_ADDONLANG['rbac_scope_purge_audit_log']          = 'پاک‌سازی کامل گزارش رویدادها (فقط مدیران کل)';
$_ADDONLANG['rbac_scope_manage_tiers']             = 'مدیریت سطوح';
$_ADDONLANG['rbac_scope_manage_product_groups']    = 'مدیریت گروه‌های محصول';
$_ADDONLANG['rbac_scope_manage_discount_codes']    = 'مدیریت کدهای تخفیف';
$_ADDONLANG['rbac_scope_view_credit']              = 'مشاهده اعتبار (فقط خواندنی)';
$_ADDONLANG['rbac_scope_manage_credit']                  = 'مدیریت اعتبار (افزایش/کاهش)';
$_ADDONLANG['rbac_scope_manage_client_loyalty_popup']    = 'پاپ‌آپ اعتبار وفاداری مشتری (مشاهده و مدیریت)';
$_ADDONLANG['rbac_scope_view_settings']                  = 'مشاهده تنظیمات';
$_ADDONLANG['rbac_scope_manage_settings']          = 'ذخیره تنظیمات (اکثر تب‌ها)';
$_ADDONLANG['rbac_scope_manage_rollout']           = 'ذخیره تب Rollout';
$_ADDONLANG['rbac_scope_manage_logging']           = 'ذخیره تب گزارش‌گیری';
$_ADDONLANG['rbac_scope_view_marketing_segments']  = 'مشاهده گروه‌های بازاریابی';
$_ADDONLANG['rbac_scope_export_marketing_data']    = 'خروجی داده بازاریابی (CSV)';
$_ADDONLANG['rbac_scope_manage_permissions']       = 'مدیریت مجوزها (RBAC)';

// صفحه دسترسی رد شد
$_ADDONLANG['rbac_denied_title']             = 'دسترسی رد شد';
$_ADDONLANG['rbac_denied_subtitle']          = 'شما اجازه دسترسی به این بخش را ندارید.';
$_ADDONLANG['rbac_denied_none_title']        = 'هیچ مجوزی تخصیص داده نشده';
$_ADDONLANG['rbac_denied_none_message']      = 'نقش شما %s هیچ scope در این ماژول ندارد. لطفاً برای دریافت دسترسی با مدیر سامانه وفاداری تماس بگیرید.';
$_ADDONLANG['rbac_denied_specific_title']    = 'دسترسی به بخش لازم است';
$_ADDONLANG['rbac_denied_specific_message']  = 'این بخش به scope مجوز %s نیاز دارد که نقش شما %s در حال حاضر آن را ندارد.';
$_ADDONLANG['rbac_denied_accessible_title']  = 'بخش‌هایی که می‌توانید مشاهده کنید';
$_ADDONLANG['rbac_denied_help_attempted']    = 'عمل تلاش‌شده';
$_ADDONLANG['rbac_denied_help_required']     = 'scope موردنیاز';
