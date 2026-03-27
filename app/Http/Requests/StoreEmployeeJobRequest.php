<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeJobRequest extends FormRequest
{
    /** @var list<string> */
    public const PAYMENT_MODES = ['pending', 'cash', 'gpay', 'gpay_sir', 'neft', 'n_a', 'credit'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'min:1'],
            'division_id' => ['required', 'integer', 'min:1'],
            'assigned_to' => ['nullable', 'integer', 'min:0'],
            'service_type' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'priority' => ['required', Rule::in(['normal', 'high', 'urgent'])],
            'payment_mode' => ['required', Rule::in(self::PAYMENT_MODES)],
            'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'total_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_paid' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
