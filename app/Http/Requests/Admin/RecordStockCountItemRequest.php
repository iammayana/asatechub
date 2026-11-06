<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\StockCountItem;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordStockCountItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isSales() || $user->isOwner());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'counted_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason_code' => ['nullable', 'string', Rule::in(StockCountItem::REASONS)],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'A valid product is required.',
            'counted_quantity.required' => 'Please enter the physical count.',
            'counted_quantity.min' => 'Counted quantity cannot be negative.',
            'reason_code.in' => 'Selected discrepancy reason is invalid.',
        ];
    }
}
