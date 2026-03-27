<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerCrmActionRequest extends FormRequest
{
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
            'action' => ['required', 'string', 'in:save_internal_notes,upload_attachment,delete_attachment'],
            'internal_notes' => ['required_if:action,save_internal_notes', 'nullable', 'string', 'max:65535'],
            'crm_file' => ['required_if:action,upload_attachment', 'file', 'max:8192'],
            'attachment_id' => ['required_if:action,delete_attachment', 'integer', 'min:1'],
        ];
    }
}
