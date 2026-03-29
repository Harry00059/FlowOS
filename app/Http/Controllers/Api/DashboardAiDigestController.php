<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Standalone dashboard digest endpoint (admin / employee). Uses OpenAI when configured;
 * otherwise returns a short rule-based summary from the JSON context only.
 */
final class DashboardAiDigestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return ApiResponse::error('Unauthorized.', 401);
        }

        $role = (string) ($user->role ?? '');
        if (! in_array($role, ['admin', 'employee'], true)) {
            return ApiResponse::error('Forbidden.', 403);
        }

        $validated = $request->validate([
            'context' => ['required', 'array', 'max:48'],
            'prompt' => ['sometimes', 'nullable', 'string', 'max:480'],
        ]);

        /** @var array<string, mixed> $ctx */
        $ctx = $validated['context'];
        $extra = isset($validated['prompt']) ? trim((string) $validated['prompt']) : '';

        $heuristic = $this->heuristicDigest($role, $ctx, $extra);

        $key = (string) config('services.openai.key', env('OPENAI_API_KEY', ''));
        if ($key === '') {
            return ApiResponse::success([
                'digest' => $heuristic,
                'source' => 'heuristic',
            ]);
        }

        $blob = json_encode($ctx, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $system = 'You are a concise operations assistant for SST Ventures (field service, print, copiers). '
            .'Given only JSON facts from an internal dashboard, write 2–4 short sentences in plain English (no markdown, no bullet lists) '
            .'to help staff prioritize the next hour. If workload is light, say so in a calm, positive tone. '
            .'Do not invent numbers or customers not present in the JSON.';

        $userMsg = "Dashboard facts (JSON):\n{$blob}\n";
        if ($extra !== '') {
            $userMsg .= "\nOptional staff question: {$extra}\n";
        }
        $userMsg .= "\nReply with only the narrative.";

        try {
            $response = Http::withToken($key)
                ->timeout(50)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $userMsg],
                    ],
                    'temperature' => 0.35,
                    'max_tokens' => 300,
                ]);
        } catch (\Throwable) {
            return ApiResponse::success([
                'digest' => $heuristic,
                'source' => 'heuristic',
                'fallback' => true,
            ]);
        }

        if (! $response->successful()) {
            return ApiResponse::success([
                'digest' => $heuristic,
                'source' => 'heuristic',
                'fallback' => true,
            ]);
        }

        $digest = trim((string) ($response->json('choices.0.message.content') ?? ''));
        if ($digest === '') {
            return ApiResponse::success([
                'digest' => $heuristic,
                'source' => 'heuristic',
                'fallback' => true,
            ]);
        }

        return ApiResponse::success([
            'digest' => $digest,
            'source' => 'openai',
        ]);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function heuristicDigest(string $role, array $ctx, string $extra): string
    {
        if ($extra !== '') {
            return 'With AI chat unavailable or disabled, use the numbers on your dashboard: clear urgent pending work first, '
                .'then scheduled follow-ups, then routine throughput.';
        }

        if ($role === 'employee') {
            $pending = (int) ($ctx['pending'] ?? 0);
            $urgent = (int) ($ctx['urgent_count'] ?? 0);
            $doneToday = (int) ($ctx['done_today'] ?? 0);
            $created = (int) ($ctx['jobs_created_today'] ?? 0);
            $notes = (int) ($ctx['notes_to_resolve'] ?? 0);

            if ($urgent > 0) {
                return "You have {$urgent} urgent job".($urgent === 1 ? '' : 's').' open. Address those before taking on new work. '
                    ."You still have {$pending} active job".($pending === 1 ? '' : 's').' in pending or in progress.';
            }

            if ($notes > 0) {
                return 'Resolve '.$notes.' open smart-note alert'.($notes === 1 ? '' : 's')
                    .' when you can; they often unblock customers. Today you have '.$pending.' active job'
                    .($pending === 1 ? '' : 's').' and '.$doneToday.' completed so far.';
            }

            if ($pending === 0 && $created === 0) {
                return 'No active backlog is showing on your board. Good moment to prep tomorrow, tidy job notes, or follow up with customers.';
            }

            return "You are carrying {$pending} active job".($pending === 1 ? '' : 's').", with {$created} created today and {$doneToday} "
                .'marked done today. Work oldest pending or in-progress items first unless a new job is marked urgent.';
        }

        $unapproved = (int) ($ctx['unapproved_today'] ?? 0);
        $resets = (int) ($ctx['pending_reset_count'] ?? 0);
        $followups = (int) ($ctx['followup_count'] ?? 0);
        $jobsToday = (int) ($ctx['jobs_today'] ?? 0);
        $weekDone = (int) ($ctx['jobs_completed_week'] ?? 0);
        $alert = $ctx['division_alert'] ?? null;

        $parts = [];
        if ($unapproved > 0) {
            $parts[] = "{$unapproved} job".($unapproved === 1 ? '' : 's').' from today still need approval before the day is closed out.';
        }
        if ($resets > 0) {
            $parts[] = "{$resets} password reset request".($resets === 1 ? '' : 's').' are waiting in the queue.';
        }
        if ($followups > 0) {
            $parts[] = "{$followups} customer follow-up".($followups === 1 ? '' : 's').' are due within the next week.';
        }

        if (is_array($alert)) {
            $code = (string) ($alert['short_code'] ?? '');
            $cnt = (int) ($alert['pending_count'] ?? 0);
            if ($code !== '' && $cnt > 0) {
                $parts[] = "Division {$code} currently carries the heaviest pending load ({$cnt} jobs).";
            }
        }

        if ($parts === []) {
            return "Operations look steady: {$jobsToday} jobs scheduled or logged today and {$weekDone} completed this week. "
                .'No approval, reset, or follow-up alerts fired from the current thresholds.';
        }

        $tail = " Throughput today shows {$jobsToday} jobs on the board and {$weekDone} completions this week.";

        return implode(' ', $parts).$tail;
    }
}
