<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\FlowOsInternalApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeCustomerRequest;
use App\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class CustomerController extends Controller
{
    public function store(StoreEmployeeCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        $response = $customerService->employeeDirectoryStore($request, $request->validated());

        if (! $response instanceof RedirectResponse) {
            return FlowOsInternalApiResponse::error('Unexpected response.', 500);
        }

        $session = $request->session();
        $newId = $session->get('new_customer_id');
        if ($newId !== null) {
            return FlowOsInternalApiResponse::success([
                'customer_id' => (int) $newId,
                'message' => (string) ($session->get('success') ?? 'Customer saved successfully.'),
            ]);
        }

        if ($session->has('error')) {
            return FlowOsInternalApiResponse::error((string) $session->get('error'), 422);
        }

        $validationMsg = FlowOsInternalApiResponse::firstSessionValidationMessage($request);
        if ($validationMsg !== null) {
            return FlowOsInternalApiResponse::error($validationMsg, 422);
        }

        return FlowOsInternalApiResponse::error('Could not save customer.', 422);
    }
}
