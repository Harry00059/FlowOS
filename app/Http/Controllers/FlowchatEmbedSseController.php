<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\FlowchatEmbedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SSE stream for new FlowChat messages on a thread (legacy sse.php?mode=thread).
 */
final class FlowchatEmbedSseController extends Controller
{
    public function __invoke(Request $request, FlowchatEmbedService $svc): StreamedResponse|JsonResponse
    {
        /** @var Employee|null $user */
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $mode = trim((string) $request->query('mode', ''));
        if ($mode !== 'thread') {
            return ApiResponse::error('Invalid mode.', 422);
        }

        $threadId = (int) $request->query('thread_id', 0);
        $lastId = (int) $request->query('last_id', 0);

        if ($threadId <= 0) {
            return ApiResponse::error('Invalid thread.', 422);
        }

        if (! $svc->userCanAccessThread($user, $threadId)) {
            return ApiResponse::error('Not allowed.', 403);
        }

        if (! Schema::hasTable('flowchat_messages')) {
            return ApiResponse::error('FlowChat unavailable.', 503);
        }

        return response()->stream(function () use ($threadId, $lastId, $svc): void {
            @set_time_limit(0);
            $cur = $lastId;
            $heartbeat = 0;

            while (! connection_aborted()) {
                $next = Cache::remember(
                    "flowchat:sse:next:{$threadId}:{$cur}",
                    now()->addSeconds(1),
                    fn () => DB::table('flowchat_messages')
                        ->where('thread_id', $threadId)
                        ->where('id', '>', $cur)
                        ->orderBy('id')
                        ->first()
                );

                if ($next !== null) {
                    $formatted = $svc->getMessageById((int) $next->id);
                    if ($formatted !== null) {
                        echo 'event: message'."\n";
                        echo 'data: '.json_encode($formatted, JSON_UNESCAPED_UNICODE)."\n\n";
                        if (function_exists('ob_flush')) {
                            @ob_flush();
                        }
                        @flush();
                    }
                    $cur = (int) $next->id;
                    $heartbeat = 0;
                } else {
                    $heartbeat++;
                    // Comment line keeps connection alive (every ~25s)
                    if ($heartbeat >= 12) {
                        echo ': ping '.time()."\n\n";
                        if (function_exists('ob_flush')) {
                            @ob_flush();
                        }
                        @flush();
                        $heartbeat = 0;
                    }
                }

                usleep(4_000_000);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
