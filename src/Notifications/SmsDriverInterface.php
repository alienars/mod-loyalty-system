<?php

namespace LoyaltySystem\Notifications;

/**
 * Contract for SMS dispatch.
 *
 * The container injects whichever implementation is configured:
 *   - LogSmsDriver           (default — writes to log; safe out-of-box)
 *   - GenericHttpSmsDriver   (when notify_sms_enabled=1 AND sms_endpoint_url is set)
 *
 * Future drivers (Twilio, Iranian gateways, etc.) implement this same
 * interface and swap in via a single container binding edit — the rest
 * of the module never changes.
 */
interface SmsDriverInterface
{
    /**
     * @return bool true if the gateway acknowledged delivery, false otherwise.
     */
    public function send($recipient, $message);

    /** Short driver identifier used in logs. */
    public function name();
}
