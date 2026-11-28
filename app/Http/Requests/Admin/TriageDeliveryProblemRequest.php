<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class TriageDeliveryProblemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'triage_decision' => ['required', 'string', 'in:redeliver,replace,refund,investigate'],
            'affected_order_item_id' => ['nullable', 'integer'],
            'customer_resolution_note' => ['required', 'string', 'min:10', 'max:1500'],
            'triage_notes' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'triage_decision.required' => 'Please select a triage decision.',
            'triage_decision.in' => 'Invalid triage decision selected.',
            'customer_resolution_note.required' => 'A factual customer-facing update explaining next steps is required.',
            'triage_notes.required' => 'Internal staff triage notes are required for audit traceability.',
        ];
    }
}
