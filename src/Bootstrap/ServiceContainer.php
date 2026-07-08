<?php

namespace LoyaltySystem\Bootstrap;

use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Http\Admin\AdminRouter;
use LoyaltySystem\Http\Admin\Controllers\DashboardController;
use LoyaltySystem\Http\Admin\Controllers\DiscountCodesController;
use LoyaltySystem\Http\Admin\Controllers\ManageCreditController;
use LoyaltySystem\Http\Admin\Controllers\ProductGroupsController;
use LoyaltySystem\Http\Admin\Controllers\ReportsController;
use LoyaltySystem\Http\Admin\Controllers\SettingsController;
use LoyaltySystem\Http\Admin\Controllers\TiersController;
use LoyaltySystem\Cron\CronScheduler;
use LoyaltySystem\Cron\Jobs\DiscountCodeCleanupJob;
use LoyaltySystem\Cron\Jobs\DowngradeWarningJob;
use LoyaltySystem\Cron\Jobs\ExpirationSweepJob;
use LoyaltySystem\Cron\Jobs\ExpiringSoonNotificationJob;
use LoyaltySystem\Cron\Jobs\TierRecalculationJob;
use LoyaltySystem\Hooks\ClientAreaHomepageHook;
use LoyaltySystem\Hooks\ClientAreaViewInvoiceHook;
use LoyaltySystem\Hooks\InvoicePaidHook;
use LoyaltySystem\Hooks\ShoppingCartValidatePromotionHook;
use LoyaltySystem\Notifications\GenericHttpSmsDriver;
use LoyaltySystem\Notifications\GenericUrlSmsDriver;
use LoyaltySystem\Notifications\LogSmsDriver;
use LoyaltySystem\Notifications\SendPostSmsDriver;
use LoyaltySystem\Notifications\SmsDriverInterface;
use LoyaltySystem\Http\Client\ClientRouter;
use LoyaltySystem\Http\Client\Controllers\DashboardController as ClientDashboardController;
use LoyaltySystem\Http\Client\Controllers\InvoiceApplyController;
use LoyaltySystem\Repositories\ConsumptionRepository;
use LoyaltySystem\Repositories\DiscountCodeRepository;
use LoyaltySystem\Repositories\EarnRateMatrixRepository;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Repositories\InvoiceUsageRepository;
use LoyaltySystem\Repositories\ProductGroupItemRepository;
use LoyaltySystem\Repositories\ProductGroupRepository;
use LoyaltySystem\Repositories\AuditLogRepository;
use LoyaltySystem\Repositories\ExportJobRepository;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Repositories\TransactionRepository;
use LoyaltySystem\Reports\StatisticsService;
use LoyaltySystem\Services\AuditLogger;
use LoyaltySystem\Services\ClientLookupService;
use LoyaltySystem\Services\CreditEngine;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Services\DiscountCodeIssuer;
use LoyaltySystem\Services\ExpirationService;
use LoyaltySystem\Services\InvoiceApplicator;
use LoyaltySystem\Services\NotificationService;
use LoyaltySystem\Services\ProductGroupService;
use LoyaltySystem\Services\RolloutGate;
use LoyaltySystem\Services\RoundingService;
use LoyaltySystem\Services\TierEngine;
use LoyaltySystem\Services\TierService;
use LoyaltySystem\Cron\Jobs\AuditLogPruneJob;
use LoyaltySystem\Cron\Jobs\MarketingExportJob;
use LoyaltySystem\Http\Admin\Controllers\AuditLogController;
use LoyaltySystem\Http\Admin\Controllers\ClientCreditPopupController;
use LoyaltySystem\Http\Admin\Controllers\MarketingController;
use LoyaltySystem\Http\Admin\Controllers\RbacController;
use LoyaltySystem\Marketing\ExportStreamer;
use LoyaltySystem\Marketing\SegmentationCompiler;
use LoyaltySystem\Marketing\SegmentationEngine;
use LoyaltySystem\Rbac\PermissionService;
use LoyaltySystem\Rbac\RbacRepository;
use LoyaltySystem\Config\ConfigKeys;

