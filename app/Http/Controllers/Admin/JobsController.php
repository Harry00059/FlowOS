<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\JobService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JobsController extends Controller
{
    public function __construct(
        private readonly JobService $jobService,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Jobs/Index', $this->jobService->adminJobIndexInertiaProps($request));
    }
}
