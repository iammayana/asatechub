<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class RejectServicePaymentEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => [
                'required',
                'string',
                'in:amount_mismatch,transfer_not_found,receipt_unclear,wrong_reference',
            ],
            'staff_rejection_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rejection_reason.required' => 'Please select a valid rejection reason.',
            'rejection_reason.in' => 'Rejection reason must be one of: amount_mismatch, transfer_not_found, receipt_unclear, or wrong_reference.',
        ];
    }
}
