<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCpInvoiceRequest extends FormRequest
{
    /** @var list<string> */
    public const PAYMENT_MODES = ['cash', 'gpay', 'gpay_sir', 'credit', 'mixed', 'neft', 'n_a'];

    /** @var list<string> */
    public const GST_TYPES = ['none', '18_deducted', '18_added'];

    /** @var list<string> */
    public const POST_ACTIONS = ['save', 'print'];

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
            'job_id' => ['nullable', 'integer', 'min:0'],
            'division_id' => ['required', 'integer'],
            'payment_mode' => ['required', 'string', 'in:'.implode(',', self::PAYMENT_MODES)],
            'gst_type' => ['required', 'string', 'in:'.implode(',', self::GST_TYPES)],
            'notes' => ['required', 'string', 'max:65535'],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'printing_cost' => ['required', 'numeric', 'min:0'],
            'customer_cost' => ['required', 'numeric', 'min:0.01'],
            'post_action' => ['required', 'string', 'in:'.implode(',', self::POST_ACTIONS)],
        ];
    }
}
