<?php

namespace LoyaltySystem\Cron;

/**
 * Contract for a scheduled job.
 *
 *   name()           — unique snake-case id used as the cron_runs.job_name
 *                      and for "force run by name" lookups in the admin UI.
 *   intervalHours()  — minimum gap between successful runs. CronScheduler
 *                      consults this against the latest successful row in
 *                      mod_loyalty_cron_runs to decide whether the job is due.
 *   execute()        — does the work. Returns an associative stats array
 *                      that's recorded in cron_runs.affected_count and
 *                      shown back to the admin.
 */
interface CronJob
{
    public function name();

    public function intervalHours();

    public function execute();
}
