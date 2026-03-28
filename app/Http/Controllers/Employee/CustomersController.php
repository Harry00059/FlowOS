<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeCustomerRequest;
use App\Http\Requests\UpdateEmployeeCustomerRequest;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

class CustomersController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService,
    ) {}

    /**
     * Legacy entry: forwards to the add-customer form with the same query string as customers/add.php.
     */
    public function addRedirect(Request $request): RedirectResponse
    {
        $to = route('employee.customers.create');
        $qs = $request->getQueryString();
        if ($qs !== null && $qs !== '') {
            $to .= '?'.$qs;
        }

        return redirect()->to($to);
    }

    public function create(): View
    {
        return $this->customerService->employeeDirectoryCreateView();
    }

    public function store(StoreEmployeeCustomerRequest $request): RedirectResponse
    {
        return $this->customerService->employeeDirectoryStore($request, $request->validated());
    }

    public function edit(int $customer): InertiaResponse|RedirectResponse
    {
        return $this->customerService->employeeDirectoryEditView($customer);
    }

    public function update(UpdateEmployeeCustomerRequest $request, int $customer): RedirectResponse
    {
        return $this->customerService->employeeDirectoryUpdate($request, $customer, $request->validated());
    }
}
