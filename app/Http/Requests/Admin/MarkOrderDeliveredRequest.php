<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class MarkOrderDeliveredRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],
            'received_by_name' => ['nullable', 'string', 'max:150'],
            'customer_message' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'delivered_at.required' => 'Delivered date and time are required when marking an order delivered.',
            'delivered_at.before_or_equal' => 'Delivered date/time cannot be in the future.',
        ];
    }
}
