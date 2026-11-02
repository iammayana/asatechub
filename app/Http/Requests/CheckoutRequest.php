<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Guest and customer both permitted
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:50'],
            'fulfilment_type' => ['required', 'string', 'in:delivery,collection'],
            'delivery_address' => ['required_if:fulfilment_type,delivery', 'nullable', 'string', 'max:500'],
            'delivery_city' => ['nullable', 'string', 'max:100'],
            'delivery_state' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * Custom messages for validation.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Your cart is empty. Please add products to proceed.',
            'items.min' => 'Your cart must contain at least one item.',
            'customer_name.required' => 'Please provide your full name for order identification.',
            'customer_email.required' => 'Please provide a valid email address to receive bank instructions and receipts.',
            'customer_phone.required' => 'Please provide a contact phone number.',
            'fulfilment_type.required' => 'Please select whether you want delivery or in-store collection.',
            'delivery_address.required_if' => 'A delivery address is required when delivery is selected.',
        ];
    }
}
