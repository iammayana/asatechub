<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\WorkshopPart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkshopPartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:50', Rule::unique('workshop_parts', 'part_number')],
            'compatibility_notes' => ['nullable', 'string'],
            'category' => ['required', 'string', Rule::in(WorkshopPart::CATEGORIES)],
            'unit_of_measure' => ['nullable', 'string', 'max:50'],
            'on_hand' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'cost_price_kobo' => ['nullable', 'integer', 'min:0'],
            'selling_price_kobo' => ['nullable', 'integer', 'min:0'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }
}
