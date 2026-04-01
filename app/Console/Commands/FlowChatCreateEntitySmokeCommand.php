<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Support\Smoke\FlowChatSmokeHarness;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * End-to-end FlowChat smoke: CREATE_CUSTOMER then CREATE_JOB via {@see FlowChatSmokeHarness}.
 */
final class FlowChatCreateEntitySmokeCommand extends Command
{
    protected $signature = 'flowchat:create-entity-smoke
                            {--user= : Employee id (defaults to first employee row)}
                            {--customer-name=FlowSmokePerson : Customer display name}
                            {--mobile=9876543210 : 10-digit mobile (digits only after normalization)}
                            {--job-suffix=visiting card : Words after the customer name for job type slot}';

    protected $description = 'Smoke-test FlowChat: create customer then create job (real FlowChatController + DB).';

    public function handle(FlowChatSmokeHarness $harness): int
    {
        try {
            $userOpt = $this->option('user');
            $employee = null;
            if ($userOpt !== null && trim((string) $userOpt) !== '') {
                $employee = Employee::query()->find((int) $userOpt);
            }
            if (! $employee instanceof Employee) {
                $employee = Employee::query()->first();
            }
        } catch (QueryException $e) {
            $this->error('Database unreachable: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $employee instanceof Employee) {
            $this->error('No employee found. Pass --user=<id> or seed employees.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('customer-name'));
        $mobile = trim((string) $this->option('mobile'));
        $suffix = trim((string) $this->option('job-suffix'));
        if ($name === '' || $mobile === '') {
            $this->error('customer-name and mobile must be non-empty.');

            return self::FAILURE;
        }

        $this->info(sprintf('Running as employee #%d (%s)', (int) $employee->id, (string) $employee->username));

        $messages = [
            'CREATE_CUSTOMER' => sprintf('Add customer %s %s', $name, $mobile),
            'CREATE_JOB' => sprintf('Create job for %s %s', $name, $suffix),
        ];

        $ok = true;
        foreach ($messages as $label => $msg) {
            $row = $harness->runMessage($employee, $msg);
            if ($row['throwable'] instanceof Throwable) {
                $this->error(sprintf('[%s] Exception: %s', $label, $row['throwable']->getMessage()));
                $ok = false;

                continue;
            }
            $payload = $row['payload'];
            $type = (string) ($payload['type'] ?? '');
            $http = (int) $row['http_status'];
            $text = (string) ($payload['text'] ?? '');
            $this->line(sprintf('[%s] HTTP %d type=%s', $label, $http, $type));
            if ($text !== '') {
                $this->line('  '.$text);
            }
            if ($http !== 200 || $type !== 'message') {
                $this->warn('  Unexpected outcome — inspect payload in logs or JSON below.');
                $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
