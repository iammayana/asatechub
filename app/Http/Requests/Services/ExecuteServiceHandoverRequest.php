<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServiceHandover;
use Illuminate\Foundation\Http\FormRequest;

class ExecuteServiceHandoverRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        return $user !== null && ($user->hasRole('owner') || $user->hasRole('sales'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'collection_code' => ['required', 'string', 'min:6', 'max:12'],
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
                'required_if:collector_type,' . ServiceHandover::COLLECTOR_REPRESENTATIVE,
                'nullable',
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
            'collection_code.required' => 'The collection verification code is required to complete handover.',
            'collector_name.required' => 'The full legal name of the person collecting the hardware is mandatory.',
            'collector_phone.required' => 'A valid phone number for the collector is mandatory.',
            'representative_relationship.required_if' => 'Please specify the relationship between the representative and the customer.',
            'id_type_inspected.required_if' => 'Staff must inspect and record the government ID type presented by the representative.',
            'condition_verified.accepted' => 'You must confirm that the physical condition was inspected against baseline intake notes.',
            'accessories_reconciled.accepted' => 'You must reconcile and confirm that all intake accessories were returned.',
            'power_on_tested.accepted' => 'You must confirm that the device was successfully powered on and tested at the counter.',
            'customer_acknowledged.accepted' => 'The customer/representative must acknowledge physical receipt of the device.',
        ];
    }
}
