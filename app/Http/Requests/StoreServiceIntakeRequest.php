<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isOwner() || $user->isSales());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isExisting = $this->filled('service_job_id') || $this->filled('reference');

        return [
            'service_job_id' => ['nullable', 'integer', 'exists:service_jobs,id'],
            'reference' => ['nullable', 'string', 'max:30'],

            // If new intake without prior online booking
            'customer_name' => [$isExisting ? 'nullable' : 'required', 'string', 'max:255'],
            'customer_email' => [$isExisting ? 'nullable' : 'required', 'email', 'max:255'],
            'customer_phone' => [$isExisting ? 'nullable' : 'required', 'string', 'max:50'],
            'category' => [$isExisting ? 'nullable' : 'required', 'string', Rule::in(ServiceJob::CATEGORIES)],
            'device_brand' => [$isExisting ? 'nullable' : 'required', 'string', 'max:100'],
            'device_model' => [$isExisting ? 'nullable' : 'required', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'service_type' => [$isExisting ? 'nullable' : 'required', 'string', Rule::in(ServiceJob::SERVICE_TYPES)],
            'reported_fault' => [$isExisting ? 'nullable' : 'required', 'string', 'max:2000'],
            'accessories_included' => ['nullable', 'string', 'max:500'],

            // Physical condition & intake specifics
            'physical_condition_notes' => ['nullable', 'string', 'max:2000'],
            'accessories_verified' => ['nullable', 'string', 'max:500'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:5120'],

            // Consent and custody verification
            'consent_method' => ['required', 'string', Rule::in(ServiceIntake::CONSENT_METHODS)],
            'staff_attestation_note' => [
                Rule::requiredIf(fn () => $this->input('consent_method') === ServiceIntake::CONSENT_IN_PERSON_VERBAL),
                'nullable',
                'string',
                'max:1000',
            ],
            'device_passcode_provided' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'string', Rule::in([ServiceJob::PRIORITY_STANDARD, ServiceJob::PRIORITY_URGENT])],
        ];
    }
}
