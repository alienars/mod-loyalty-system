<?php

namespace LoyaltySystem\Notifications;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Phase 9.16 — Universal HTTP-GET SMS driver with dynamic auth placeholders.
 *
 * Many local SMS providers (especially in Iran, Turkey, MENA) expose a
 * trivially-simple URL-template API:
 *
 *   https://api.provider.com/send?user={username}&pass={password}
 *                                &sender={sender}&to={phone}&text={message}
 *
 *   https://sms.example.com/api?apikey={apikey}&to={phone}&msg={message}
 *
 * Rather than baking secrets into the URL (admin-unfriendly + log-leak
 * risk), this driver:
 *
 *   1. Reads each secret from its own dedicated config field
 *      (username / password / api key / sender id).
 *   2. Substitutes EVERY placeholder in the admin-supplied URL template
 *      with the URL-encoded credential value.
 *   3. Fires a single GET via cURL with sane defaults (SSL verify on,
 *      short connect timeout, slightly longer response timeout).
 *
 * Recognised placeholders (case-sensitive, all URL-encoded on substitution):
 *   {username}  ← ConfigKeys::SMS_URL_USERNAME
 *   {password}  ← ConfigKeys::SMS_URL_PASSWORD
 *   {apikey}    ← ConfigKeys::SMS_URL_APIKEY
 *   {sender}    ← ConfigKeys::SMS_SENDER_ID         (shared with HTTP driver)
 *   {phone}     ← runtime recipient
 *   {recipient} ← alias for {phone}
 *   {message}   ← runtime message text
 *   {text}      ← alias for {message}
 *
 * Unknown placeholders are left untouched (so admins can spot typos)
 * but no warning is raised — the GET still runs.
 */
class GenericUrlSmsDriver implements SmsDriverInterface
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
        $template = trim((string) $this->config->getString(ConfigKeys::SMS_URL_TEMPLATE, ''));
        if ($template === '') {
            // Misconfiguration: NotificationService records the
            // dispatch failure at the call site; no row needed here.
            return false;
        }

        // Resolve placeholder values. Each is URL-encoded BEFORE
        // substitution so special characters in passwords, sender IDs,
        // or message bodies (e.g. & or =) cannot break the query string.
        $vars = [
            '{username}'  => rawurlencode((string) $this->config->getString(ConfigKeys::SMS_URL_USERNAME, '')),
            '{password}'  => rawurlencode((string) $this->config->getString(ConfigKeys::SMS_URL_PASSWORD, '')),
            '{apikey}'    => rawurlencode((string) $this->config->getString(ConfigKeys::SMS_URL_APIKEY, '')),
            '{sender}'    => rawurlencode((string) $this->config->getString(ConfigKeys::SMS_SENDER_ID, '')),
            '{phone}'     => rawurlencode((string) $recipient),
            '{recipient}' => rawurlencode((string) $recipient),
            '{message}'   => rawurlencode((string) $message),
            '{text}'      => rawurlencode((string) $message),
        ];
        $url = strtr($template, $vars);

        // Sanity check — refuse to hit malformed URLs.
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity'         => 'error',
                'driver'           => 'url',
                'reason'           => 'invalid_url_template',
                'template_preview' => mb_substr($template, 0, 80),
            ]);
            return false;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'url',
                'reason'   => 'curl_init_failed',
            ]);
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 2,
            CURLOPT_USERAGENT      => 'LoyaltySystem/1.0 SMS',
        ]);

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $this->audit->record(AuditEvents::NOTIFICATION_SMS_FAILED, [
                'severity' => 'error',
                'driver'   => 'url',
                'reason'   => 'curl_error',
                'error'    => substr((string) $err, 0, 200),
                'status'   => $status,
            ]);
            return false;
        }

        $ok = ($status >= 200 && $status < 300);
        $successContains = (string) $this->config->getString(ConfigKeys::SMS_SUCCESS_RESPONSE_CONTAINS, '');
        if ($ok && $successContains !== '') {
            $ok = (strpos((string) $response, $successContains) !== false);
        }
        // Per-dispatch outcome logged by NotificationService at call
        // site; this driver only adds transport-level failures above.
        return $ok;
    }

    public function name()
    {
        return 'url';
    }
}
