<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class VerifyPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && in_array($this->user()->role?->name, ['owner', 'sales'], true);
    }

    public function rules(): array
    {
        $reference = $this->route('reference');
        $order = $reference ? \App\Models\Order::where('reference', $reference)->first() : null;
        $isLegacy = $order && (empty($order->receiving_bank_name) || empty($order->receiving_account_number));

        return [
            'staff_attestation' => ['required', 'accepted'],
            'receiving_bank_name' => ['required', 'string', 'max:100'],
            'receiving_account_number' => ['required', 'string', 'max:30'],
            'bank_transaction_id' => ['required', 'string', 'max:100'],
            'verified_amount_kobo' => ['required', 'integer', 'min:1'],
            'staff_note' => $isLegacy ? ['required', 'string', 'min:5', 'max:1000'] : ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'staff_attestation.accepted' => 'You must explicitly attest that you independently inspected the official receiving bank statement or online portal to verify funds before approving.',
            'receiving_bank_name.required' => 'Official receiving bank name is required.',
            'receiving_account_number.required' => 'Receiving account number is required.',
            'bank_transaction_id.required' => 'Official bank transaction identifier is required.',
            'verified_amount_kobo.required' => 'Verified amount is required.',
            'staff_note.required' => 'A reconciliation note is required documenting how the receiving bank was verified from bank records for this legacy pre-snapshot order.',
        ];
    }
}
