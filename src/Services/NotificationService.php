<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Notifications\SmsDriverInterface;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Support\Lang;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

/**
 * Central notification dispatcher. Four public events:
 *
 *   tierPromoted($clientId, $fromTierId, $toTierId, $balance)
 *   downgradeWarning($clientId, array $risk)
 *   expiringSoon($clientId, $bucket)
 *   discountCodeIssued($clientId, $codeRecord)
 *
 * Each event:
 *   1. Computes a stable payload_hash for the (event, client, related_id)
 *      tuple. The UNIQUE (payload_hash, channel) index on
 *      mod_loyalty_notifications_log makes duplicate sends a no-op.
 *   2. Sends email via WHMCS localAPI('SendEmail', ...) with the
 *      correct template name; WHMCS picks the language variant
 *      matching tblclients.language.
 *   3. Sends SMS via the injected driver (LogSmsDriver by default,
 *      GenericHttpSmsDriver when properly configured).
 *   4. Records both attempts in mod_loyalty_notifications_log.
 *
 * Every send path is wrapped in try/catch — a notification failure
 * never breaks the calling service (tier eval, cron job, etc.).
 */
class NotificationService
{
    const TABLE = 'mod_loyalty_notifications_log';

    const CHANNEL_EMAIL = 'email';
    const CHANNEL_SMS = 'sms';

    const EVENT_TIER_PROMOTED          = 'tier_promoted';
    const EVENT_DOWNGRADE_WARNING      = 'downgrade_warning';
    const EVENT_EXPIRING_SOON          = 'expiring_soon';
    const EVENT_DISCOUNT_CODE_ISSUED   = 'discount_code_issued';

    const TPL_TIER_PROMOTED          = 'mod_loyalty_tier_promoted';
    const TPL_DOWNGRADE_WARNING      = 'mod_loyalty_downgrade_warning';
    const TPL_EXPIRING_SOON          = 'mod_loyalty_expiring_soon';
    const TPL_DISCOUNT_CODE_ISSUED   = 'mod_loyalty_discount_code_issued';

