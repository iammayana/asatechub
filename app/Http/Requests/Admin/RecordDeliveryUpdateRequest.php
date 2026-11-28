<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RecordDeliveryUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'update_type' => ['required', 'string', 'in:transit_update,failed_attempt,resume_delay'],
            'customer_message' => ['required', 'string', 'min:5', 'max:1500'],
            'internal_note' => ['nullable', 'string', 'max:1500'],
            'promised_eta' => ['nullable', 'date', 'required_if:update_type,failed_attempt'],
            'failure_reason' => [
                'nullable',
                'string',
                'max:150',
                'required_if:update_type,failed_attempt',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'promised_eta.required_if' => 'Next delivery attempt ETA is required when recording a failed delivery attempt.',
            'failure_reason.required_if' => 'A failure reason is required when recording a failed delivery attempt.',
        ];
    }
}
