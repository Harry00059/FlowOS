<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Employee;
use App\Services\GeneralJobViewService;
use App\Services\Kairon\Commands\PersistJobAiSummaryCommand;
use App\Services\Kairon\KaironExecutionSeal;
use App\Services\Kairon\KaironGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Generate or regenerate AI final job summary from timeline (legacy ai_final_job_description.php).
 */
final class JobAiFinalSummaryController extends Controller
{
    public function __invoke(Request $request, int $job, GeneralJobViewService $svc, KaironGate $kaironGate, KaironExecutionSeal $kaironSeal): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $jobRow = $svc->loadJob($job);
        if ($jobRow === null || ! $svc->isGeneralJob($jobRow)) {
            return ApiResponse::error('Job not found.', 404);
        }

        if (! $svc->userCanView($jobRow, $user)) {
            return ApiResponse::error('Not allowed.', 403);
        }

        $status = strtolower(trim((string) ($jobRow->status ?? '')));
        if (! in_array($status, ['completed', 'delivered'], true)) {
            return ApiResponse::error(
                'AI summary is only available when the job is Completed or Delivered.',
                422
            );
        }

        if (! Schema::hasColumn('jobs', 'ai_final_description')) {
            return ApiResponse::error('AI summary column is not available on this database.', 503);
        }

        $regenerate = $request->boolean('regenerate');
        $existing = trim((string) ($jobRow->ai_final_description ?? ''));
        $hasDesc = $existing !== '';

        $regenUsed = false;
        if (Schema::hasColumn('jobs', 'ai_final_regen_used')) {
            $regenUsed = (int) ($jobRow->ai_final_regen_used ?? 0) === 1;
        }

        if ($regenerate && $status === 'delivered') {
            return ApiResponse::error('Summary cannot be regenerated after delivery.', 422);
        }

        if ($regenerate && $hasDesc && $regenUsed) {
            return ApiResponse::error('Regeneration has already been used for this job.', 422);
        }

        if (! $regenerate && $hasDesc) {
            return ApiResponse::success([
                'description' => $existing,
                'cached' => true,
            ], 'Cached summary.');
        }

        $key = (string) config('services.openai.key', env('OPENAI_API_KEY', ''));
        if ($key === '') {
            return ApiResponse::error('AI is not configured (set OPENAI_API_KEY).', 503);
        }

        $timelineBlob = $svc->timelineForAiPrompt($job);
        $jobDesc = trim((string) ($jobRow->description ?? ''));
        $jobNumber = (string) ($jobRow->job_number ?? '');
        $customer = (string) ($jobRow->customer_name ?? '');

        $context = "Job: {$jobNumber}\nCustomer: {$customer}\n";
        if ($jobDesc !== '') {
            $context .= "Original intake description:\n{$jobDesc}\n\n";
        }
        $context .= "Timeline (chronological):\n".($timelineBlob !== '' ? $timelineBlob : '(no timeline entries)');

        $prompt = 'Write a professional 2–4 sentence narrative summarizing what actually happened on this job, based on the timeline and intake. '
            .'Do not repeat the intake verbatim; synthesize outcomes, key work, and status. Plain English, no markdown, no bullet list.';

        try {
            $response = Http::withToken($key)
                ->timeout(90)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'messages' => [
                        ['role' => 'system', 'content' => 'You write concise job closure summaries for a field-service business.'],
                        ['role' => 'user', 'content' => $context."\n\n".$prompt],
                    ],
                    'temperature' => 0.45,
                ]);
        } catch (\Throwable $e) {
            return ApiResponse::error('AI request failed: '.$e->getMessage(), 502);
        }

        if (! $response->successful()) {
            return ApiResponse::error(
                'AI error: '.$response->body(),
                $response->status() >= 400 ? $response->status() : 502
            );
        }

        $description = trim((string) ($response->json('choices.0.message.content') ?? ''));
        if ($description === '') {
            return ApiResponse::error('Empty AI response.', 502);
        }

        $upd = ['ai_final_description' => $description];
        if (Schema::hasColumn('jobs', 'updated_at')) {
            $upd['updated_at'] = now();
        }
        if ($regenerate && Schema::hasColumn('jobs', 'ai_final_regen_used')) {
            $upd['ai_final_regen_used'] = 1;
        }

        $persist = new PersistJobAiSummaryCommand((int) $user->id, $job, $regenerate);
        $kDecision = $kaironGate->approve($persist);
        if (! $kDecision->isApproved()) {
            return ApiResponse::error(
                $kDecision->reason !== '' ? $kDecision->reason : 'Blocked by Kairon.',
                403
            );
        }

        $kaironSeal->runAuthorized(static function () use ($job, $upd): void {
            DB::table('jobs')->where('id', $job)->update($upd);
        });

        return ApiResponse::success([
            'description' => $description,
            'cached' => false,
        ], 'Summary generated.');
    }
}
