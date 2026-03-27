<?php

declare(strict_types=1);

namespace App\Http\Requests;

class UpdateEmployeeCustomerRequest extends StoreEmployeeCustomerRequest
{
    // Same validation rules as create; division defaults come from existing record in controller/service if needed.
}
