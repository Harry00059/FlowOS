<?php

declare(strict_types=1);

namespace App\Services\Lyra;

/**
 * Allowed Lyra event types (validated in {@see LyraEventStore}).
 */
final class LyraEventType
{
    public const EXECUTION_EVENT = 'execution_event';

    public const JOB_STATUS_UPDATED = 'job_status_updated';

    public const JOB_STARTED = 'job_started';

    public const LOGIN = 'login';

    public const LOGOUT = 'logout';

    public const IDLE_DETECTED = 'idle_detected';

    public const AEGIS_BLOCK = 'aegis_block';

    public const KAIRON_DECISION = 'kairon_decision';

    public const AERON_EXECUTION = 'aeron_execution';

    public const INSIGHT_GENERATED = 'insight_generated';

    public const CUSTOMER_CREATED = 'customer_created';

    public const JOB_CREATED = 'job_created';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::EXECUTION_EVENT,
            self::JOB_STATUS_UPDATED,
            self::JOB_STARTED,
            self::LOGIN,
            self::LOGOUT,
            self::IDLE_DETECTED,
            self::AEGIS_BLOCK,
            self::KAIRON_DECISION,
            self::AERON_EXECUTION,
            self::INSIGHT_GENERATED,
            self::CUSTOMER_CREATED,
            self::JOB_CREATED,
        ];
    }
}
