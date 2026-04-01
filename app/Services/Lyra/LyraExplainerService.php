<?php

declare(strict_types=1);

namespace App\Services\Lyra;

use App\Models\LyraEvent;

final class LyraExplainerService
{
    public function describe(LyraEvent $event): string
    {
        return match ($event->event_type) {
            LyraEventType::EXECUTION_EVENT => $this->describeExecutionEvent($event),
            LyraEventType::LOGIN, 'employee_login' => 'Employee signed in.',
            LyraEventType::LOGOUT, 'employee_logout' => 'Employee signed out.',
            LyraEventType::JOB_STATUS_UPDATED => $this->describeJobStatus($event),
            LyraEventType::JOB_STARTED => $this->describeJobStarted($event),
            LyraEventType::IDLE_DETECTED => $this->describeIdle($event),
            LyraEventType::INSIGHT_GENERATED => $this->describeInsight($event),
            default => 'Event: '.$event->event_type,
        };
    }

    private function describeExecutionEvent(LyraEvent $event): string
    {
        $intent = $event->intent !== '' ? $event->intent : 'flow';

        return match ($event->execution_status) {
            'blocked' => 'Flow execution blocked or requires confirmation (intent '.$intent.').',
            'failed' => 'Flow execution failed (intent '.$intent.').',
            default => 'Flow execution completed (intent '.$intent.').',
        };
    }

    private function describeJobStatus(LyraEvent $event): string
    {
        $old = (string) ($event->inputs['old_status'] ?? '');
        $new = (string) ($event->inputs['new_status'] ?? '');
        $id = (string) ($event->entity_id ?? '?');

        return 'Job #'.$id.' status updated from '.$old.' to '.$new.'.';
    }

    private function describeJobStarted(LyraEvent $event): string
    {
        $id = (string) ($event->entity_id ?? '?');
        $new = (string) ($event->inputs['new_status'] ?? '');

        return 'Job #'.$id.' started active work (status '.$new.').';
    }

    private function describeIdle(LyraEvent $event): string
    {
        $id = (int) ($event->metadata['employee_id'] ?? $event->entity_id ?? 0);

        return 'No Lyra activity detected for employee #'.$id.' beyond the idle threshold.';
    }

    private function describeInsight(LyraEvent $event): string
    {
        $small = is_array($event->outputs_small) ? $event->outputs_small : [];
        $text = (string) ($small['text'] ?? '');
        $reason = (string) ($small['reason'] ?? '');
        if ($text !== '') {
            return $reason !== ''
                ? 'Insight: '.$text.' ('.$reason.')'
                : 'Insight: '.$text;
        }

        return 'Lyra generated an insight for this window.';
    }
}
