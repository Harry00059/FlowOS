<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportsController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    public function index(Request $request): Response
    {
        $data = $this->reportService->buildIndexViewData($request);
        unset($data['money']);
        unset($data['adminNav']);
        $data['reportsIndexPath'] = route('admin.reports.index', [], false);

        return Inertia::render(
            'Admin/Reports/Index',
            json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)
        );
    }
}
