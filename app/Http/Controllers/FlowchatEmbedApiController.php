<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\Flow\FlowMultiIntentExecutor;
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
    public function __invoke(Request $request, FlowchatEmbedService $svc, FlowMultiIntentExecutor $multiIntentExecutor): JsonResponse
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

            $send = $svc->sendMessageWithFlowAnalysis($threadId, $user, $msg);

            if ($send['error'] !== null) {
                return ApiResponse::error($send['error'], 422);
            }

            $data = [];
            if (is_array($send['flow'])) {
                $data['flow_intent'] = $send['flow'];
            }

            return ApiResponse::success($data, 'Message sent.');
        }

        if ($action === 'confirm_flow_intents') {
            $token = trim((string) ($payload['confirm_token'] ?? ''));
            $messageId = (int) ($payload['message_id'] ?? 0);
            if ($token === '' || $messageId <= 0) {
                return ApiResponse::error('Invalid confirmation.', 422);
            }

            $rateKey = sprintf('flowchat:confirm_intents:%d', (int) $user->id);
            if (RateLimiter::tooManyAttempts($rateKey, 30)) {
                return ApiResponse::error('Too many requests.', 429);
            }
            RateLimiter::hit($rateKey, 60);

            $cached = Cache::pull(sprintf('flowchat:intent_bundle:%d:%s', (int) $user->id, $token));
            if (! is_array($cached) || (int) ($cached['user_id'] ?? 0) !== (int) $user->id) {
                return ApiResponse::error('Confirmation expired.', 422);
            }

            if ((int) ($cached['message_id'] ?? 0) !== $messageId) {
                return ApiResponse::error('Confirmation mismatch.', 422);
            }

            $bundle = $cached['bundle'] ?? null;
            $expectedHash = (string) ($cached['payload_hash'] ?? '');
            if (! is_array($bundle) || $expectedHash === '') {
                return ApiResponse::error('Invalid confirmation payload.', 422);
            }

            try {
                $encoded = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return ApiResponse::error('Invalid confirmation payload.', 422);
            }

            if (! hash_equals($expectedHash, hash('sha256', $encoded))) {
                return ApiResponse::error('Confirmation token is invalid.', 422);
            }

            $intents = $bundle['intents'] ?? [];
            if (! is_array($intents) || $intents === []) {
                return ApiResponse::error('Nothing to confirm.', 422);
            }

            $ctx = $cached['context'] ?? [];
            $ctx = is_array($ctx) ? $ctx : [];
            $ctx['user_id'] = (int) $user->id;
            $ctx['message_id'] = $messageId;

            $flowPack = [
                'parser_raw' => isset($cached['parser_raw']) && is_array($cached['parser_raw']) ? $cached['parser_raw'] : [],
                'normalized' => isset($cached['normalized']) && is_array($cached['normalized']) ? $cached['normalized'] : [],
            ];
            $result = $multiIntentExecutor->executeIntents(
                $user,
                $intents,
                $ctx,
                $request,
                (string) ($cached['user_message'] ?? ''),
                $flowPack
            );

            $out = ['flow_confirm_result' => $result];
            $pr = $cached['parser_raw'] ?? null;
            $norm = $cached['normalized'] ?? null;
            if (is_array($pr) && is_array($norm)) {
                $out['parser_raw'] = $pr;
                $out['normalized'] = $norm;
            }

            return ApiResponse::success($out, 'Confirmed.');
        }

        if ($action === 'mark_read') {
            $mid = (int) ($payload['message_id'] ?? 0);
            $svc->markRead($threadId, $user, $mid);

            return ApiResponse::success([], 'Marked read.');
        }

        return ApiResponse::error('Unknown action.', 422);
    }
}
