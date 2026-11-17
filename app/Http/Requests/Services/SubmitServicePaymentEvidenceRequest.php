<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class SubmitServicePaymentEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Detailed ownership/guest session checked in ServicePaymentEvidenceService
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'receipt_file' => ['required', 'file', 'max:5120', 'mimes:jpeg,jpg,png,pdf'],
            'transfer_reference' => ['nullable', 'string', 'max:100'],
            'amount_declared_kobo' => ['required', 'integer', 'min:100'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt_file.required' => 'Please upload a bank transfer receipt or payment screenshot.',
            'receipt_file.file' => 'Uploaded payment proof must be a valid file.',
            'receipt_file.max' => 'Receipt file exceeds the 5MB technical limit.',
            'receipt_file.mimes' => 'Receipt file must be a JPG, PNG, or PDF document.',
            'amount_declared_kobo.required' => 'Please declare the exact amount transferred in kobo.',
            'amount_declared_kobo.min' => 'Declared amount must be a positive amount.',
        ];
    }
}
