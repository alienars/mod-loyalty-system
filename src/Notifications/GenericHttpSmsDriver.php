<?php

namespace LoyaltySystem\Notifications;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Production SMS driver — POST/GET to a configurable HTTP endpoint
 * using the settings on the SMS Gateway tab:
 *
 *   sms_endpoint_url, sms_http_method, sms_payload_template,
 *   sms_headers (JSON), sms_sender_id, sms_success_response_contains
 *
 * Placeholders in payload template: {recipient} {message} {sender}
 *
 * Concrete implementations for specific providers (Twilio, Kavenegar,
 * Melipayamak, etc.) just implement SmsDriverInterface with their
 * provider-specific HTTP shape and the container swaps them in.
 */
class GenericHttpSmsDriver implements SmsDriverInterface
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
        $url = trim((string) $this->config->getString(ConfigKeys::SMS_ENDPOINT_URL));
        if ($url === '') {
            // Missing endpoint is a config error — surface as one row,
            // not one per dispatch attempt. NotificationService logs
            // the per-recipient failure separately.
            return false;
        }

        $method = strtoupper((string) $this->config->getString(ConfigKeys::SMS_HTTP_METHOD, 'POST'));
        $payloadTpl = (string) $this->config->getString(ConfigKeys::SMS_PAYLOAD_TEMPLATE);
        $headersJson = $this->config->getJson(ConfigKeys::SMS_HEADERS, []);
        $sender = (string) $this->config->getString(ConfigKeys::SMS_SENDER_ID);
        $successContains = (string) $this->config->getString(ConfigKeys::SMS_SUCCESS_RESPONSE_CONTAINS);

        $payload = str_replace(
            ['{recipient}', '{message}', '{sender}'],
            [(string) $recipient, (string) $message, $sender],
            $payloadTpl
        );

        $headers = [];
        if (is_array($headersJson)) {
            foreach ($headersJson as $name => $val) {
                $headers[] = $name . ': ' . $val;
            }
        }

        $ch = curl_init();
        if ($ch === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'http',
                'reason'   => 'curl_init_failed',
            ]);
            return false;
        }

        if ($method === 'GET') {
            $separator = (strpos($url, '?') === false) ? '?' : '&';
            curl_setopt($ch, CURLOPT_URL, $url . $separator . $payload);
        } else {
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'http',
                'reason'   => 'curl_error',
                'error'    => substr((string) $err, 0, 200),
                'status'   => $status,
            ]);
            return false;
        }

        $ok = ($status >= 200 && $status < 300);
        if ($ok && $successContains !== '') {
            $ok = (strpos((string) $response, $successContains) !== false);
        }
        // Per-dispatch outcome is recorded by NotificationService at
        // the call-site; this driver only logs transport-level errors
        // above so we don't double-write per send.
        return $ok;
    }

    public function name()
    {
        return 'http';
    }
}
