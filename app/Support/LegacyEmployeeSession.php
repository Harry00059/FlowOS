<?php

namespace App\Support;

use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Legacy session keys used across the app (mirrors old PHP session shape).
 */
final class LegacyEmployeeSession
{
    public static function apply(Request $request, Employee $user, bool $trustedDevice): void
    {
        $pl = (string) ($user->preferred_language ?? 'en');
        if (! in_array($pl, ['en', 'ta'], true)) {
            $pl = 'en';
        }
        $divisionsCsv = $user->divisions ?? 'GC,CP,DC,AU';
        $divs = array_map('trim', array_filter(explode(',', $divisionsCsv)));
        $isAdminOrAcct = in_array($user->role, ['admin', 'accountant'], true);

        $request->session()->put([
            'employee_id' => (int) $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'role' => $user->role,
            'language' => $pl,
            'divisions' => $divisionsCsv,
            'trusted_device' => $trustedDevice ? 1 : 0,
            'can_cctv' => in_array('GC', $divs) || $isAdminOrAcct,
            'can_wedding' => in_array('CP', $divs) || $isAdminOrAcct,
            'can_other_printing' => in_array('CP', $divs) || $isAdminOrAcct,
            'can_normal_invoice' => in_array('GC', $divs) || in_array('DC', $divs) || $isAdminOrAcct,
            'can_quick_bill' => in_array('GC', $divs) || in_array('CP', $divs) || in_array('DC', $divs) || $isAdminOrAcct,
            'last_activity' => time(),
        ]);
    }
}
