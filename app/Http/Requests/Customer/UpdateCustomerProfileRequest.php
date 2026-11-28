<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isCustomer();
    }

    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'phone' => ['required', 'string', 'regex:/^(\+234|0)[789][01]\d{8}$/', 'max:20'],
            'whatsapp_phone' => ['nullable', 'string', 'regex:/^(\+234|0)[789][01]\d{8}$/', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Please enter your full name.',
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'An account with this email address already exists.',
            'phone.required' => 'Please enter your Nigerian mobile phone number.',
            'phone.regex' => 'Please enter a valid Nigerian mobile phone number (e.g., 08012345678 or +2348012345678).',
            'whatsapp_phone.regex' => 'Please enter a valid Nigerian WhatsApp phone number (e.g., 08012345678 or +2348012345678).',
        ];
    }
}
