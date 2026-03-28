<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CustomerCrmActionRequest;
use App\Http\Requests\CustomerCrmContactLogRequest;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CustomerCrmController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService,
    ) {}

    public function show(Request $request, int $customer): Response|RedirectResponse
    {
        return $this->customerService->showCrm($request, $customer);
    }

    public function action(CustomerCrmActionRequest $request, int $customer): RedirectResponse
    {
        return $this->customerService->handleCrmAction($request, $customer, $request->validated());
    }

    public function contactLog(CustomerCrmContactLogRequest $request, int $customer): SymfonyResponse
    {
        return $this->customerService->contactLog($request, $customer, $request->validated());
    }
}
