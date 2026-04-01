<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Lyra\LyraWorkforceRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LogoutController extends Controller
{
    public function __construct(
        private readonly LyraWorkforceRecorder $lyraWorkforce,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $employeeId = Auth::id();

        if ($employeeId !== null) {
            try {
                $this->lyraWorkforce->recordEmployeeLogout((int) $employeeId);
            } catch (\Throwable) {
                //
            }
        }

        if ($employeeId !== null && Schema::hasTable('activity_log')) {
            try {
                DB::table('activity_log')->insert([
                    'employee_id' => $employeeId,
                    'action' => 'logout',
                    'module' => 'auth',
                    'record_id' => null,
                    'details' => 'User logged out',
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // Table shape may differ from legacy; logout still proceeds.
            }
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
