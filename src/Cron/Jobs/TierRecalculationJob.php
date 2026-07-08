<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Services\TierEngine;

class TierRecalculationJob implements CronJob
{
    const BATCH_SIZE = 500;

    /** @var TierEngine */
    private $engine;
    /** @var ConfigRepository */
    private $config;
    /** @var callable|null Live-progress reporter injected by CronScheduler. */
    private $progressReporter = null;

    public function __construct(TierEngine $engine, ConfigRepository $config)
    {
        $this->engine = $engine;
        $this->config = $config;
    }

    /**
     * Optional progress hook (detected by CronScheduler via method_exists,
     * mirroring executeForced()/hasWork()/anchorTime() — the CronJob
     * interface stays frozen). The callback signature is
     * function(int $processed, ?int $total): void and is forwarded to the
     * engine's batch loops so each processed chunk publishes live progress.
     */
    public function setProgressReporter(callable $reporter)
    {
        $this->progressReporter = $reporter;
    }

    public function name()
    {
        return 'tier_recalculation';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::TIER_RECHECK_HOURS, 24));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = run on the relative
     * interval above; a time switches to a fixed wall-clock schedule.
     * Read by CronScheduler via method_exists — the CronJob interface
     * stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::TIER_RECHECK_ANCHOR, '');
    }

    public function execute()
    {
        return $this->engine->recalcDueClients(self::BATCH_SIZE, $this->progressReporter);
    }

    /**
     * Phase 9.5 — Admin "Force Run" path. Bypasses next_evaluation_at and
     * sweeps EVERY active client who currently holds a tier so newly-edited
     * thresholds take effect on demand, not on the next scheduled tick.
     * Invoked opportunistically by CronScheduler::runJob() if present.
     */
    public function executeForced()
    {
        // Phase 9.6: sweep tblclients (authoritative source), not just the
        // already-assigned subset. Missing-but-active clients get a base
        // tier, ghost rows for closed accounts are pruned.
        return $this->engine->recalcAllActiveClients(null, $this->progressReporter);
    }
}
