<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Repositories\TransactionRepository;
use LoyaltySystem\Services\NotificationService;
use LoyaltySystem\Services\RolloutGate;

/**
 * Warns clients about loyalty buckets that will expire within the
 * configured warning window (default 7 days).
 *
 * One notification per bucket — dedup is handled by
 * NotificationService via mod_loyalty_notifications_log.payload_hash.
 *
 * Runs every 24h.
 */
class ExpiringSoonNotificationJob implements CronJob
{
    const BATCH_SIZE = 500;

    /** @var TransactionRepository */
    private $tx;
    /** @var NotificationService */
    private $notifications;
    /** @var ConfigRepository */
    private $config;
    /** @var RolloutGate */
    private $gate;

    public function __construct(
        TransactionRepository $tx,
        NotificationService $notifications,
        ConfigRepository $config,
        RolloutGate $gate
    ) {
        $this->tx = $tx;
        $this->notifications = $notifications;
        $this->config = $config;
        $this->gate = $gate;
    }

    public function name()
    {
        return 'expiring_soon_notification';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::EXPIRING_SOON_NOTIFICATION_HOURS, 24));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = relative interval above;
     * a time switches to a fixed wall-clock schedule. Read by CronScheduler
     * via method_exists — the CronJob interface stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::EXPIRING_SOON_NOTIFICATION_ANCHOR, '');
    }

    public function execute()
    {
        $daysAhead = max(1, (int) $this->config->getInt(ConfigKeys::EXPIRING_SOON_WARNING_DAYS, 7));

        $examined = 0;
        $notified = 0;
        $errors = 0;
        $skippedRollout = 0;

        // Loop until the repository returns fewer rows than the batch size,
        // ensuring we never silently skip expiring buckets beyond the first 500.
        // bucketsExpiringSoon() orders by expires_at ASC; successfully notified
        // buckets are marked via NotificationService's payload_hash dedup so
        // they won't re-appear in subsequent batches of the same run.
        do {
            $buckets = $this->tx->bucketsExpiringSoon($daysAhead, self::BATCH_SIZE);
            if (empty($buckets)) {
                break;
            }

            foreach ($buckets as $bucket) {
                // Phase 11.2 — Skip out-of-scope clients. An expiring-soon
                // email is a real customer-visible side effect; firing it
                // for a client who can't see the loyalty UI would be
                // confusing ("you have credit expiring? what credit?").
                if (!$this->gate->isEnabledForClient((int) $bucket->client_id)) {
                    $skippedRollout++;
                    continue;
                }
                try {
                    $this->notifications->expiringSoon((int) $bucket->client_id, $bucket);
                    $notified++;
                } catch (\Throwable $_) {
                    $errors++;
                }
                $examined++;
            }

        } while (count($buckets) === self::BATCH_SIZE);

        return [
            'examined'        => $examined,
            'notified'        => $notified,
            'errors'          => $errors,
            'skipped_rollout' => $skippedRollout,
        ];
    }
}
