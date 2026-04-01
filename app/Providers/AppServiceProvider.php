<?php

namespace App\Providers;

use App\Models\UserUiPreference;
use App\Policies\InvoiceListRowPolicy;
use App\Policies\UserUiPreferencePolicy;
use App\Services\CpJobViewService;
use App\Services\EmployeeJobEditService;
use App\Services\Flow\AeronService;
use App\Services\Flow\FlowCalcService;
use App\Services\Flow\FlowConductor;
use App\Services\Flow\FlowConductorEngineInvoker;
use App\Services\Flow\FlowConductorIonBridge;
use App\Services\Flow\FlowLearningCycle;
use App\Services\Flow\LearningAutoMapper;
use App\Services\FlowAegis\FlowAegisService;
use App\Services\FlowApex\FlowApexService;
use App\Services\FlowCrew\Execution\Expected\DeleteExpectedOutcome;
use App\Services\FlowCrew\Execution\Expected\FlowAegisExpectedOutcomeRegistry;
use App\Services\FlowCrew\Execution\Expected\JobStatusExpectedOutcome;
use App\Services\FlowCrew\Execution\Expected\OrderUpdateExpectedOutcome;
use App\Services\FlowCrew\Execution\FlowAegisVerifierRegistry;
use App\Services\FlowCrew\Execution\Verifiers\DeleteDomainFlowAegisVerifier;
use App\Services\FlowCrew\Execution\Verifiers\JobStatusUpdateFlowAegisVerifier;
use App\Services\FlowCrew\Execution\Verifiers\OrderUpdateFlowAegisVerifier;
use App\Services\FlowCrew\FlowAegis;
use App\Services\FlowCrew\FlowAegis\Db\FlowAegisDbGuardSupport;
use App\Services\FlowCrew\FlowAegis\Detectors\AmbiguityPostIonaFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\AmbiguityPreIntentFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\ConfidenceGapFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\CreateEntityFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\DBEntityIntegrityFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\DBStateTransitionFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\DBWriteVerificationFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\DriftFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\EconomicIntegrityPostExecutionFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\EconomicIntegrityPreExecutionFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\ExecutionMismatchFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\FinancialConsistencyFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\HighImpactKaironFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\HighImpactPreIntentFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\Detectors\LegacyConfidenceKaironFlowAegisDetector;
use App\Services\FlowCrew\FlowAegis\FlowAegisDetectorRegistry;
use App\Services\FlowCrew\FlowCrewOrchestrator;
use App\Services\FlowCrew\FlowCrewUiMutationRecorder;
use App\Services\FlowLogos\FlowLogosParser;
use App\Services\GeneralJobViewService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceService;
use App\Services\IONA\ContextBuilder;
use App\Services\IONA\DecisionEngine;
use App\Services\IONA\IntentRecoveryEngine;
use App\Services\IONA\IONAService;
use App\Services\IONA\IonCustomerJobSlotExtractor;
use App\Services\IONA\IonFlowCalcAdvisor;
use App\Services\JobCreationService;
use App\Services\Kairon\ConfirmationTokenService;
use App\Services\Kairon\DefaultKaironGate;
use App\Services\Kairon\FlowChatExecutionPipeline;
use App\Services\Kairon\Guards\KaironGuardedCpJobViewService;
use App\Services\Kairon\Guards\KaironGuardedEmployeeJobEditService;
use App\Services\Kairon\Guards\KaironGuardedGeneralJobViewService;
use App\Services\Kairon\Guards\KaironGuardedInvoicePaymentService;
use App\Services\Kairon\Guards\KaironGuardedInvoiceService;
use App\Services\Kairon\Guards\KaironGuardedJobCreationService;
use App\Services\Kairon\Guards\KaironGuardedQuickBillService;
use App\Services\Kairon\KaironDecisionLogger;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use App\Services\Kairon\KaironIdempotencyService;
use App\Services\Language\LearningService;
use App\Services\Lyra\LyraAdaptiveService;
use App\Services\Lyra\LyraAnomalyService;
use App\Services\Lyra\LyraEventStore;
use App\Services\Lyra\LyraExplainerService;
use App\Services\Lyra\LyraFeedbackService;
use App\Services\Lyra\LyraFingerprintService;
use App\Services\Lyra\LyraInsightService;
use App\Services\Lyra\LyraOverviewService;
use App\Services\Lyra\LyraPredictionService;
use App\Services\Lyra\LyraScoringService;
use App\Services\Lyra\LyraTimeService;
use App\Services\Lyra\LyraTraceService;
use App\Services\Lyra\LyraTrendService;
use App\Services\Lyra\LyraTruthRecorder;
use App\Services\Lyra\LyraTruthRecorderContract;
use App\Services\Lyra\LyraWorkforceRecorder;
use App\Services\QuickBillService;
use App\Support\AdminGreeting;
use App\Support\Smoke\FlowAegisSmokeRunner;
use App\Support\Smoke\FlowChatSmokeHarness;
use App\Support\Smoke\KaironSmokeTestRunner;
use Illuminate\Auth\SessionGuard;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FlowAegisService::class);
        $this->app->singleton(FlowApexService::class);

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
        $this->app->singleton(IonCustomerJobSlotExtractor::class, static fn (): IonCustomerJobSlotExtractor => new IonCustomerJobSlotExtractor);
        $this->app->singleton(IONAService::class, static fn ($app): IONAService => new IONAService(
            $app->make(IntentRecoveryEngine::class),
            $app->make(ContextBuilder::class),
            $app->make(DecisionEngine::class),
            $app->make(IonFlowCalcAdvisor::class),
            $app->make(IonCustomerJobSlotExtractor::class),
        ));
        $this->app->singleton(FlowConductorIonBridge::class, static fn ($app): FlowConductorIonBridge => new FlowConductorIonBridge(
            $app->make(FlowConductor::class),
            $app->make(FlowConductorEngineInvoker::class),
            $app->make(IONAService::class),
        ));

        $this->app->singleton(KaironExecutionSeal::class, static fn (): KaironExecutionSeal => new KaironExecutionSeal);

        $this->app->singleton(ConfirmationTokenService::class, static fn (): ConfirmationTokenService => new ConfirmationTokenService);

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
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedCpJobViewService::class, static fn ($app): KaironGuardedCpJobViewService => new KaironGuardedCpJobViewService(
            $app->make(CpJobViewService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedEmployeeJobEditService::class, static fn ($app): KaironGuardedEmployeeJobEditService => new KaironGuardedEmployeeJobEditService(
            $app->make(EmployeeJobEditService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedInvoicePaymentService::class, static fn ($app): KaironGuardedInvoicePaymentService => new KaironGuardedInvoicePaymentService(
            $app->make(InvoicePaymentService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(KaironIdempotencyService::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedInvoiceService::class, static fn ($app): KaironGuardedInvoiceService => new KaironGuardedInvoiceService(
            $app->make(InvoiceService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedQuickBillService::class, static fn ($app): KaironGuardedQuickBillService => new KaironGuardedQuickBillService(
            $app->make(QuickBillService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(KaironGuardedJobCreationService::class, static fn ($app): KaironGuardedJobCreationService => new KaironGuardedJobCreationService(
            $app->make(JobCreationService::class),
            $app->make(KaironGate::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(FlowCrewUiMutationRecorder::class),
        ));

        $this->app->singleton(LearningService::class, static fn (): LearningService => new LearningService);

        $this->app->singleton(LearningAutoMapper::class, static fn (): LearningAutoMapper => new LearningAutoMapper);

        $this->app->singleton(KaironSmokeTestRunner::class, static fn ($app): KaironSmokeTestRunner => new KaironSmokeTestRunner(
            $app->make(FlowChatSmokeHarness::class),
        ));

        $this->app->singleton(FlowAegisSmokeRunner::class, static fn ($app): FlowAegisSmokeRunner => new FlowAegisSmokeRunner(
            $app->make(FlowChatSmokeHarness::class),
        ));

        $this->app->singleton(FlowLearningCycle::class, static fn ($app): FlowLearningCycle => new FlowLearningCycle(
            $app->make(LearningAutoMapper::class),
            $app->make(KaironSmokeTestRunner::class),
        ));

        $this->app->singleton(FlowAegisVerifierRegistry::class, static fn (): FlowAegisVerifierRegistry => new FlowAegisVerifierRegistry([
            new DeleteDomainFlowAegisVerifier,
            new OrderUpdateFlowAegisVerifier,
            new JobStatusUpdateFlowAegisVerifier,
        ]));

        $this->app->singleton(FlowAegisDbGuardSupport::class, static fn (): FlowAegisDbGuardSupport => new FlowAegisDbGuardSupport);

        $this->app->singleton(FlowAegisExpectedOutcomeRegistry::class, static fn (): FlowAegisExpectedOutcomeRegistry => new FlowAegisExpectedOutcomeRegistry([
            new JobStatusExpectedOutcome,
            new OrderUpdateExpectedOutcome,
            new DeleteExpectedOutcome,
        ]));

        $this->app->singleton(FlowAegisDetectorRegistry::class, static fn ($app): FlowAegisDetectorRegistry => new FlowAegisDetectorRegistry([
            'pre_intent' => [
                new AmbiguityPreIntentFlowAegisDetector,
                new HighImpactPreIntentFlowAegisDetector,
            ],
            'post_iona' => [
                new DriftFlowAegisDetector,
                new ConfidenceGapFlowAegisDetector,
                new AmbiguityPostIonaFlowAegisDetector,
                new CreateEntityFlowAegisDetector,
            ],
            'pre_execution_guard' => [
                new DBEntityIntegrityFlowAegisDetector,
                new DBStateTransitionFlowAegisDetector,
                new EconomicIntegrityPreExecutionFlowAegisDetector($app->make(FlowAegisDbGuardSupport::class)),
            ],
            'kairon' => [
                new LegacyConfidenceKaironFlowAegisDetector,
                new HighImpactKaironFlowAegisDetector,
            ],
            'post_execution' => [
                new ExecutionMismatchFlowAegisDetector,
            ],
            'post_execution_guard' => [
                new DBWriteVerificationFlowAegisDetector,
                new FinancialConsistencyFlowAegisDetector($app->make(FlowAegisDbGuardSupport::class)),
                new EconomicIntegrityPostExecutionFlowAegisDetector($app->make(FlowAegisDbGuardSupport::class)),
            ],
        ]));

        $this->app->singleton(FlowAegis::class, static fn ($app): FlowAegis => new FlowAegis(
            $app->make(FlowAegisVerifierRegistry::class),
            $app->make(FlowAegisDetectorRegistry::class),
            $app->make(FlowAegisDbGuardSupport::class),
            $app->make(FlowAegisExpectedOutcomeRegistry::class),
        ));

        $this->app->singleton(FlowChatExecutionPipeline::class, static fn ($app): FlowChatExecutionPipeline => new FlowChatExecutionPipeline(
            $app->make(FlowConductorIonBridge::class),
            $app->make(KaironGate::class),
            $app->make(AeronService::class),
            $app->make(KaironExecutionSeal::class),
            $app->make(LearningService::class),
            $app->make(FlowAegis::class),
            $app->make(ConfirmationTokenService::class),
        ));

        $this->app->singleton(LyraEventStore::class, static fn (): LyraEventStore => new LyraEventStore);

        $this->app->singleton(LyraWorkforceRecorder::class, static fn ($app): LyraWorkforceRecorder => new LyraWorkforceRecorder(
            $app->make(LyraEventStore::class),
        ));

        $this->app->singleton(LyraTruthRecorder::class, static fn ($app): LyraTruthRecorder => new LyraTruthRecorder(
            $app->make(LyraEventStore::class),
        ));
        $this->app->bind(LyraTruthRecorderContract::class, LyraTruthRecorder::class);

        $this->app->singleton(FlowCrewUiMutationRecorder::class, static fn ($app): FlowCrewUiMutationRecorder => new FlowCrewUiMutationRecorder(
            $app->make(FlowAegis::class),
            $app->make(LyraTruthRecorderContract::class),
        ));

        $this->app->singleton(LyraExplainerService::class, static fn (): LyraExplainerService => new LyraExplainerService);

        $this->app->singleton(LyraTimeService::class, static fn (): LyraTimeService => new LyraTimeService);

        $this->app->singleton(LyraTraceService::class, static fn ($app): LyraTraceService => new LyraTraceService(
            $app->make(LyraExplainerService::class),
        ));

        $this->app->singleton(LyraScoringService::class, static fn (): LyraScoringService => new LyraScoringService);

        $this->app->singleton(LyraTrendService::class, static fn (): LyraTrendService => new LyraTrendService);

        $this->app->singleton(LyraFingerprintService::class, static fn (): LyraFingerprintService => new LyraFingerprintService);

        $this->app->singleton(LyraAnomalyService::class, static fn ($app): LyraAnomalyService => new LyraAnomalyService(
            $app->make(LyraScoringService::class),
            $app->make(LyraTrendService::class),
        ));

        $this->app->singleton(LyraAdaptiveService::class, static fn (): LyraAdaptiveService => new LyraAdaptiveService);

        $this->app->singleton(LyraFeedbackService::class, static fn (): LyraFeedbackService => new LyraFeedbackService);

        $this->app->singleton(LyraInsightService::class, static fn ($app): LyraInsightService => new LyraInsightService(
            $app->make(LyraScoringService::class),
            $app->make(LyraAdaptiveService::class),
            $app->make(LyraEventStore::class),
            $app->make(LyraFingerprintService::class),
            $app->make(LyraAnomalyService::class),
            $app->make(LyraTrendService::class),
        ));

        $this->app->singleton(LyraPredictionService::class, static fn ($app): LyraPredictionService => new LyraPredictionService(
            $app->make(LyraTimeService::class),
            $app->make(LyraScoringService::class),
            $app->make(LyraTrendService::class),
            $app->make(LyraAdaptiveService::class),
        ));

        $this->app->singleton(LyraOverviewService::class, static fn ($app): LyraOverviewService => new LyraOverviewService(
            $app->make(LyraTraceService::class),
            $app->make(LyraInsightService::class),
            $app->make(LyraPredictionService::class),
            $app->make(LyraExplainerService::class),
            $app->make(LyraTimeService::class),
            $app->make(LyraScoringService::class),
            $app->make(LyraAdaptiveService::class),
            $app->make(LyraFingerprintService::class),
            $app->make(LyraTrendService::class),
            $app->make(LyraFeedbackService::class),
        ));

        $this->app->singleton(FlowCrewOrchestrator::class, static fn ($app): FlowCrewOrchestrator => new FlowCrewOrchestrator(
            $app->make(FlowChatExecutionPipeline::class),
            $app->make(FlowAegis::class),
            $app->make(LyraTruthRecorderContract::class),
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
