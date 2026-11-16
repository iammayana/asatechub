<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class CustomerEstimateDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Public token-validated request
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,decline'],
            'decline_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
