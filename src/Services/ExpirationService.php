<?php

namespace LoyaltySystem\Services;

/**
 * Thin facade around CreditEngine::expireDue for the Phase 5 cron job.
 * Kept as its own class so the cron scheduler can DI it without
 * pulling the full CreditEngine surface area.
 */
class ExpirationService
{
    /** @var CreditEngine */
    private $engine;

    public function __construct(CreditEngine $engine)
    {
        $this->engine = $engine;
    }

    public function sweep($batchSize = 500)
    {
        return $this->engine->expireDue($batchSize);
    }
}
