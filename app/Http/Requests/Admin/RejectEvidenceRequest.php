<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RejectEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && in_array($this->user()->role?->name, ['owner', 'sales'], true);
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => [
                'required',
                'string',
                'in:amount_mismatch,transfer_not_found,receipt_unclear,wrong_reference',
            ],
            'staff_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rejection_reason.required' => 'Please choose a valid rejection reason.',
            'rejection_reason.in' => 'Please choose a valid rejection reason: amount_mismatch, transfer_not_found, receipt_unclear, or wrong_reference.',
        ];
    }
}
