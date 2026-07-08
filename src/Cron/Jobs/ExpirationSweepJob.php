<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Services\ExpirationService;

class ExpirationSweepJob implements CronJob
{
    const BATCH_SIZE = 500;

    /** @var ExpirationService */
    private $expiration;
    /** @var ConfigRepository */
    private $config;

    public function __construct(ExpirationService $expiration, ConfigRepository $config)
    {
        $this->expiration = $expiration;
        $this->config = $config;
    }

    public function name()
    {
        return 'expiration_sweep';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::EXPIRATION_SWEEP_HOURS, 6));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = relative interval above;
     * a time switches to a fixed wall-clock schedule. Read by CronScheduler
     * via method_exists — the CronJob interface stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::EXPIRATION_SWEEP_ANCHOR, '');
    }

    public function execute()
    {
        $expired = $this->expiration->sweep(self::BATCH_SIZE);
        return ['expired' => $expired];
    }
}
