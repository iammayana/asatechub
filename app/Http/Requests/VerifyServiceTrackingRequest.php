<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyServiceTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Public access: identity matching validated in controller
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'regex:/^SRV-\d{4}-\d{4,}$/'],
            'contact' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.regex' => 'The service reference format is invalid (expected format: SRV-YYYY-XXXX).',
            'contact.required' => 'Please provide the customer email address or phone number used during booking.',
        ];
    }
}
