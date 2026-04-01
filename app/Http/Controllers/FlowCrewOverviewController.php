<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Lyra\LyraOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FlowCrewOverviewController extends Controller
{
    public function __construct(
        private readonly LyraOverviewService $overview,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->overview->build($request));
    }
}
