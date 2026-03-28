<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\AccountantSidebarNav;
use App\Support\AdminSidebarNav;
use App\Support\EmployeeSidebarNav;
use App\Support\HrSidebarNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ChangePasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        $role = (string) $request->user()->role;
        $isHr = $role === 'hr';

        $shellNav = match ($role) {
            'employee' => EmployeeSidebarNav::items(null),
            'accountant' => AccountantSidebarNav::items(null),
            'hr' => HrSidebarNav::items('password'),
            default => AdminSidebarNav::items(null),
        };

        return Inertia::render('Account/ChangePassword', [
            'isHr' => $isHr,
            'shellNav' => $shellNav,
            'mobileNavActive' => $isHr ? 'password' : 'dashboard',
            'updateUrl' => route('account.password.update'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed'],
        ]);

        /** @var Employee $user */
        $user = $request->user();

        if (! $this->currentPasswordValid($user, $request->input('current_password', ''))) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.'])->onlyInput('current_password');
        }

        $newPass = (string) $request->input('password', '');
        if (! $this->passwordIsStrong($newPass)) {
            return back()->withErrors([
                'password' => 'Password must be at least 8 characters and contain letters plus a number or symbol.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($newPass),
            'remember_token' => Str::random(60),
        ])->save();

        return back()->with('status', 'Password updated successfully.');
    }

    private function currentPasswordValid(Employee $user, string $plain): bool
    {
        $stored = trim((string) $user->password);
        if ($stored === '') {
            return false;
        }

        if (Hash::check($plain, $stored)) {
            return true;
        }

        return preg_match('/^[a-f0-9]{32}$/i', $stored)
            && hash_equals(strtolower($stored), md5($plain));
    }

    private function passwordIsStrong(string $password): bool
    {
        return strlen($password) >= 8
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/[^A-Za-z]/', $password) === 1;
    }
}
