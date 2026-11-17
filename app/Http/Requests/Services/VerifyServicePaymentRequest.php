<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class VerifyServicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Enforced in ServicePaymentVerificationService (Owner or Sales)
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'staff_attestation' => ['required', 'boolean', 'accepted'],
            'receiving_bank_name' => ['required', 'string', 'max:100'],
            'receiving_account_number' => ['required', 'string', 'max:50'],
            'bank_transaction_id' => ['required', 'string', 'max:100'],
            'verified_amount_kobo' => ['required', 'integer', 'min:100'],
            'staff_note' => ['nullable', 'string', 'max:1000'],
            'payment_evidence_id' => ['nullable', 'integer', 'exists:service_payment_evidence,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'staff_attestation.accepted' => 'Staff must explicitly attest that they independently inspected the official receiving bank portal or statement to confirm funds.',
            'receiving_bank_name.required' => 'Receiving bank name is required.',
            'receiving_account_number.required' => 'Receiving account number is required.',
            'bank_transaction_id.required' => 'Official bank transaction identifier is required.',
            'verified_amount_kobo.required' => 'Verified amount in kobo is required.',
            'verified_amount_kobo.min' => 'Verified amount must be at least ₦1.00 (100 kobo).',
        ];
    }
}
