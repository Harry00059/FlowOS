<?php

namespace App\Providers;

use App\Models\UserUiPreference;
use App\Services\Flow\FlowCalcService;
use App\Services\Flow\FlowConductor;
use App\Services\Flow\FlowConductorEngineInvoker;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\Flow\FlowLearningCycle;
use App\Services\Flow\LearningAutoMapper;
use App\Services\IONA\ContextBuilder;
use App\Services\IONA\DecisionEngine;
use App\Services\IONA\IntentRecoveryEngine;
use App\Services\IONA\IonFlowCalcAdvisor;
use App\Services\IONA\IONAService;
use App\Services\CpJobViewService;
use App\Services\EmployeeJobEditService;
use App\Services\FlowLogos\FlowLogosParser;
use App\Services\GeneralJobViewService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceService;
use App\Services\JobCreationService;
use App\Services\Kairon\DefaultKaironGate;
use App\Services\Kairon\FlowChatExecutionPipeline;
use App\Services\Language\LearningService;
use App\Support\Smoke\FlowChatSmokeHarness;
use App\Support\Smoke\KaironSmokeTestRunner;
use App\Services\Kairon\KaironDecisionLogger;
use App\Services\Kairon\KaironIdempotencyService;
use App\Services\Kairon\Guards\KaironGuardedCpJobViewService;
use App\Services\Kairon\Guards\KaironGuardedEmployeeJobEditService;
use App\Services\Kairon\Guards\KaironGuardedGeneralJobViewService;
use App\Services\Kairon\Guards\KaironGuardedInvoicePaymentService;
use App\Services\Kairon\Guards\KaironGuardedInvoiceService;
use App\Services\Kairon\Guards\KaironGuardedJobCreationService;
use App\Services\Kairon\Guards\KaironGuardedQuickBillService;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use App\Services\QuickBillService;
use App\Policies\InvoiceListRowPolicy;
use App\Policies\UserUiPreferencePolicy;
use App\Support\AdminGreeting;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FlowLogosParser::class, static fn () => new FlowLogosParser);

        $this->app->singleton(KaironDecisionLogger::class, static fn (): KaironDecisionLogger => new KaironDecisionLogger);

        $this->app->singleton(KaironIdempotencyService::class, static fn (): KaironIdempotencyService => new KaironIdempotencyService);

        $this->app->singleton(KaironGate::class, static fn ($app): KaironGate => new DefaultKaironGate(
            $app->make(KaironDecisionLogger::class),
        ));

        $this->app->singleton(FlowConductorEngineInvoker::class, static fn ($app): FlowConductorEngineInvoker => new FlowConductorEngineInvoker(
            blockedEngines: (array) config('flowconductor.blocked_engines', []),
            kaironGate: $app->make(KaironGate::class),
        ));

        $this->app->singleton(FlowConductor::class, static fn ($app): FlowConductor => new FlowConductor(
            $app->make(FlowConductorEngineInvoker::class),
        ));

        $this->app->singleton(IntentRecoveryEngine::class, static fn (): IntentRecoveryEngine => new IntentRecoveryEngine);
        $this->app->singleton(ContextBuilder::class, static fn (): ContextBuilder => new ContextBuilder);
        $this->app->singleton(DecisionEngine::class, static fn (): DecisionEngine => new DecisionEngine);
        $this->app->singleton(IonFlowCalcAdvisor::class, static fn ($app): IonFlowCalcAdvisor => new IonFlowCalcAdvisor(
            $app->make(FlowCalcService::class),
        ));
        $this->app->singleton(IONAService::class, static fn ($app): IONAService => new IONAService(
            $app->make(IntentRecoveryEngine::class),
            $app->make(ContextBuilder::class),
            $app->make(DecisionEngine::class),
            $app->make(IonFlowCalcAdvisor::class),
        ));
        $this->app->singleton(FlowConductorIonBridge::class, static fn ($app): FlowConductorIonBridge => new FlowConductorIonBridge(
            $app->make(FlowConductor::class),
            $app->make(FlowConductorEngineInvoker::class),
            $app->make(IONAService::class),
        ));

        $this->app->singleton(KaironExecutionSeal::class, static fn (): KaironExecutionSeal => new KaironExecutionSeal);

        $this->app->singleton(EmployeeJobEditService::class, static fn (): EmployeeJobEditService => new EmployeeJobEditService);
        $this->app->singleton(CpJobViewService::class, static fn (): CpJobViewService => new CpJobViewService);

        $this->app->singleton(GeneralJobViewService::class, static fn ($app): GeneralJobViewService => new GeneralJobViewService(
            $app->make(CpJobViewService::class),
            $app->make(EmployeeJobEditService::class),
        ));

        $this->app->singleton(KaironGuardedGeneralJobViewService::class, static fn ($app): KaironGuardedGeneralJobViewService => new KaironGuardedGeneralJobViewService(
            $app->make(GeneralJobViewService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(KaironGuardedCpJobViewService::class, static fn ($app): KaironGuardedCpJobViewService => new KaironGuardedCpJobViewService(
            $app->make(CpJobViewService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(KaironGuardedEmployeeJobEditService::class, static fn ($app): KaironGuardedEmployeeJobEditService => new KaironGuardedEmployeeJobEditService(
            $app->make(EmployeeJobEditService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(KaironGuardedInvoicePaymentService::class, static fn ($app): KaironGuardedInvoicePaymentService => new KaironGuardedInvoicePaymentService(
            $app->make(InvoicePaymentService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(KaironIdempotencyService::class),
        ));

        $this->app->singleton(KaironGuardedInvoiceService::class, static fn ($app): KaironGuardedInvoiceService => new KaironGuardedInvoiceService(
            $app->make(InvoiceService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(KaironGuardedQuickBillService::class, static fn ($app): KaironGuardedQuickBillService => new KaironGuardedQuickBillService(
            $app->make(QuickBillService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(KaironGuardedJobCreationService::class, static fn ($app): KaironGuardedJobCreationService => new KaironGuardedJobCreationService(
            $app->make(JobCreationService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
        ));

        $this->app->singleton(LearningService::class, static fn (): LearningService => new LearningService);

        $this->app->singleton(LearningAutoMapper::class, static fn (): LearningAutoMapper => new LearningAutoMapper);

        $this->app->singleton(KaironSmokeTestRunner::class, static fn ($app): KaironSmokeTestRunner => new KaironSmokeTestRunner(
            $app->make(FlowChatSmokeHarness::class),
        ));

        $this->app->singleton(FlowLearningCycle::class, static fn ($app): FlowLearningCycle => new FlowLearningCycle(
            $app->make(LearningAutoMapper::class),
            $app->make(KaironSmokeTestRunner::class),
        ));

        $this->app->singleton(FlowChatExecutionPipeline::class, static fn ($app): FlowChatExecutionPipeline => new FlowChatExecutionPipeline(
            $app->make(FlowConductorIonBridge::class),
            $app->make(KaironGate::class),
            $app->make(\App\Services\Flow\AeronService::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(LearningService::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(UserUiPreference::class, UserUiPreferencePolicy::class);

        Gate::define('invoice-list-edit-row', [InvoiceListRowPolicy::class, 'editRow']);
        Gate::define('invoice-list-delete-row', [InvoiceListRowPolicy::class, 'deleteRow']);
        Gate::define('invoice-list-pay-row', [InvoiceListRowPolicy::class, 'payRow']);

        $this->registerLegacyValidatorConstants();

        $this->app->booted(function (): void {
            $guard = Auth::guard('web');
            if ($guard instanceof SessionGuard) {
                $days = max(1, (int) config('auth.remember_days', 30));
                $guard->setRememberDuration($days * 24 * 60);
            }

            $tz = config('flow.db_session_timezone');
            if (! is_string($tz) || $tz === '') {
                return;
            }
            try {
                $conn = DB::connection();
                if (! in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
                    return;
                }
                $conn->statement('SET time_zone = ?', [$tz]);
            } catch (\Throwable) {
                //
            }
        });

        DB::whenQueryingForLongerThan((int) config('observability.query_slow_ms', 250), function ($connection, $event): void {
            Log::channel('performance')->warning('slow_query', [
                'connection' => $connection->getName(),
                'sql' => $event->sql,
                'time_ms' => $event->time,
            ]);
        });

        Queue::failing(function (JobFailed $event): void {
            Log::channel('performance')->error('queue_job_failed', [
                'connection' => $event->connectionName,
                'job' => $event->job->resolveName(),
                'exception' => $event->exception->getMessage(),
            ]);
        });

        View::composer('*', function (ViewInstance $view): void {
            $name = $view->name();
            if (! is_string($name)) {
                return;
            }
            if (! str_starts_with($name, 'admin.')
                && ! str_starts_with($name, 'employee.')
                && ! str_starts_with($name, 'crm.')) {
                return;
            }
            $view->with('greetingPeriod', AdminGreeting::period());
        });
    }

    /**
     * Legacy PHP defines from config/validators.php (SITE_TYPES, MAX_CUSTOMER_NAME, …).
     */
    private function registerLegacyValidatorConstants(): void
    {
        if (! defined('SITE_TYPES')) {
            define('SITE_TYPES', config('customers.site_types'));
        }
        if (! defined('CUSTOMER_STATUSES')) {
            define('CUSTOMER_STATUSES', config('customers.statuses'));
        }
        if (! defined('ROLES')) {
            define('ROLES', config('customers.roles'));
        }
        if (! defined('MAX_CUSTOMER_NAME')) {
            define('MAX_CUSTOMER_NAME', (int) config('customers.max.name'));
        }
        if (! defined('MAX_CUSTOMER_AREA')) {
            define('MAX_CUSTOMER_AREA', (int) config('customers.max.area'));
        }
        if (! defined('MAX_CUSTOMER_EMAIL')) {
            define('MAX_CUSTOMER_EMAIL', (int) config('customers.max.email'));
        }
        if (! defined('MAX_CUSTOMER_ADDRESS')) {
            define('MAX_CUSTOMER_ADDRESS', (int) config('customers.max.address'));
        }
    }
}
