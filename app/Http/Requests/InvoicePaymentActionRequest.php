<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InvoicePaymentActionRequest extends FormRequest
{
    /** @var list<string> */
    public const PAYMENT_MODES = ['cash', 'gpay', 'gpay_sir', 'credit', 'neft', 'n_a'];

    /** @var list<string> */
    public const PAYMENT_TYPES = ['full', 'partial', 'advance'];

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
            'action' => ['required', 'string', 'in:bulk_mark_paid,record_payment'],
            'ids' => [
                Rule::requiredIf(
                    $this->input('action') === 'bulk_mark_paid'
                        && ! filter_var($this->input('all_matching'), FILTER_VALIDATE_BOOLEAN)
                ),
                'string',
            ],
            'all_matching' => ['sometimes', 'boolean'],
            'filters' => ['nullable', 'required_if:all_matching,true', 'array'],
            'invoice_id' => ['required_if:action,record_payment', 'integer', 'min:1'],
            'amount' => ['required_if:action,record_payment', 'numeric', 'min:0.01'],
            'payment_mode' => ['required_if:action,record_payment', 'string', 'in:'.implode(',', self::PAYMENT_MODES)],
            'payment_type' => ['required_if:action,record_payment', 'string', 'in:'.implode(',', self::PAYMENT_TYPES)],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ];
    }
}
