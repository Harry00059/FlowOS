<?php

namespace App\Http\Controllers\Employee;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\VoiceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * JSON endpoints for AI / voice helpers on employee screens.
 */
class AiAssistController extends Controller
{
    public function quickTips(Request $request): JsonResponse
    {
        $deny = $this->voiceGate($request);
        if ($deny !== null) {
            return $deny;
        }

        $request->validate([
            'jobs_today' => ['sometimes', 'numeric'],
            'urgent_count' => ['sometimes', 'numeric'],
            'done_today' => ['sometimes', 'numeric'],
            'next_job_number' => ['sometimes', 'string', 'max:64'],
            'next_job_customer' => ['sometimes', 'string', 'max:255'],
            'next_job_service' => ['sometimes', 'string', 'max:255'],
        ]);

        return ApiResponse::success(['tip' => null]);
    }

    public function jobSummary(Request $request): JsonResponse
    {
        $deny = $this->voiceGate($request);
        if ($deny !== null) {
            return $deny;
        }

        $request->validate([
            'job_number' => ['sometimes', 'string', 'max:64'],
            'customer_name' => ['sometimes', 'string', 'max:255'],
            'service_type' => ['sometimes', 'string', 'max:255'],
            'area' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'max:64'],
            'priority' => ['sometimes', 'string', 'max:32'],
        ]);

        return ApiResponse::success(['summary' => null]);
    }

    public function suggestions(Request $request): JsonResponse
    {
        $deny = $this->voiceGate($request);
        if ($deny !== null) {
            return $deny;
        }

        $request->validate([
            'jobs_by_area' => ['sometimes', 'array'],
        ]);

        return ApiResponse::success(['suggestion' => null]);
    }

    /**
     * Multipart audio → text (OpenAI Whisper when OPENAI_API_KEY is set).
     */
    public function voiceTranscribe(Request $request): JsonResponse
    {
        $deny = $this->voiceGate($request);
        if ($deny !== null) {
            return $deny;
        }

        $request->validate([
            'audio' => ['required', 'file', 'max:25600'],
        ]);

        $key = (string) config('services.openai.key', env('OPENAI_API_KEY', ''));
        if ($key === '') {
            return ApiResponse::error('Voice transcription is not configured (set OPENAI_API_KEY).', 503);
        }

        $file = $request->file('audio');
        if ($file === null) {
            return ApiResponse::error('No audio file.', 422);
        }

        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return ApiResponse::error('Could not read upload.', 422);
        }

        $filename = $file->getClientOriginalName() ?: 'recording.webm';

        try {
            $response = Http::withToken($key)
                ->timeout(120)
                ->attach('file', file_get_contents($path), $filename)
                ->post('https://api.openai.com/v1/audio/transcriptions', [
                    'model' => 'whisper-1',
                ]);
        } catch (\Throwable $e) {
            return ApiResponse::error('Transcription request failed: '.$e->getMessage(), 502);
        }

        if (! $response->successful()) {
            return ApiResponse::error(
                'Transcription failed: '.$response->body(),
                $response->status() >= 400 ? $response->status() : 502
            );
        }

        $text = (string) ($response->json('text') ?? '');

        return ApiResponse::success(['text' => $text], 'Transcribed.');
    }

    /**
     * Generate a short job description from service type + division context.
     */
    public function jobDescription(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $validated = $request->validate([
            'service_type' => ['required', 'string', 'max:255'],
            'division' => ['nullable', 'string', 'max:8'],
            'area' => ['nullable', 'string', 'max:255'],
        ]);

        $key = (string) config('services.openai.key', env('OPENAI_API_KEY', ''));
        if ($key === '') {
            return ApiResponse::error('AI description is not configured (set OPENAI_API_KEY).', 503);
        }

        $division = strtoupper(trim((string) ($validated['division'] ?? 'GC')));
        $service = trim($validated['service_type']);
        $area = trim((string) ($validated['area'] ?? ''));

        $prompt = 'Write a concise job description (2–4 sentences) for a field service business. '
            ."Division: {$division}. Service type: {$service}.";
        if ($area !== '') {
            $prompt .= " Customer area / locality: {$area}.";
        }
        $prompt .= ' Use plain English; no markdown.';

        try {
            $response = Http::withToken($key)
                ->timeout(60)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'messages' => [
                        ['role' => 'system', 'content' => 'You help write clear job intake notes for technicians.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.6,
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

        $description = (string) ($response->json('choices.0.message.content') ?? '');
        $description = trim($description);

        if ($description === '') {
            return ApiResponse::error('Empty AI response.', 502);
        }

        return ApiResponse::success(['description' => $description], 'Generated.');
    }

    /**
     * Short smart-note suggestion for job sheet (OpenAI when configured).
     */
    public function smartNoteSuggest(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Unauthorized.', 403);
        }

        $request->validate([
            'job_number' => ['nullable', 'string', 'max:64'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'service_type' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:64'],
            'note_type' => ['nullable', 'string', 'max:32'],
        ]);

        $key = (string) config('services.openai.key', env('OPENAI_API_KEY', ''));
        if ($key === '') {
            return ApiResponse::error('AI is not configured (set OPENAI_API_KEY).', 503);
        }

        $jn = (string) ($request->input('note_type') ?? 'customer');
        $prompt = 'Write one short internal note (1–3 sentences, plain English, no markdown) for a field-service job. '
            .'Context — Job #: '.(string) ($request->input('job_number') ?? '').'; '
            .'Customer: '.(string) ($request->input('customer_name') ?? '').'; '
            .'Service: '.(string) ($request->input('service_type') ?? '').'; '
            .'Status: '.(string) ($request->input('status') ?? '').'; '
            .'Note category: '.$jn.'. '
            .'Focus on actionable, professional wording.';

        try {
            $response = Http::withToken($key)
                ->timeout(45)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('services.openai.model', 'gpt-4o-mini'),
                    'messages' => [
                        ['role' => 'system', 'content' => 'You write concise technician notes for CRM job sheets.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.5,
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

        $note = trim((string) ($response->json('choices.0.message.content') ?? ''));
        if ($note === '') {
            return ApiResponse::error('Empty AI response.', 502);
        }

        return ApiResponse::success(['note' => $note], 'Generated.');
    }

    private function voiceGate(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Employee) {
            return ApiResponse::error('Voice access not allowed.', 403);
        }
        if (! VoiceAccess::forUser($user)) {
            return ApiResponse::error('Voice access not allowed.', 403);
        }

        return null;
    }
}
