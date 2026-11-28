<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RecordFulfilmentDelayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'delay_reason' => [
                'required',
                'string',
                'in:stock_picking,courier_transport,customer_unavailable,weather_road,other',
            ],
            'delay_new_eta' => ['required', 'date'],
            'delay_customer_message' => ['required', 'string', 'min:10', 'max:1500'],
            'internal_note' => ['nullable', 'string', 'max:1500', 'required_if:delay_reason,other'],
        ];
    }

    public function messages(): array
    {
        return [
            'delay_reason.required' => 'Please select a delay reason.',
            'delay_reason.in' => 'Selected delay reason is not recognized.',
            'delay_new_eta.required' => 'A revised estimated delivery/collection date (ETA) is mandatory for delayed orders.',
            'delay_customer_message.required' => 'A factual customer-facing message explaining the delay is required.',
            'delay_customer_message.min' => 'Customer message must be at least 10 characters.',
            'internal_note.required_if' => 'An internal explanation note is required when selecting Other as the delay reason.',
        ];
    }
}
