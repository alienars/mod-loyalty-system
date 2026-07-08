<?php

namespace LoyaltySystem\Cron\Jobs;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Cron\CronJob;
use LoyaltySystem\Repositories\DiscountCodeRepository;
use WHMCS\Database\Capsule;

/**
 * Sweeps discount codes:
 *   - Active codes past their valid_until → status='expired'
 *   - Active codes whose tblpromotions.uses > 0 → status='used', used_at=NOW()
 *
 * Runs daily by default. Idempotent.
 */
class DiscountCodeCleanupJob implements CronJob
{
    const BATCH_SIZE = 500;

    /** @var DiscountCodeRepository */
    private $codes;
    /** @var ConfigRepository */
    private $config;

    public function __construct(DiscountCodeRepository $codes, ConfigRepository $config)
    {
        $this->codes = $codes;
        $this->config = $config;
    }

    public function name()
    {
        return 'discount_code_cleanup';
    }

    public function intervalHours()
    {
        return max(1, $this->config->getInt(ConfigKeys::DISCOUNT_CODE_CLEANUP_HOURS, 24));
    }

    /**
     * Optional schedule anchor ("HH:MM"). Empty = relative interval above;
     * a time switches to a fixed wall-clock schedule. Read by CronScheduler
     * via method_exists — the CronJob interface stays frozen.
     */
    public function anchorTime()
    {
        return $this->config->getString(ConfigKeys::DISCOUNT_CODE_CLEANUP_ANCHOR, '');
    }

    public function execute()
    {
        $expired = $this->markExpired();
        $used = $this->markUsed();
        return ['expired' => $expired, 'used' => $used];
    }

    private function markExpired()
    {
        $count = 0;
        do {
            $batch = $this->codes->findActiveExpired(self::BATCH_SIZE);
            if (empty($batch)) {
                break;
            }
            $ids = array_map(function ($r) { return (int) $r->id; }, $batch);
            Capsule::table(DiscountCodeRepository::TABLE)
                ->whereIn('id', $ids)
                ->update(['status' => DiscountCodeRepository::STATUS_EXPIRED]);
            $count += count($ids);
        } while (count($batch) === self::BATCH_SIZE);

        return $count;
    }

    private function markUsed()
    {
        $count = 0;
        $now = date('Y-m-d H:i:s');
        do {
            $batch = $this->codes->findActiveUsed(self::BATCH_SIZE);
            if (empty($batch)) {
                break;
            }
            $ids = array_map(function ($r) { return (int) $r->id; }, $batch);
            Capsule::table(DiscountCodeRepository::TABLE)
                ->whereIn('id', $ids)
                ->update([
                    'status'  => DiscountCodeRepository::STATUS_USED,
                    'used_at' => $now,
                ]);
            $count += count($ids);
        } while (count($batch) === self::BATCH_SIZE);

        return $count;
    }
}