    /** @var ConfigRepository */
    private $config;
    /** @var TierRepository */
    private $tiers;
    /** @var InvoiceRepository */
    private $invoices;
    /** @var SmsDriverInterface */
    private $sms;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        ConfigRepository $config,
        TierRepository $tiers,
        InvoiceRepository $invoices,
        SmsDriverInterface $sms,
        AuditLogger $audit
    ) {
        $this->config = $config;
        $this->tiers = $tiers;
        $this->invoices = $invoices;
        $this->sms = $sms;
        $this->audit = $audit;
    }

    // ─── Public event methods ───────────────────────────────────────────

    public function tierPromoted($clientId, $fromTierId, $toTierId, $balance = 0.0)
    {
        $client = $this->loadClient($clientId);
        if (!$client) {
            return;
        }

        $toTier = $toTierId ? $this->tiers->find($toTierId) : null;
        $fromTier = $fromTierId ? $this->tiers->find($fromTierId) : null;
        if (!$toTier) {
            return;
        }

        $currency = $this->invoices->currencyForClient($clientId);
        $lang = $this->langFor($client);

        $vars = [
            'tier_name'       => $toTier->name,
            'tier_color'      => $toTier->color ?: '#4f46e5',
            'from_tier_name'  => $fromTier ? $fromTier->name : '—',
            'balance'         => $this->invoices->formatAmount($balance, $currency),
            'loyalty_url'     => $this->loyaltyUrl(),
        ];

        $hash = $this->hash(self::EVENT_TIER_PROMOTED, $clientId, $toTier->id);
        $smsFallback = $lang->trans('sms_tier_promoted', [
            'tier' => $toTier->name,
        ]);

        $this->dispatch(
            self::EVENT_TIER_PROMOTED,
            self::TPL_TIER_PROMOTED,
            $client,
            $vars,
            ConfigKeys::SMS_TEMPLATE_TIER_PROMOTED,
            $smsFallback,
            (int) $toTier->id,
            $hash
        );
    }

    public function downgradeWarning($clientId, array $risk)
    {
        $client = $this->loadClient($clientId);
        if (!$client) {
            return;
        }

        $currency = $this->invoices->currencyForClient($clientId);
        $lang = $this->langFor($client);

        $vars = [
            'tier_name'         => (string) $risk['current_tier_name'],
            'warning_days'      => (int) $risk['warning_days'],
            'shortfall_amount'  => $this->invoices->formatAmount((float) $risk['shortfall_amount'], $currency),
            'wallet_shortfall'  => !empty($risk['shortfall_wallet'])
                ? $this->invoices->formatAmount((float) $risk['shortfall_wallet'], $currency)
                : '',
            'loyalty_url'       => $this->loyaltyUrl(),
        ];

        // Hash by (clientId, tierId, date) so a single warning per tier per day.
        $hash = $this->hash(
            self::EVENT_DOWNGRADE_WARNING,
            $clientId,
            (int) $risk['current_tier_id'],
            date('Y-m-d')
        );

        $smsFallback = $lang->trans('sms_downgrade_warning', [
            'tier' => $risk['current_tier_name'],
            'days' => (int) $risk['warning_days'],
        ]);

        $this->dispatch(
            self::EVENT_DOWNGRADE_WARNING,
            self::TPL_DOWNGRADE_WARNING,
            $client,
            $vars,
            ConfigKeys::SMS_TEMPLATE_DOWNGRADE_WARNING,
            $smsFallback,
            (int) $risk['current_tier_id'],
            $hash
        );
    }

    public function expiringSoon($clientId, $bucket)
    {
        $client = $this->loadClient($clientId);
        if (!$client || !$bucket) {
            return;
        }

        $currency = $this->invoices->currencyForClient($clientId);
        $lang = $this->langFor($client);

        $expiresAt = isset($bucket->expires_at) ? (string) $bucket->expires_at : '';
        $secsLeft = $expiresAt ? max(0, strtotime($expiresAt) - time()) : 0;
        $daysLeft = (int) ceil($secsLeft / 86400);
        $amount = (float) ($bucket->remaining_amount ?? 0);

        $vars = [
            'amount'      => $this->invoices->formatAmount($amount, $currency),
            'expires_at'  => $expiresAt,
            'days_left'   => $daysLeft,
            'loyalty_url' => $this->loyaltyUrl(),
        ];

        $hash = $this->hash(self::EVENT_EXPIRING_SOON, $clientId, (int) $bucket->id);

        $smsFallback = $lang->trans('sms_expiring_soon', [
            'amount' => $this->invoices->formatAmount($amount, $currency),
            'days'   => $daysLeft,
        ]);

        $this->dispatch(
            self::EVENT_EXPIRING_SOON,
            self::TPL_EXPIRING_SOON,
            $client,
            $vars,
            ConfigKeys::SMS_TEMPLATE_EXPIRING_SOON,
            $smsFallback,
            (int) $bucket->id,
            $hash
        );
    }

    public function discountCodeIssued($clientId, $codeRecord)
    {
        $client = $this->loadClient($clientId);
        if (!$client || !$codeRecord) {
            return;
        }

        $currency = $this->invoices->currencyForClient($clientId);
        $lang = $this->langFor($client);

        $vars = [
            'code'        => (string) $codeRecord->code,
            'amount'      => $this->invoices->formatAmount((float) $codeRecord->amount, $currency),
            'expires_at'  => (string) $codeRecord->valid_until,
            'loyalty_url' => $this->loyaltyUrl(),
        ];

        $hash = $this->hash(self::EVENT_DISCOUNT_CODE_ISSUED, $clientId, (int) $codeRecord->id);

        $smsFallback = $lang->trans('sms_discount_code_issued', [
            'code'   => $codeRecord->code,
            'amount' => $this->invoices->formatAmount((float) $codeRecord->amount, $currency),
        ]);

        $this->dispatch(
            self::EVENT_DISCOUNT_CODE_ISSUED,
            self::TPL_DISCOUNT_CODE_ISSUED,
            $client,
            $vars,
            ConfigKeys::SMS_TEMPLATE_DISCOUNT_CODE_ISSUED,
            $smsFallback,
            (int) $codeRecord->id,
            $hash
        );
    }

    // ─── Internal dispatch ──────────────────────────────────────────────

    private function dispatch($event, $template, $client, array $vars, $smsTemplateKey, $smsFallback, $relatedId, $hash)
    {
        $clientId = (int) $client->id;

        // Global recipient-scope gate. When NOTIFY_ACTIVE_CLIENTS_ONLY is
        // enabled (default), EVERY notification — email and SMS, every
        // event — is suppressed for clients whose WHMCS status is not
        // 'Active'. Single choke point so the switch governs all channels
        // and events uniformly.
        if ($this->config->getBool(ConfigKeys::NOTIFY_ACTIVE_CLIENTS_ONLY, true)
            && (!isset($client->status) || (string) $client->status !== 'Active')) {
            return;
        }

        // Always inject client-name placeholders for template friendliness.
        $vars['client_first_name'] = (string) ($client->firstname ?? '');
        $vars['client_last_name']  = (string) ($client->lastname ?? '');

        // Per-event, per-channel gating. Each event now has an independent
        // EMAIL toggle (NOTIFY_EVENT_*) and SMS toggle (NOTIFY_SMS_EVENT_*),
        // each layered on top of its channel master switch. An admin can
        // therefore route an event to email only, SMS only, both, or neither.

        if ($this->emailEnabled() && $this->emailEventEnabled($event) && !$this->alreadyLogged($hash, self::CHANNEL_EMAIL)) {
            try {
                $ok = $this->sendEmail($template, $clientId, $vars);
                $this->log($clientId, $event, self::CHANNEL_EMAIL, $relatedId, $hash);
                $this->audit->record(
                    $ok ? AuditEvents::NOTIFICATION_EMAIL_SENT : AuditEvents::NOTIFICATION_EMAIL_FAILED,
                    [
                        'severity'  => $ok ? 'info' : 'warning',
                        'client_id' => $clientId,
                        'event'     => $event,
                        'template'  => $template,
                    ]
                );
            } catch (\Throwable $e) {
                $this->audit->record(AuditEvents::NOTIFICATION_EMAIL_FAILED, [
                    'severity'  => 'error',
                    'client_id' => $clientId,
                    'event'     => $event,
                    'template'  => $template,
                    'error'     => substr($e->getMessage(), 0, 200),
                ]);
            }
        }

        if ($this->smsEnabled() && $this->smsEventEnabled($event) && !$this->alreadyLogged($hash, self::CHANNEL_SMS)) {
            $phone = isset($client->phonenumber) ? trim((string) $client->phonenumber) : '';
            if ($phone !== '') {
                // Render the admin's editable template (falling back to the
                // built-in localized text). Done here so {client_first_name}
                // / {client_last_name} injected above are available.
                $smsMessage = $this->renderSms($smsTemplateKey, $vars, $smsFallback);
                try {
                    $ok = $this->sms->send($phone, $smsMessage);
                    $this->log($clientId, $event, self::CHANNEL_SMS, $relatedId, $hash);
                    $this->audit->record(
                        $ok ? AuditEvents::NOTIFICATION_SMS_SENT : AuditEvents::NOTIFICATION_SMS_FAILED,
                        [
                            'severity'  => $ok ? 'info' : 'warning',
                            'client_id' => $clientId,
                            'event'     => $event,
                            'driver'    => $this->sms->name(),
                        ]
                    );
                } catch (\Throwable $e) {
                    $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                        'severity'  => 'error',
                        'client_id' => $clientId,
                        'event'     => $event,
                        'driver'    => $this->sms->name(),
                        'error'     => substr($e->getMessage(), 0, 200),
                    ]);
                }
            }
        }
    }

    private function sendEmail($templateName, $clientId, array $vars)
    {
        if (!function_exists('localAPI')) {
            // localAPI absence is a static environment fact, not a
            // per-call event worth logging.
            return false;
        }

        $command = 'SendEmail';
        $data = [
            'messagename' => $templateName,
            'id'          => (int) $clientId,
            'customvars'  => base64_encode(serialize($vars)),
        ];

        $result = localAPI($command, $data);
        return isset($result['result']) && $result['result'] === 'success';
    }

    // ─── Logging / dedup ────────────────────────────────────────────────

    private function alreadyLogged($hash, $channel)
    {
        if (!$hash) {
            return false;
        }
        try {
            return Capsule::table(self::TABLE)
                ->where('payload_hash', $hash)
                ->where('channel', $channel)
                ->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function log($clientId, $event, $channel, $relatedId, $hash)
    {
        try {
            Capsule::table(self::TABLE)->insert([
                'client_id'    => (int) $clientId,
                'event_type'   => $event,
                'channel'      => $channel,
                'related_id'   => $relatedId !== null ? (int) $relatedId : null,
                'sent_at'      => date('Y-m-d H:i:s'),
                'payload_hash' => $hash,
            ]);
        } catch (\Throwable $e) {
            // Likely a UNIQUE collision — duplicate send race. Ignore.
        }
    }

    private function hash(...$parts)
    {
        $serialized = implode('|', array_map('strval', $parts));
        return sha1($serialized);
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    private function loadClient($clientId)
    {
        try {
            return Capsule::table('tblclients')
                ->where('id', (int) $clientId)
                ->first(['id', 'firstname', 'lastname', 'email', 'phonenumber', 'language', 'status']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function langFor($client)
    {
        $lang = isset($client->language) ? (string) $client->language : '';
        return $lang !== '' ? new Lang('client', $lang) : new Lang('client');
    }

    private function emailEnabled()
    {
        return $this->config->getBool(ConfigKeys::NOTIFY_EMAIL_ENABLED, true);
    }

    private function smsEnabled()
    {
        return $this->config->getBool(ConfigKeys::NOTIFY_SMS_ENABLED, false);
    }

    /**
     * Per-event EMAIL toggle. Each event has its own
     * ConfigKeys::NOTIFY_EVENT_* boolean (the email column of the
     * notification matrix). Unknown events are never suppressed.
     */
    private function emailEventEnabled($event)
    {
        $map = [
            self::EVENT_TIER_PROMOTED        => ConfigKeys::NOTIFY_EVENT_TIER_PROMOTED,
            self::EVENT_DOWNGRADE_WARNING    => ConfigKeys::NOTIFY_EVENT_DOWNGRADE_WARNING,
            self::EVENT_EXPIRING_SOON        => ConfigKeys::NOTIFY_EVENT_EXPIRING_SOON,
            self::EVENT_DISCOUNT_CODE_ISSUED => ConfigKeys::NOTIFY_EVENT_DISCOUNT_CODE_ISSUED,
        ];
        if (!isset($map[$event])) {
            return true;
        }
        return $this->config->getBool($map[$event], true);
    }

    /**
     * Per-event SMS toggle (the SMS column of the notification matrix).
     * Independent of the email column so an event can go to email only,
     * SMS only, both, or neither. Default '0' — SMS is opt-in per event.
     */
    private function smsEventEnabled($event)
    {
        $map = [
            self::EVENT_TIER_PROMOTED        => ConfigKeys::NOTIFY_SMS_EVENT_TIER_PROMOTED,
            self::EVENT_DOWNGRADE_WARNING    => ConfigKeys::NOTIFY_SMS_EVENT_DOWNGRADE_WARNING,
            self::EVENT_EXPIRING_SOON        => ConfigKeys::NOTIFY_SMS_EVENT_EXPIRING_SOON,
            self::EVENT_DISCOUNT_CODE_ISSUED => ConfigKeys::NOTIFY_SMS_EVENT_DISCOUNT_CODE_ISSUED,
        ];
        if (!isset($map[$event])) {
            return true;
        }
        return $this->config->getBool($map[$event], false);
    }

    /**
     * Render an editable SMS template. When the admin has supplied custom
     * text for the event, substitute {placeholder} tokens from $vars (the
     * same variables the email template receives). When the template is
     * empty, return the built-in localized fallback unchanged so existing
     * installs keep their current per-language wording.
     */
    private function renderSms($templateKey, array $vars, $fallback)
    {
        $tpl = trim((string) $this->config->getString($templateKey, ''));
        if ($tpl === '') {
            // No stored override → use the seeded default template text
            // (the same Persian default shown pre-filled in the admin UI).
            $tplDefaults = ConfigKeys::smsTemplateDefaults();
            if (isset($tplDefaults[$templateKey]) && trim((string) $tplDefaults[$templateKey]) !== '') {
                $tpl = (string) $tplDefaults[$templateKey];
            }
        }
        if ($tpl === '') {
            // Last-resort safety net (should not happen) — the built-in
            // localized lang string for the event.
            return $fallback;
        }
        $replacements = [];
        foreach ($vars as $k => $v) {
            $replacements['{' . $k . '}'] = (string) $v;
        }
        return strtr($tpl, $replacements);
    }

    private function loyaltyUrl()
    {
        // Best-effort absolute URL for the loyalty transactions page.
        if (defined('WHMCS_URL') && WHMCS_URL) {
            return rtrim(WHMCS_URL, '/') . '/index.php?m=loyaltySystem&action=transactions';
        }
        return 'index.php?m=loyaltySystem&action=transactions';
    }
}
