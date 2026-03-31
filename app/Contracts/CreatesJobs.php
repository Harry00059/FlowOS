<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Http\Request;

interface CreatesJobs
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array{id: int, short_code: string, service_type: string, show_post_create_modal: bool}
     */
    public function create(Request $request, int $employeeId, array $validated): array;
}
