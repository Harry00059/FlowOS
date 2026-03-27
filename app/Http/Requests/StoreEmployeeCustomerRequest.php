<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\CustomerValidation;
use App\Support\SstValidators;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $m = SstValidators::mobile($this->input('mobile'));
        if ($m !== '') {
            $this->merge(['mobile' => $m]);
        }
        $m2 = $this->input('mobile2');
        if ($m2 !== null && trim((string) $m2) !== '') {
            $n = SstValidators::mobile($m2);
            $this->merge(['mobile2' => $n !== '' ? $n : '']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.CustomerValidation::maxName()],
            'mobile' => ['required', 'string'],
            'mobile2' => ['nullable', 'string'],
            'email' => ['nullable', 'string', 'max:'.CustomerValidation::maxEmail()],
            'address' => ['nullable', 'string', 'max:'.CustomerValidation::maxAddress()],
            'area' => ['nullable', 'string', 'max:'.CustomerValidation::maxArea()],
            'division_id' => ['nullable', 'integer', 'min:0'],
            'site_type' => ['nullable', 'string', Rule::in(CustomerValidation::siteTypes())],
            'notes' => ['nullable', 'string', 'max:65535'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v): void {
            $mob = SstValidators::mobile($this->input('mobile'));
            if ($mob === '') {
                if (trim((string) $this->input('mobile', '')) === '') {
                    $v->errors()->add('mobile', 'Mobile number is required.');
                } else {
                    $v->errors()->add('mobile', 'Mobile number must be 10 digits (with or without 91 prefix).');
                }
            }
            $email = trim((string) $this->input('email', ''));
            if ($email !== '' && SstValidators::email($email) === '') {
                $v->errors()->add('email', 'Please enter a valid email address.');
            }
            $m2r = $this->input('mobile2');
            if ($m2r !== null && trim((string) $m2r) !== '') {
                $n = SstValidators::mobile($m2r);
                if ($n === '') {
                    $v->errors()->add('mobile2', 'Alternate mobile must be 10 digits when provided.');
                }
            }
        });
    }
}
