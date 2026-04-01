<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class FlowOracleController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('FlowOS/Oracle', [
            'flowchatCommandUrl' => route('employee.flowchat.command'),
            'flowcrewOverviewUrl' => route('flowcrew.overview'),
            'oraclePageUrl' => url('/flowos/oracle'),
            'flowchatEnabled' => (bool) config('flowchat.enabled', false),
        ]);
    }
}
