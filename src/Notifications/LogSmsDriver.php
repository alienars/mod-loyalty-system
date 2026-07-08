<?php

namespace LoyaltySystem\Notifications;

use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;

/**
 * Out-of-the-box SMS driver. Doesn't actually send anything — writes
 * to the module log file so admins can verify the wiring is working
 * before they configure a real gateway.
 *
 * Used by NotificationService whenever:
 *   - notify_sms_enabled is off, OR
 *   - sms_endpoint_url is empty
 */
class LogSmsDriver implements SmsDriverInterface
{
    /** @var AuditLogger */
    private $audit;

    public function __construct(AuditLogger $audit)
    {
        $this->audit = $audit;
    }

    public function send($recipient, $message)
    {
        // Phase 11.3 — Log driver: record as a successful "sent" event
        // tagged with gateway='log' so the admin UI can clearly tell
        // these apart from real outbound SMS.
        $this->audit->record(AuditEvents::NOTIFICATION_SMS_SENT, [
            'gateway' => 'log',
            'to'      => (string) $recipient,
            'preview' => mb_substr((string) $message, 0, 80),
        ]);
        return true;
    }

    public function name()
    {
        return 'log';
    }
}
