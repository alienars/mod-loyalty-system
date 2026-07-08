<?php

namespace LoyaltySystem\Notifications;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Dedicated driver for the `send-post.php` SMS service, free-text mode.
 *
 * The service contract (per its guide):
 *   - POST only (GET → 405)
 *   - body: application/x-www-form-urlencoded, UTF-8
 *   - APIPass  : auth token (kept server-side, never in a URL/log)
 *   - reciver  : recipient mobile number (e.g. 09120000000)
 *   - text     : message text (normal / free-text mode)
 *
 * Loyalty notifications are dynamic per-client messages, so we always use
 * the free-text route. The service's OTP/template and predefined-`action`
 * routes are for other (HR) systems and are intentionally not used here.
 *
 * Selected by the container only when SMS_SENDPOST_URL is configured;
 * otherwise the existing generic URL/HTTP drivers remain in effect.
 */
class SendPostSmsDriver implements SmsDriverInterface
{
    /** @var ConfigRepository */
    private $config;
    /** @var AuditLogger */
    private $audit;

    public function __construct(ConfigRepository $config, AuditLogger $audit)
    {
        $this->config = $config;
        $this->audit = $audit;
    }

    public function send($recipient, $message)
    {
        $url = trim((string) $this->config->getString(ConfigKeys::SMS_SENDPOST_URL, ''));
        $apiPass = (string) $this->config->getString(ConfigKeys::SMS_SENDPOST_APIPASS, '');
        if ($url === '') {
            // Missing endpoint is a config error — the per-recipient failure
            // is recorded by NotificationService at the call site.
            return false;
        }

        // Build a proper application/x-www-form-urlencoded body. http_build_query
        // URL-encodes every value, so spaces and Persian text survive intact.
        $body = http_build_query([
            'APIPass' => $apiPass,
            'reciver' => (string) $recipient,
            'text'    => (string) $message,
        ]);

        $ch = curl_init();
        if ($ch === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'sendpost',
                'reason'   => 'curl_init_failed',
            ]);
            return false;
        }

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded; charset=UTF-8',
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 2);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            // Never log the resolved body/token — only the transport error.
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'sendpost',
                'reason'   => 'curl_error',
                'error'    => substr((string) $err, 0, 200),
                'status'   => $status,
            ]);
            return false;
        }

        // The service returns 200 on accepted requests; 4xx/5xx signal
        // rejection (400 bad params, 401 bad token, 405 wrong method,
        // 502 gateway error). The per-dispatch outcome is recorded by
        // NotificationService at the call site.
        return ($status >= 200 && $status < 300);
    }

    public function name()
    {
        return 'sendpost';
    }
}
