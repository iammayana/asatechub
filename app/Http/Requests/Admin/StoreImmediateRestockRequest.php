<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreImmediateRestockRequest extends FormRequest
{
    /**
     * SENSITIVE SECURITY BOUNDARY (PO-P2-02):
     * Immediate stock receiving is strictly restricted to active Owner staff.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isOwner();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'delivery_reference' => ['nullable', 'string', 'max:100'],
            'supplier_cost_naira' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Please select a valid product to restock.',
            'product_id.exists' => 'The selected product does not exist.',
            'quantity.required' => 'Please enter the received quantity.',
            'quantity.min' => 'Restock quantity must be at least 1 unit.',
            'quantity.max' => 'Restock quantity cannot exceed 100,000 units in a single receipt.',
        ];
    }
}
