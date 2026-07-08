<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Services\TierEngine;

/**
 * Flags clients who will lose their current tier within the configured
 * warning window. Phase 8 will read mod_loyalty_client_tiers.downgrade_warning_sent_at
 * and dispatch the actual email/SMS — this job is the detection half.
 */
class DowngradeWarningJob implements CronJob
{
    const BATCH_SIZE = 500;
    const COOLDOWN_DAYS = 7;

    /** @var TierEngine */
    private $engine;
    /** @var ConfigRepository */
    private $config;

    public function __construct(TierEngine $engine, ConfigRepository $config)
    {
        $this->engine = $engine;
        $this->config = $config;
    }

    public function name()
    {
        return 'downgrade_warning';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::DOWNGRADE_WARNING_HOURS, 24));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = relative interval above;
     * a time switches to a fixed wall-clock schedule. Read by CronScheduler
     * via method_exists — the CronJob interface stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::DOWNGRADE_WARNING_ANCHOR, '');
    }

    public function execute()
    {
        return $this->engine->flagDueWarnings(self::BATCH_SIZE, self::COOLDOWN_DAYS);
    }
}
