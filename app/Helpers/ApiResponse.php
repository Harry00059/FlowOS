<?php

namespace App\Helpers;

use Illuminate\Http\JsonResponse;

/**
 * Standard JSON envelope for HTTP APIs: { success, message, data }.
 */
final class ApiResponse
{
    public static function success(mixed $data = [], string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function error(string $message = 'Error', int $code = 400, array $data = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => $data,
        ], $code);
    }
}
