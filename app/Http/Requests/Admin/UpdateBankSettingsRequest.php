<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBankSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role?->name === 'owner';
    }

    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_name.required' => 'Official receiving bank name is required.',
            'account_name.required' => 'Official account name is required.',
            'account_number.required' => '10-digit NUBAN account number is required.',
            'account_number.regex' => 'Account number must be a valid 10-digit Nigerian NUBAN.',
        ];
    }
}
