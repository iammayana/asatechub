<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServiceHandover;
use Illuminate\Foundation\Http\FormRequest;

class LostCodeHandoverOverrideRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     * Strictly restricted to Owner role.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && $user->hasRole('owner');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'override_reason' => ['required', 'string', 'min:10', 'max:500'],
            'collector_type' => ['required', 'string', 'in:' . ServiceHandover::COLLECTOR_CUSTOMER . ',' . ServiceHandover::COLLECTOR_REPRESENTATIVE],
            'collector_name' => ['required', 'string', 'min:2', 'max:255'],
            'collector_phone' => ['required', 'string', 'min:7', 'max:50'],
            'representative_relationship' => [
                'required_if:collector_type,' . ServiceHandover::COLLECTOR_REPRESENTATIVE,
                'nullable',
                'string',
                'max:100',
            ],
            'id_type_inspected' => [
                'required',
                'string',
                'in:' . implode(',', array_keys(ServiceHandover::ALLOWED_ID_TYPES)),
            ],
            'condition_verified' => ['required', 'boolean', 'accepted'],
            'condition_notes' => ['nullable', 'string', 'max:1000'],
            'accessories_reconciled' => ['required', 'boolean', 'accepted'],
            'accessories_notes' => ['nullable', 'string', 'max:1000'],
            'power_on_tested' => ['required', 'boolean', 'accepted'],
            'customer_acknowledged' => ['required', 'boolean', 'accepted'],
            'handover_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'override_reason.required' => 'A detailed justification is mandatory for an Owner lost-code override.',
            'override_reason.min' => 'Please provide at least 10 characters explaining why the collection code could not be presented.',
            'id_type_inspected.required' => 'Physical government photo ID inspection is mandatory for lost-code overrides.',
            'collector_name.required' => 'The full legal name of the person collecting the hardware is mandatory.',
            'collector_phone.required' => 'A valid phone number for the collector is mandatory.',
        ];
    }
}
