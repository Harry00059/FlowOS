<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\GeneralJobViewService;
use App\Support\CredentialEncryption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON: decrypt job credential vault (legacy api/credential_reveal.php).
 * Admins are blocked; employees and accountants must be allowed to view the job.
 */
final class JobCredentialRevealController extends Controller
{
    public function __invoke(Request $request, int $job, GeneralJobViewService $svc): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($role === 'admin') {
            return ApiResponse::error('Not allowed.', 403);
        }

        $jobRow = $svc->loadJob($job);
        if ($jobRow === null || ! $svc->isGeneralJob($jobRow)) {
            return ApiResponse::error('Job not found.', 404);
        }

        if (! $svc->userCanView($jobRow, $user)) {
            return ApiResponse::error('Not allowed.', 403);
        }

        $username = trim((string) ($jobRow->customer_username ?? ''));
        $enc = (string) ($jobRow->customer_password_encrypted ?? '');
        $password = $enc !== '' ? CredentialEncryption::decrypt($enc) : '';

        return ApiResponse::success([
            'username' => $username !== '' ? $username : '—',
            'password' => $password !== '' ? $password : '(empty)',
        ]);
    }
}
