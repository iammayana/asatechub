<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeliveryProblemRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route controller enforces authorizeOrderAccess (owner/sales/customer ownership or valid guest token)
        return true;
    }

    public function rules(): array
    {
        return [
            'problem_type' => [
                'required',
                'string',
                'in:wrong_item,damaged_item,order_not_received,missing_item,collection_issue,other',
            ],
            'affected_order_item_id' => ['nullable', 'integer'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'raw_guest_token' => ['nullable', 'string'],
            'evidence_files' => ['nullable', 'array', 'max:3'],
            'evidence_files.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'problem_type.required' => 'Please select what happened with your delivery or collection.',
            'problem_type.in' => 'Selected delivery problem category is invalid.',
            'description.required' => 'Please describe the issue in detail so our team can assist you.',
            'description.min' => 'Please provide at least 10 characters describing the issue.',
            'evidence_files.max' => 'You can upload up to 3 evidence files.',
            'evidence_files.*.mimes' => 'Evidence files must be JPG, PNG, or PDF.',
            'evidence_files.*.max' => 'Each evidence file must not exceed 5MB.',
        ];
    }
}
