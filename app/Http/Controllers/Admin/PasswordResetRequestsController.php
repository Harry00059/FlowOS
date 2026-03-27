<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetRequest;
use App\Support\AdminSidebarNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PasswordResetRequestsController extends Controller
{
    public function index(Request $request): View
    {
        $requests = collect();

        if (Schema::hasTable('password_reset_requests')) {
            $requests = PasswordResetRequest::query()
                ->where('status', 'pending')
                ->with('employee')
                ->orderByDesc('created_at')
                ->get();
        }

        return view('admin.password-reset-requests.index', [
            'requests' => $requests,
            'adminNav' => AdminSidebarNav::items('password-resets'),
        ]);
    }

    public function resolve(Request $request, PasswordResetRequest $passwordResetRequest): RedirectResponse
    {
        if ($passwordResetRequest->status !== 'pending') {
            return back()->with('error', 'This request is already resolved.');
        }

        $passwordResetRequest->forceFill([
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolved_by' => $request->user()->id,
        ])->save();

        return back()->with('success', 'Request marked as resolved.');
    }
}
