<?php

namespace LoyaltySystem\Notifications;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Inserts loyalty email templates into tblemailtemplates on install
 * and on upgrade. Idempotent — never overwrites a template the admin
 * has customised (checks for existing row with same name+language).
 *
 * Templates (each in default + persian variant):
 *   mod_loyalty_tier_promoted
 *   mod_loyalty_downgrade_warning
 *   mod_loyalty_expiring_soon
 *   mod_loyalty_discount_code_issued
 *
 * WHMCS picks the language variant matching the client's
 * tblclients.language; otherwise falls back to language=''.
 */
class EmailTemplateSeeder
{
    /** @var AuditLogger */
    private $audit;

    public function __construct(AuditLogger $audit)
    {
        $this->audit = $audit;
    }

    public function seed()
    {
        $inserted = 0;
        $skipped = 0;
        foreach ($this->templates() as $name => $variants) {
            foreach ($variants as $language => $tpl) {
                if ($this->insertIfMissing($name, $language, $tpl['subject'], $tpl['message'])) {
                    $inserted++;
                } else {
                    $skipped++;
                }
            }
        }
        // Phase 11.3 — Seeding is a one-shot bootstrap event; the
        // activation summary banner already surfaces the outcome.
        // No audit row needed here.
        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    private function insertIfMissing($name, $language, $subject, $message)
    {
        try {
            $exists = Capsule::table('tblemailtemplates')
                ->where('name', $name)
                ->where('language', $language)
                ->exists();
            if ($exists) {
                return false;
            }
            Capsule::table('tblemailtemplates')->insert([
                'name'      => $name,
                'language'  => $language,
                'type'      => 'general',
                'subject'   => $subject,
                'message'   => $message,
                'fromname'  => '',
                'fromemail' => '',
                'disabled'  => 0,
                'custom'    => 1,
                'copyto'    => '',
                'plaintext' => 0,
            ]);
            return true;
        } catch (\Throwable $e) {
            $this->audit->exception($e, ['template' => $name, 'language' => $language]);
            return false;
        }
    }

    /**
     * @return array<string, array<string, array{subject:string, message:string}>>
     */
    private function templates()
    {
        return [
            'mod_loyalty_tier_promoted' => [
                '' => [
                    'subject' => '🎉 Congratulations — you\'ve been upgraded to {$tier_name}',
                    'message' => $this->tplTierPromotedEnglish(),
                ],
                'persian' => [
                    'subject' => '🎉 تبریک — سطح کاربری شما به {$tier_name} ارتقا یافت',
                    'message' => $this->tplTierPromotedPersian(),
                ],
            ],
            'mod_loyalty_downgrade_warning' => [
                '' => [
                    'subject' => '⚠ Action needed — your {$tier_name} tier expires in {$warning_days} days',
                    'message' => $this->tplDowngradeEnglish(),
                ],
                'persian' => [
                    'subject' => '⚠ هشدار — سطح {$tier_name} شما تا {$warning_days} روز دیگر منقضی می‌شود',
                    'message' => $this->tplDowngradePersian(),
                ],
            ],
            'mod_loyalty_expiring_soon' => [
                '' => [
                    'subject' => '⏰ Your loyalty credit of {$amount} expires in {$days_left} days',
                    'message' => $this->tplExpiringEnglish(),
                ],
                'persian' => [
                    'subject' => '⏰ اعتبار وفاداری {$amount} شما تا {$days_left} روز دیگر منقضی می‌شود',
                    'message' => $this->tplExpiringPersian(),
                ],
            ],
            'mod_loyalty_discount_code_issued' => [
                '' => [
                    'subject' => '✓ Your loyalty discount code {$code} is ready',
                    'message' => $this->tplCodeIssuedEnglish(),
                ],
                'persian' => [
                    'subject' => '✓ کد تخفیف وفاداری {$code} آماده استفاده است',
                    'message' => $this->tplCodeIssuedPersian(),
                ],
            ],
        ];
    }

    // ─── English template bodies ────────────────────────────────────────

    private function tplTierPromotedEnglish()
    {
        return <<<HTML
<p>Hi {\$client_first_name},</p>

<p>Great news — your loyalty status has been upgraded to <strong>{\$tier_name}</strong>!</p>

<p>You now enjoy exclusive discounts and benefits at your new tier. Your current loyalty balance is <strong>{\$balance}</strong>.</p>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">View your loyalty status</a>
</p>

<p>Thank you for your continued business!</p>
HTML;
    }

    private function tplDowngradeEnglish()
    {
        return <<<HTML
<p>Hi {\$client_first_name},</p>

<p>This is a friendly heads-up: your <strong>{\$tier_name}</strong> tier will expire in approximately <strong>{\$warning_days} days</strong> based on your recent activity.</p>

<p>To keep your current tier, you can:</p>
<ul>
  <li>Make a purchase of at least <strong>{\$shortfall_amount}</strong></li>
  {if \$wallet_shortfall}<li>Or top up your wallet balance to at least <strong>{\$wallet_shortfall}</strong></li>{/if}
</ul>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">View loyalty dashboard</a>
</p>

<p>Thank you for your continued business!</p>
HTML;
    }

    private function tplExpiringEnglish()
    {
        return <<<HTML
<p>Hi {\$client_first_name},</p>

<p>A heads-up: your loyalty credit of <strong>{\$amount}</strong> will expire on <strong>{\$expires_at}</strong> ({\$days_left} days from now).</p>

<p>To avoid losing it, apply it to one of your unpaid invoices or convert it to a discount code.</p>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">Use your credit now</a>
</p>

<p>Thank you for your continued business!</p>
HTML;
    }

    private function tplCodeIssuedEnglish()
    {
        return <<<HTML
<p>Hi {\$client_first_name},</p>

<p>Your loyalty discount code is ready to use:</p>

<p style="text-align:center;font-size:24px;font-weight:bold;letter-spacing:2px;padding:16px;background:#f3f4f6;border-radius:8px;font-family:monospace;">
  {\$code}
</p>

<table style="width:100%;border-collapse:collapse;margin:16px 0;">
  <tr><td style="padding:6px 0;color:#666;">Value</td><td style="padding:6px 0;text-align:right;"><strong>{\$amount}</strong></td></tr>
  <tr><td style="padding:6px 0;color:#666;">Valid until</td><td style="padding:6px 0;text-align:right;"><strong>{\$expires_at}</strong></td></tr>
</table>

<p><strong>Important:</strong></p>
<ul>
  <li>This code can be used <strong>only once</strong>.</li>
  <li>The code is locked to <strong>your account</strong>.</li>
  <li>The loyalty credit used to create it is <strong>non-refundable</strong>.</li>
</ul>

<p>Thank you for your continued business!</p>
HTML;
    }

    // ─── Persian template bodies ────────────────────────────────────────

    private function tplTierPromotedPersian()
    {
        return <<<HTML
<div dir="rtl" style="text-align:right;">
<p>{\$client_first_name} عزیز،</p>

<p>خبر خوب — سطح وفاداری شما به <strong>{\$tier_name}</strong> ارتقا یافت!</p>

<p>از این پس از تخفیف‌ها و مزایای انحصاری سطح جدید بهره‌مند خواهید شد. موجودی فعلی اعتبار وفاداری شما: <strong>{\$balance}</strong></p>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">مشاهده وضعیت وفاداری</a>
</p>

<p>از همراهی شما متشکریم!</p>
</div>
HTML;
    }

    private function tplDowngradePersian()
    {
        return <<<HTML
<div dir="rtl" style="text-align:right;">
<p>{\$client_first_name} عزیز،</p>

<p>این یک یادآوری دوستانه است: سطح <strong>{\$tier_name}</strong> شما براساس فعالیت اخیرتان حدود <strong>{\$warning_days} روز دیگر</strong> منقضی خواهد شد.</p>

<p>برای حفظ سطح فعلی می‌توانید:</p>
<ul>
  <li>حداقل <strong>{\$shortfall_amount}</strong> خرید کنید</li>
  {if \$wallet_shortfall}<li>یا کیف پول خود را حداقل به <strong>{\$wallet_shortfall}</strong> شارژ کنید</li>{/if}
</ul>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">مشاهده داشبورد وفاداری</a>
</p>

<p>از همراهی شما متشکریم!</p>
</div>
HTML;
    }

    private function tplExpiringPersian()
    {
        return <<<HTML
<div dir="rtl" style="text-align:right;">
<p>{\$client_first_name} عزیز،</p>

<p>یادآوری: اعتبار وفاداری شما به مبلغ <strong>{\$amount}</strong> در تاریخ <strong>{\$expires_at}</strong> (تا {\$days_left} روز دیگر) منقضی خواهد شد.</p>

<p>برای جلوگیری از انقضا، می‌توانید آن را روی فاکتورهای پرداخت‌نشده اعمال کنید یا به کد تخفیف تبدیل کنید.</p>

<p style="margin:24px 0;">
  <a href="{\$loyalty_url}" style="background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;">استفاده از اعتبار</a>
</p>

<p>از همراهی شما متشکریم!</p>
</div>
HTML;
    }

    private function tplCodeIssuedPersian()
    {
        return <<<HTML
<div dir="rtl" style="text-align:right;">
<p>{\$client_first_name} عزیز،</p>

<p>کد تخفیف وفاداری شما آماده استفاده است:</p>

<p style="text-align:center;font-size:24px;font-weight:bold;letter-spacing:2px;padding:16px;background:#f3f4f6;border-radius:8px;font-family:monospace;direction:ltr;">
  {\$code}
</p>

<table style="width:100%;border-collapse:collapse;margin:16px 0;">
  <tr><td style="padding:6px 0;color:#666;">مبلغ</td><td style="padding:6px 0;text-align:left;"><strong>{\$amount}</strong></td></tr>
  <tr><td style="padding:6px 0;color:#666;">معتبر تا</td><td style="padding:6px 0;text-align:left;"><strong>{\$expires_at}</strong></td></tr>
</table>

<p><strong>نکات مهم:</strong></p>
<ul>
  <li>این کد <strong>تنها یک بار</strong> قابل استفاده است.</li>
  <li>کد به <strong>حساب کاربری شما</strong> قفل شده و دیگران نمی‌توانند از آن استفاده کنند.</li>
  <li>اعتباری که برای ساخت این کد استفاده شده <strong>قابل بازگشت نیست</strong>.</li>
</ul>

<p>از همراهی شما متشکریم!</p>
</div>
HTML;
    }
}
