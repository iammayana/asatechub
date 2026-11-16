<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServiceEstimateItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateServiceEstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'notes_to_customer' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['required', 'string', Rule::in(ServiceEstimateItem::TYPES)],
            'items.*.description' => ['required', 'string', 'min:2', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.unit_price_kobo' => ['required', 'integer', 'min:0'],
            'items.*.is_absorbed_diagnosis' => ['nullable', 'boolean'],
        ];
    }
}
