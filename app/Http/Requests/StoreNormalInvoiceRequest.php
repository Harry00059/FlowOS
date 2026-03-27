<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreNormalInvoiceRequest extends FormRequest
{
    /** @var list<string> */
    public const PAYMENT_MODES = ['cash', 'gpay', 'gpay_sir', 'credit', 'mixed', 'neft', 'n_a'];

    /** @var list<string> */
    public const ITEM_SOURCES = ['vendor', 'exchange', 'stock'];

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
            'edit_invoice_id' => ['nullable', 'integer', 'min:0'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'division_id' => ['required', 'integer', 'min:1'],
            'job_id' => ['nullable', 'integer', 'min:0'],
            'payment_mode' => ['required', 'string', 'in:'.implode(',', self::PAYMENT_MODES)],
            'gst_type' => ['required', 'string', 'in:'.implode(',', self::GST_TYPES)],
            'notes' => ['nullable', 'string', 'max:65535'],
            'amount_paid' => ['nullable', 'numeric', 'min:0'],
            'confirm_duplicate_today' => ['sometimes', 'boolean'],
            'post_action' => ['required', 'string', 'in:'.implode(',', self::POST_ACTIONS)],
            'item_name' => ['required', 'array', 'min:1'],
            'item_name.*' => ['nullable', 'string', 'max:500'],
            'item_qty' => ['required', 'array'],
            'item_qty.*' => ['nullable', 'integer', 'min:1'],
            'item_vendor' => ['required', 'array'],
            'item_vendor.*' => ['nullable', 'numeric', 'min:0'],
            'item_selling' => ['required', 'array'],
            'item_selling.*' => ['nullable', 'numeric', 'min:0'],
            'item_source' => ['required', 'array'],
            'item_source.*' => ['nullable', 'string', 'in:'.implode(',', self::ITEM_SOURCES)],
        ];
    }
}
