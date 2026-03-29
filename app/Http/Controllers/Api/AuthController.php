<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\AuthController as WebAuthController;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\EmployeeAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly EmployeeAuthService $employeeAuth,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        [$user, $reason] = $this->employeeAuth->authenticate(
            trim($credentials['username']),
            (string) $credentials['password']
        );

        if (! $user instanceof Employee) {
            $message = $reason === 'inactive'
                ? 'This account is not active.'
                : 'Invalid username or password.';

            return ApiResponse::error($message, 401);
        }

        $tokenName = 'api';
        $token = $user->createToken($tokenName)->plainTextToken;

        $redirect = WebAuthController::dashboardPathForRole($user->role);

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role,
            ],
            'redirect' => $redirect,
        ], 'Signed in successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof Employee) {
            $user->currentAccessToken()?->delete();
        }

        return ApiResponse::success([], 'Signed out.');
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user instanceof Employee) {
            $user->tokens()->delete();
        }

        return ApiResponse::success([], 'Signed out from all sessions.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthenticated.', 401);
        }

        return ApiResponse::success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role,
            ],
        ]);
    }
}
