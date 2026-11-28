<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use App\Models\CustomerAddress;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var CustomerAddress|null $address */
        $address = $this->route('address');

        return $user !== null
            && $user->is_active
            && $user->isCustomer()
            && $address !== null
            && $address->user_id === $user->id;
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:2', 'max:60'],
            'full_address' => ['required', 'string', 'min:8', 'max:500'],
            'delivery_phone' => ['required', 'string', 'regex:/^(\+234|0)[789][01]\d{8}$/', 'max:30'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'label.required' => 'Please enter a short label (e.g., Home or Office).',
            'full_address.required' => 'Please enter the full delivery street address.',
            'full_address.min' => 'Please provide a complete street address and area/landmark.',
            'delivery_phone.required' => 'Please provide a phone number for delivery coordination.',
            'delivery_phone.regex' => 'Please enter a valid Nigerian phone number (e.g., 08012345678 or +2348012345678).',
        ];
    }
}
