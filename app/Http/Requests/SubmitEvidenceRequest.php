<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Ownership authorization enforced in PaymentEvidenceService
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'transfer_reference' => ['required', 'string', 'max:100'],
            'amount_declared_kobo' => ['required', 'integer', 'min:100'],
            'receipt_file' => ['nullable', 'file', 'max:5120', 'mimes:jpeg,jpg,png,pdf'],
            'raw_guest_token' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transfer_reference.required' => 'Please provide the bank transfer reference or narration.',
            'amount_declared_kobo.required' => 'Please declare the exact amount transferred.',
            'amount_declared_kobo.min' => 'Declared amount must be a positive integer.',
            'receipt_file.max' => 'Receipt file exceeds the provisional 5MB technical limit.',
            'receipt_file.mimes' => 'Receipt must be a JPG, PNG, or PDF document.',
        ];
    }
}
