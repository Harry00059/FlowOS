<?php

use App\Support\VoiceAccess;

if (! function_exists('can_use_voice')) {
    /**
     * Legacy signature (mysqli $conn ignored — use Laravel DB).
     *
     * @param  mixed  $conn  Ignored; kept for drop-in compatibility
     */
    function can_use_voice($conn, int|string $emp_id, string $role): bool
    {
        return VoiceAccess::forEmployeeId((int) $emp_id, $role);
    }
}
