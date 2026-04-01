<?php

declare(strict_types=1);

namespace App\Helpers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * JSON envelope for FlowOS internal API v1: success has only `data`; errors only `message`.
 */
final class FlowOsInternalApiResponse
{
    public static function success(array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
        ], $status);
    }

    public static function error(string $message, int $status = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }

    /**
     * First human-readable line from session validation errors (after redirect()->withErrors).
     */
    public static function firstSessionValidationMessage(Request $request): ?string
    {
        $errors = $request->session()->get('errors');
        if ($errors instanceof ViewErrorBag) {
            $first = $errors->first();

            return $first !== '' ? $first : null;
        }
        if ($errors instanceof MessageBag) {
            $first = $errors->first();

            return $first !== '' ? $first : null;
        }

        return null;
    }
}
