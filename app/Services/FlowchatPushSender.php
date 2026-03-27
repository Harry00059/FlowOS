<?php

namespace App\Services;

/**
 * Loads legacy FlowChat {@see fc_send_push} from push_lib.php when configured.
 */
final class FlowchatPushSender
{
    public function isConfigured(): bool
    {
        $lib = config('flow.flowchat_push_lib');

        return is_string($lib) && $lib !== '' && is_file($lib);
    }

    /**
     * @param  array{title: string, body: string, url: string}  $payload
     */
    public function send(int $employeeId, array $payload): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $lib = config('flow.flowchat_push_lib');
        require_once $lib;

        if (! function_exists('fc_send_push')) {
            return false;
        }

        fc_send_push($employeeId, $payload);

        return true;
    }
}
