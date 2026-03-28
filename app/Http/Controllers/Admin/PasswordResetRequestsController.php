<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetRequestsController extends Controller
{
    public function index(): Response
    {
        $requests = collect();

        if (Schema::hasTable('password_reset_requests')) {
            $requests = PasswordResetRequest::query()
                ->where('status', 'pending')
                ->with('employee')
                ->orderByDesc('created_at')
                ->get();
        }

        $rows = $requests->map(static function (PasswordResetRequest $r): array {
            return [
                'id' => $r->id,
                'created_label' => $r->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i') ?? '—',
                'employee_name' => $r->employee?->name ?? '—',
                'username' => $r->employee?->username ?? '—',
                'identifier_used' => $r->identifier_used,
                'ip_address' => $r->ip_address ?? '—',
                'resolve_url' => route('admin.password-reset-requests.resolve', $r),
            ];
        })->values()->all();

        return Inertia::render('Admin/PasswordResetRequests/Index', [
            'requests' => $rows,
            'employeesUrl' => route('admin.employees.index'),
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
