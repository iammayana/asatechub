<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ExecuteProductHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (!$user) {
            return false;
        }

        if ($this->boolean('is_owner_override')) {
            return $user->isOwner();
        }

        return $user->isOwner() || $user->isSales();
    }

    public function rules(): array
    {
        return [
            'collector_name' => ['required', 'string', 'max:255'],
            'collector_phone' => ['required', 'string', 'max:50'],
            'collector_relationship' => ['nullable', 'string', 'max:100'],
            'id_type_presented' => ['nullable', 'string', 'max:100', 'required_if:is_owner_override,true'],
            'id_reference_masked' => ['nullable', 'string', 'max:100', 'required_if:is_owner_override,true'],
            'recipient_signature_present' => ['nullable', 'boolean'],
            'is_owner_override' => ['nullable', 'boolean'],
            'owner_override_reason' => ['nullable', 'string', 'min:10', 'required_if:is_owner_override,true'],
            'collection_code' => ['nullable', 'string', 'regex:/^\d{6}$/', 'required_unless:is_owner_override,true'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'collection_code.required_unless' => 'A valid 6-digit collection code is required unless executing an authorized Owner override.',
            'collection_code.regex' => 'The collection code must consist of exactly 6 numeric digits.',
            'owner_override_reason.required_if' => 'A detailed justification (minimum 10 characters) is mandatory for Owner emergency override.',
            'id_type_presented.required_if' => 'The type of government photo ID presented is mandatory for Owner emergency override.',
            'id_reference_masked.required_if' => 'The masked ID reference number is mandatory for Owner emergency override.',
        ];
    }
}
