<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CctvItemAutocompleteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        if (mb_strlen($q) < 1) {
            return ApiResponse::success([]);
        }

        /** @var list<string> $items */
        $items = config('cctv_items', []);
        $out = [];
        foreach ($items as $label) {
            if (mb_stripos($label, $q) !== false) {
                $out[] = $label;
            }
            if (count($out) >= 24) {
                break;
            }
        }

        return ApiResponse::success(array_values($out));
    }
}
