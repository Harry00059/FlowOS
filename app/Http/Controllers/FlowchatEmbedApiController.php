<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\FlowchatEmbedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * JSON API for embedded FlowChat (legacy flowchat.php actions).
 */
final class FlowchatEmbedApiController extends Controller
{
    public function __invoke(Request $request, FlowchatEmbedService $svc): JsonResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $payload = $request->json()->all();
        if ($payload === []) {
            $payload = $request->all();
        }

        $action = trim((string) ($payload['action'] ?? ''));
        $threadId = (int) ($payload['thread_id'] ?? 0);

        if ($threadId <= 0) {
            return ApiResponse::error('Invalid thread.', 422);
        }

        if (! $svc->userCanAccessThread($user, $threadId)) {
            return ApiResponse::error('Not allowed.', 403);
        }

        if ($action === 'get_messages') {
            $limit = (int) ($payload['limit'] ?? 30);

            return ApiResponse::success([
                'messages' => $svc->getMessages($threadId, $limit > 0 ? $limit : 30),
            ]);
        }

        if ($action === 'send_message') {
            $msg = trim((string) ($payload['message'] ?? ''));
            $rateKey = sprintf('flowchat:send:%d:%d', (int) $user->id, $threadId);
            if (RateLimiter::tooManyAttempts($rateKey, 6)) {
                return ApiResponse::error('Rate limit exceeded. Please slow down.', 429);
            }
            RateLimiter::hit($rateKey, 1);

            $dedupeKey = sprintf('flowchat:dup:%d:%d:%s', (int) $user->id, $threadId, sha1(mb_strtolower($msg)));
            if (Cache::has($dedupeKey)) {
                return ApiResponse::error('Duplicate message blocked.', 429);
            }
            Cache::put($dedupeKey, true, now()->addSeconds(8));

            $err = $svc->sendMessage($threadId, $user, $msg);

            return $err !== null
                ? ApiResponse::error($err, 422)
                : ApiResponse::success([], 'Message sent.');
        }

        if ($action === 'mark_read') {
            $mid = (int) ($payload['message_id'] ?? 0);
            $svc->markRead($threadId, $user, $mid);

            return ApiResponse::success([], 'Marked read.');
        }

        return ApiResponse::error('Unknown action.', 422);
    }
}
