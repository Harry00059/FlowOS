<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\FlowchatEmbedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