/**
 * Lightweight dependency-injection container.
 *
 * Two scopes:
 *   - bind()      → factory called every resolve()
 *   - singleton() → factory called once, instance cached
 *
 * Auto-resolves classes with zero required constructor parameters.
 */
class ServiceContainer
{
    /** @var self|null */
    private static $instance;

    /** @var array<string, callable> */
    private $bindings = [];
    /** @var array<string, callable> */
    private $singletons = [];
    /** @var array<string, mixed> */
    private $instances = [];

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->bootstrapDefaults();
        }
        return self::$instance;
    }

    public static function resolve($abstract)
    {
        return self::instance()->get($abstract);
    }

    public function bind($abstract, callable $factory)
    {
        $this->bindings[$abstract] = $factory;
        unset($this->instances[$abstract]);
        return $this;
    }

    public function singleton($abstract, callable $factory)
    {
        $this->singletons[$abstract] = $factory;
        unset($this->instances[$abstract]);
        return $this;
    }

    public function instanceOf($abstract, $instance)
    {
        $this->instances[$abstract] = $instance;
        return $this;
    }

    public function get($abstract)
    {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        if (isset($this->singletons[$abstract])) {
            $this->instances[$abstract] = ($this->singletons[$abstract])($this);
            return $this->instances[$abstract];
        }

        if (isset($this->bindings[$abstract])) {
            return ($this->bindings[$abstract])($this);
        }

        if (class_exists($abstract)) {
            $reflection = new \ReflectionClass($abstract);
            $constructor = $reflection->getConstructor();
            if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
                return new $abstract();
            }
        }

        throw new \RuntimeException("ServiceContainer cannot resolve: {$abstract}");
    }

    /**
     * Default service bindings.
     */
    private function bootstrapDefaults()
    {
        $moduleRoot = realpath(__DIR__ . '/../..');

        // ─── Infrastructure ─────────────────────────────────────────────
        $this->singleton(ConfigRepository::class, function () {
            return new ConfigRepository();
        });

        // ─── Phase 11.3 — Audit logging (replaces deprecated Logger) ─────
        // Singleton so the per-request master-switch memoization is
        // shared across all callers.
        $this->singleton(AuditLogger::class, function ($c) {
            return new AuditLogger($c->get(ConfigRepository::class));
        });
        $this->singleton(AuditLogRepository::class, function () {
            return new AuditLogRepository();
        });

        // ─── Phase 11.2 — Rollout Gatekeeper ─────────────────────────────
        // Singleton on purpose: every gate call in the same request
        // shares the per-request memoization caches.
        $this->singleton(RolloutGate::class, function ($c) {
            return new RolloutGate($c->get(ConfigRepository::class));
        });

        $this->singleton(Installer::class, function ($c) use ($moduleRoot) {
            return new Installer(
                $moduleRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations',
                $c->get(AuditLogger::class),
                $c->get(ConfigRepository::class)
            );
        });

        // ─── Repositories ───────────────────────────────────────────────
        $this->singleton(TierRepository::class, function () { return new TierRepository(); });
        $this->singleton(ProductGroupRepository::class, function () { return new ProductGroupRepository(); });
        $this->singleton(ProductGroupItemRepository::class, function () { return new ProductGroupItemRepository(); });
        $this->singleton(EarnRateMatrixRepository::class, function () { return new EarnRateMatrixRepository(); });
        $this->singleton(TransactionRepository::class, function () { return new TransactionRepository(); });
        $this->singleton(ConsumptionRepository::class, function () { return new ConsumptionRepository(); });
        $this->singleton(InvoiceUsageRepository::class, function () { return new InvoiceUsageRepository(); });
        $this->singleton(InvoiceRepository::class, function () { return new InvoiceRepository(); });
        $this->singleton(DiscountCodeRepository::class, function () { return new DiscountCodeRepository(); });

        // ─── Domain services ───────────────────────────────────────────
        $this->singleton(RoundingService::class, function () { return new RoundingService(); });

        $this->singleton(CurrencyService::class, function ($c) {
            return new CurrencyService($c->get(ConfigRepository::class));
        });

        $this->singleton(TierService::class, function ($c) {
            return new TierService(
                $c->get(TierRepository::class),
                $c->get(EarnRateMatrixRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(ProductGroupService::class, function ($c) {
            return new ProductGroupService(
                $c->get(ProductGroupRepository::class),
                $c->get(ProductGroupItemRepository::class),
                $c->get(EarnRateMatrixRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(CreditEngine::class, function ($c) {
            return new CreditEngine(
                $c->get(TransactionRepository::class),
                $c->get(ConsumptionRepository::class),
                $c->get(InvoiceUsageRepository::class),
                $c->get(ConfigRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(ExpirationService::class, function ($c) {
            return new ExpirationService($c->get(CreditEngine::class));
        });

        $this->singleton(ClientLookupService::class, function ($c) {
            return new ClientLookupService(
                $c->get(TransactionRepository::class),
                $c->get(CurrencyService::class),    // Phase 9.12 — live USD rate cross-check
                $c->get(RoundingService::class)
            );
        });

        // ─── Phase 9: Reports ──────────────────────────────────────────
        $this->singleton(StatisticsService::class, function () {
            return new StatisticsService();
        });

        // ─── Phase 8: SMS driver (smart selection) ────────────────────
        // GenericHttpSmsDriver only when SMS is enabled AND endpoint is set;
        // otherwise the safe LogSmsDriver — never throws, just logs.
        $this->singleton(SmsDriverInterface::class, function ($c) {
            $cfg = $c->get(ConfigRepository::class);
            $enabled = $cfg->getBool(ConfigKeys::NOTIFY_SMS_ENABLED, false);
            $url = trim((string) $cfg->getString(ConfigKeys::SMS_ENDPOINT_URL, ''));
            if ($enabled && $url !== '') {
                return new GenericHttpSmsDriver($cfg, $c->get(AuditLogger::class));
            }
            return new LogSmsDriver($c->get(AuditLogger::class));
        });

        $this->singleton(NotificationService::class, function ($c) {
            return new NotificationService(
                $c->get(ConfigRepository::class),
                $c->get(TierRepository::class),
                $c->get(InvoiceRepository::class),
                $c->get(SmsDriverInterface::class),
                $c->get(AuditLogger::class)
            );
        });

        // ─── SMS driver — priority order ──────────────────────────────
        //   0. SendPostSmsDriver    — when SMS_SENDPOST_URL is set
        //                             (dedicated send-post.php free-text)
        //   1. GenericUrlSmsDriver  — when SMS_URL_TEMPLATE is set
        //                             (admin-supplied placeholder URL)
        //   2. GenericHttpSmsDriver — when SMS_ENDPOINT_URL is set
        //                             (POST/GET with payload template)
        //   3. LogSmsDriver         — safe fallback (writes to log only)
        $this->singleton(SmsDriverInterface::class, function ($c) {
            /** @var ConfigRepository $config */
            $config = $c->get(ConfigRepository::class);
            if (!$config->getBool(ConfigKeys::NOTIFY_SMS_ENABLED, false)) {
                return new LogSmsDriver($c->get(AuditLogger::class));
            }
            $sendPostUrl = trim((string) $config->getString(ConfigKeys::SMS_SENDPOST_URL, ''));
            if ($sendPostUrl !== '') {
                return new SendPostSmsDriver($config, $c->get(AuditLogger::class));
            }
            $urlTpl = trim((string) $config->getString(ConfigKeys::SMS_URL_TEMPLATE, ''));
            if ($urlTpl !== '') {
                return new GenericUrlSmsDriver($config, $c->get(AuditLogger::class));
            }
            $endpoint = trim((string) $config->getString(ConfigKeys::SMS_ENDPOINT_URL, ''));
            if ($endpoint !== '') {
                return new GenericHttpSmsDriver($config, $c->get(AuditLogger::class));
            }
            return new LogSmsDriver($c->get(AuditLogger::class));
        });

        // ─── Phase 8: Notification dispatcher ──────────────────────────
        $this->singleton(NotificationService::class, function ($c) {
            return new NotificationService(
                $c->get(ConfigRepository::class),
                $c->get(TierRepository::class),
                $c->get(InvoiceRepository::class),
                $c->get(SmsDriverInterface::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(TierEngine::class, function ($c) {
            return new TierEngine(
                $c->get(TierRepository::class),
                $c->get(ConfigRepository::class),
                $c->get(CurrencyService::class),
                $c->get(RoundingService::class),
                $c->get(AuditLogger::class),
                $c->get(NotificationService::class),  // Phase 8
                $c->get(RolloutGate::class)           // Phase 11.2 — per-iteration rollout filter
            );
        });

        // ─── Cron jobs + scheduler ─────────────────────────────────────
        $this->singleton(TierRecalculationJob::class, function ($c) {
            return new TierRecalculationJob(
                $c->get(TierEngine::class),
                $c->get(ConfigRepository::class)
            );
        });

        $this->singleton(ExpirationSweepJob::class, function ($c) {
            return new ExpirationSweepJob(
                $c->get(ExpirationService::class),
                $c->get(ConfigRepository::class)
            );
        });

        $this->singleton(DowngradeWarningJob::class, function ($c) {
            return new DowngradeWarningJob(
                $c->get(TierEngine::class),
                $c->get(ConfigRepository::class)   // Phase 15 — configurable interval
            );
        });

        $this->singleton(DiscountCodeCleanupJob::class, function ($c) {
            return new DiscountCodeCleanupJob(
                $c->get(DiscountCodeRepository::class),
                $c->get(ConfigRepository::class)   // Phase 15 — configurable interval
            );
        });

        $this->singleton(ExpiringSoonNotificationJob::class, function ($c) {
            return new ExpiringSoonNotificationJob(
                $c->get(TransactionRepository::class),
                $c->get(NotificationService::class),
                $c->get(ConfigRepository::class),
                $c->get(RolloutGate::class)   // Phase 11.2 — skip out-of-scope clients
            );
        });

        // Phase 11.3 — Audit log retention prune job.
        $this->singleton(AuditLogPruneJob::class, function ($c) {
            return new AuditLogPruneJob(
                $c->get(ConfigRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        // ─── Phase 12 — Marketing segmentation & export engine ──────────
        $this->singleton(ExportJobRepository::class, function () {
            return new ExportJobRepository();
        });
        $this->singleton(SegmentationCompiler::class, function ($c) {
            return new SegmentationCompiler(
                $c->get(ConfigRepository::class),
                $c->get(RolloutGate::class)
            );
        });
        $this->singleton(SegmentationEngine::class, function ($c) {
            return new SegmentationEngine(
                $c->get(SegmentationCompiler::class)
            );
        });
        $this->singleton(ExportStreamer::class, function () {
            return new ExportStreamer();
        });
        $this->singleton(MarketingExportJob::class, function ($c) use ($moduleRoot) {
            return new MarketingExportJob(
                $c->get(ExportJobRepository::class),
                $c->get(SegmentationEngine::class),
                $c->get(ExportStreamer::class),
                $c->get(AuditLogger::class),
                $moduleRoot,
                $c->get(ConfigRepository::class)   // Phase 15 — configurable interval
            );
        });

        // ─── Phase 13 — RBAC ─────────────────────────────────────────────
        // Singletons so the per-request memoization caches in
        // PermissionService and RbacRepository are shared across every
        // call site (nav filter, controller trait, AdminRouter).
        $this->singleton(RbacRepository::class, function ($c) {
            return new RbacRepository(
                $c->get(ConfigRepository::class),
                $c->get(AuditLogger::class)
            );
        });
        $this->singleton(PermissionService::class, function ($c) {
            return new PermissionService($c->get(RbacRepository::class));
        });

        $this->singleton(CronScheduler::class, function ($c) {
            return new CronScheduler($c, $c->get(AuditLogger::class));
        });

        $this->singleton(InvoiceApplicator::class, function ($c) {
            return new InvoiceApplicator(
                $c->get(CreditEngine::class),
                $c->get(InvoiceRepository::class),
                $c->get(InvoiceUsageRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(DiscountCodeIssuer::class, function ($c) {
            return new DiscountCodeIssuer(
                $c->get(CreditEngine::class),
                $c->get(ConfigRepository::class),
                $c->get(DiscountCodeRepository::class),
                $c->get(AuditLogger::class),
                $c->get(NotificationService::class)   // Phase 8
            );
        });

        // ─── Hook handlers ─────────────────────────────────────────────
        $this->singleton(InvoicePaidHook::class, function ($c) {
            return new InvoicePaidHook(
                $c->get(CreditEngine::class),
                $c->get(InvoiceRepository::class),
                $c->get(\LoyaltySystem\Repositories\InvoiceUsageRepository::class),
                $c->get(\LoyaltySystem\Services\ProductGroupEarnRateService::class),
                $c->get(ConfigRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        // Phase 15 — InvoiceCancelledHook binding REMOVED (credit-restore
        // on invoice cancel/refund was removed; spent credit is permanent).

        // Phase 14 — Product-group earn rate resolver.
        $this->singleton(\LoyaltySystem\Services\ProductGroupEarnRateService::class, function ($c) {
            return new \LoyaltySystem\Services\ProductGroupEarnRateService(
                $c->get(AuditLogger::class)
            );
        });

        // Phase 10.8 — Mark loyalty discount codes as USED on InvoicePaid.
        $this->singleton(\LoyaltySystem\Hooks\LoyaltyCodeUsedHook::class, function ($c) {
            return new \LoyaltySystem\Hooks\LoyaltyCodeUsedHook(
                $c->get(\LoyaltySystem\Repositories\DiscountCodeRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        // Phase 10.1 — Navbar loyalty-balance injection hook.
        $this->singleton(\LoyaltySystem\Hooks\NavbarBalanceHook::class, function ($c) {
            return new \LoyaltySystem\Hooks\NavbarBalanceHook(
                $c->get(CreditEngine::class),
                $c->get(ConfigRepository::class)
            );
        });

        // Phase 9.13 — instant tier re-eval on every WHMCS credit change.
        $this->singleton(\LoyaltySystem\Hooks\TierEvaluationHook::class, function ($c) {
            return new \LoyaltySystem\Hooks\TierEvaluationHook(
                $c->get(TierEngine::class),
                $c->get(AuditLogger::class)
            );
        });

        $this->singleton(ClientAreaViewInvoiceHook::class, function ($c) {
            return new ClientAreaViewInvoiceHook(
                $c->get(CreditEngine::class),
                $c->get(InvoiceRepository::class),
                $c->get(InvoiceUsageRepository::class),
                $c->get(ConfigRepository::class) // Phase 10.8 — dynamic unit suffix in sidebar
            );
        });

        $this->singleton(ClientAreaHomepageHook::class, function ($c) {
            return new ClientAreaHomepageHook(
                $c->get(CreditEngine::class),
                $c->get(TierEngine::class),
                $c->get(TierRepository::class),
                $c->get(InvoiceRepository::class),
                $c->get(ConfigRepository::class) // Phase 9.11 — dynamic unit suffix
            );
        });

        // Phase 8: cart hook to enforce strict client-lock on loyalty codes.
        $this->singleton(ShoppingCartValidatePromotionHook::class, function ($c) {
            return new ShoppingCartValidatePromotionHook(
                $c->get(DiscountCodeRepository::class),
                $c->get(AuditLogger::class)
            );
        });

        // ─── Client-area routing ───────────────────────────────────────
        $this->singleton(ClientRouter::class, function ($c) {
            return new ClientRouter($c);
        });

        $this->bind(InvoiceApplyController::class, function ($c) {
            return new InvoiceApplyController(
                $c->get(InvoiceApplicator::class),
                $c->get(InvoiceRepository::class)
            );
        });

        // Phase 9.2: unified Loyalty Club dashboard
        // (Phase 9.3: legacy TransactionsController + DiscountCodeBuilderController
        //  bindings removed — both flows are now self-contained sections of
        //  the unified DashboardController below.)
        $this->bind(ClientDashboardController::class, function ($c) {
            return new ClientDashboardController(
                $c->get(CreditEngine::class),
                $c->get(DiscountCodeIssuer::class),
                $c->get(DiscountCodeRepository::class),
                $c->get(InvoiceRepository::class),
                $c->get(TierRepository::class),
                $c->get(TierEngine::class),
                $c->get(ConfigRepository::class),
                $c->get(AuditLogger::class) // Phase 9.4: raw-error logging for coupon catch
            );
        });

        // ─── HTTP layer ────────────────────────────────────────────────
        $this->singleton(AdminRouter::class, function ($c) {
            return new AdminRouter($c);
        });

        // Controllers that only need ConfigRepository
        $simpleControllers = [
            SettingsController::class,
        ];
        foreach ($simpleControllers as $class) {
            $this->bind($class, function ($c) use ($class) {
                return new $class($c->get(ConfigRepository::class));
            });
        }

        // Phase 11.3 — Audit log viewer (own dedicated admin page).
        $this->bind(AuditLogController::class, function ($c) {
            return new AuditLogController(
                $c->get(ConfigRepository::class),
                $c->get(AuditLogRepository::class)
            );
        });

        // Phase 12 — Marketing segmentation & export admin page.
        $this->bind(\LoyaltySystem\Repositories\MarketingSegmentRepository::class, function ($c) {
            return new \LoyaltySystem\Repositories\MarketingSegmentRepository();
        });
        
        $this->bind(MarketingController::class, function ($c) {
            return new MarketingController(
                $c->get(ConfigRepository::class),
                $c->get(SegmentationEngine::class),
                $c->get(ExportJobRepository::class),
                $c->get(\LoyaltySystem\Repositories\MarketingSegmentRepository::class),
                $c->get(ExportStreamer::class),
                $c->get(AuditLogger::class)
            );
        });

        // Phase 13 — RBAC admin page (permissions matrix).
        $this->bind(RbacController::class, function ($c) {
            return new RbacController(
                $c->get(ConfigRepository::class),
                $c->get(RbacRepository::class),
                $c->get(PermissionService::class)
            );
        });

        // Phase 9: ReportsController promoted from placeholder — needs Stats + currency.
        $this->bind(ReportsController::class, function ($c) {
            return new ReportsController(
                $c->get(ConfigRepository::class),
                $c->get(StatisticsService::class),
                $c->get(InvoiceRepository::class),
                $c->get(CurrencyService::class)
            );
        });

        // Phase 7: admin discount-codes controller now needs extra deps.
        $this->bind(DiscountCodesController::class, function ($c) {
            return new DiscountCodesController(
                $c->get(ConfigRepository::class),
                $c->get(DiscountCodeRepository::class),
                $c->get(DiscountCodeIssuer::class),
                $c->get(InvoiceRepository::class)
            );
        });

        $this->bind(DashboardController::class, function ($c) {
            return new DashboardController(
                $c->get(ConfigRepository::class),
                $c->get(CronScheduler::class),
                $c->get(TierRepository::class),     // Phase 9.10 — upgrade-paths table
                $c->get(CurrencyService::class),
                $c->get(RoundingService::class)
            );
        });

        $this->bind(ManageCreditController::class, function ($c) {
            return new ManageCreditController(
                $c->get(ConfigRepository::class),
                $c->get(CreditEngine::class),
                $c->get(ClientLookupService::class),
                $c->get(CurrencyService::class),
                $c->get(TierRepository::class) // Phase 9.6: tier filter dropdown
            );
        });

        // Phase 15 — Client Credit Popup (admin client-summary sidebar).
        $this->bind(ClientCreditPopupController::class, function ($c) {
            return new ClientCreditPopupController(
                $c->get(ConfigRepository::class),
                $c->get(CreditEngine::class),
                $c->get(ClientLookupService::class)
            );
        });

        // Controllers with extra dependencies
        $this->bind(TiersController::class, function ($c) {
            return new TiersController(
                $c->get(ConfigRepository::class),
                $c->get(TierService::class),
                $c->get(TierRepository::class),
                $c->get(RoundingService::class),
                $c->get(CurrencyService::class)
            );
        });

        $this->bind(ProductGroupsController::class, function ($c) {
            return new ProductGroupsController(
                $c->get(ConfigRepository::class),
                $c->get(ProductGroupService::class),
                $c->get(ProductGroupRepository::class),
                $c->get(ProductGroupItemRepository::class),
                $c->get(EarnRateMatrixRepository::class),
                $c->get(TierRepository::class)
            );
        });
    }
}
