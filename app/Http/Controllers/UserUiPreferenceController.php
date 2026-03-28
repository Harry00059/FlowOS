<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\UserUiPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserUiPreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $pref = UserUiPreference::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['preferences' => []]
        );

        Gate::authorize('view', $pref);

        return response()->json([
            'success' => true,
            'data' => $pref->preferences ?? [],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $pref = UserUiPreference::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['preferences' => []]
        );

        Gate::authorize('update', $pref);

        $validated = $request->validate([
            'theme' => 'sometimes|string|in:light,dark',
            'accent_hue' => 'sometimes|integer|min:0|max:360',
            'density' => 'sometimes|string|in:default,compact',
            'sidebar_mode' => 'sometimes|string|in:expanded,rail',
            'dashboard_layouts' => 'sometimes|array',
            'route_filters' => 'sometimes|array',
            'reduce_glass' => 'sometimes|boolean',
        ]);

        $current = is_array($pref->preferences) ? $pref->preferences : [];
        if (isset($validated['dashboard_layouts']) && is_array($validated['dashboard_layouts'])) {
            $layouts = is_array($current['dashboard_layouts'] ?? null) ? $current['dashboard_layouts'] : [];
            $validated['dashboard_layouts'] = array_merge($layouts, $validated['dashboard_layouts']);
        }
        if (isset($validated['route_filters']) && is_array($validated['route_filters'])) {
            $filters = is_array($current['route_filters'] ?? null) ? $current['route_filters'] : [];
            $validated['route_filters'] = array_merge($filters, $validated['route_filters']);
        }
        $pref->preferences = array_merge($current, $validated);
        $pref->save();

        return response()->json([
            'success' => true,
            'data' => $pref->preferences,
        ]);
    }
}
