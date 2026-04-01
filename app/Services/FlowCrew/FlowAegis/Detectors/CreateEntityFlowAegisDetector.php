<?php

declare(strict_types=1);

namespace App\Services\FlowCrew\FlowAegis\Detectors;

use App\Services\FlowCrew\FlowAegis\FlowAegisSignal;
use App\Services\FlowCrew\FlowCrewContext;
use App\Services\FlowCrew\FlowCrewTrace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Observability for CREATE_CUSTOMER / CREATE_JOB (signals only; never blocks).
 */
final class CreateEntityFlowAegisDetector implements FlowAegisDetectorInterface
{
    public function analyze(FlowCrewContext $context, FlowCrewTrace $trace): ?FlowAegisSignal
    {
        unset($trace);
        $intent = strtoupper(trim((string) ($context->legacyIntent['intent'] ?? '')));
        if ($intent === 'CREATE_CUSTOMER') {
            return $this->analyzeCreateCustomer($context);
        }
        if ($intent === 'CREATE_JOB') {
            return $this->analyzeCreateJob($context);
        }

        return null;
    }

    private function analyzeCreateCustomer(FlowCrewContext $context): ?FlowAegisSignal
    {
        $payload = $context->legacyIntent['payload'] ?? [];
        if (! is_array($payload)) {
            $payload = [];
        }
        $raw = preg_replace('/\D+/', '', (string) ($payload['phone'] ?? ''));
        if (strlen($raw) >= 10) {
            $digits = substr($raw, -10);
            if (Schema::hasTable('customers')) {
                try {
                    if (DB::table('customers')->where('mobile', $digits)->exists()) {
                        return new FlowAegisSignal(
                            'create_customer_duplicate_phone',
                            FlowAegisSignal::SEVERITY_MEDIUM,
                            0.75,
                            'Audit: mobile number already exists on a customer (execution may still proceed or fail at executor).',
                            'post_iona',
                            ['phone_suffix' => $digits],
                        );
                    }
                } catch (\Throwable) {
                    //
                }
            }
        }

        $uid = (int) ($context->user->id ?? 0);
        if ($uid > 0) {
            $key = 'aegis:create_customer_burst:'.$uid;
            if (RateLimiter::tooManyAttempts($key, 12)) {
                return new FlowAegisSignal(
                    'create_customer_rapid_rate',
                    FlowAegisSignal::SEVERITY_MEDIUM,
                    0.65,
                    'Audit: elevated customer-creation rate for this actor.',
                    'post_iona',
                );
            }
            RateLimiter::hit($key, 120);
        }

        return null;
    }

    private function analyzeCreateJob(FlowCrewContext $context): ?FlowAegisSignal
    {
        $uid = (int) ($context->user->id ?? 0);
        if ($uid <= 0) {
            return null;
        }
        $key = 'aegis:create_job_burst:'.$uid;
        if (RateLimiter::tooManyAttempts($key, 25)) {
            return new FlowAegisSignal(
                'create_job_high_volume',
                FlowAegisSignal::SEVERITY_MEDIUM,
                0.65,
                'Audit: elevated job-creation rate for this actor.',
                'post_iona',
            );
        }
        RateLimiter::hit($key, 180);

        return null;
    }
}
