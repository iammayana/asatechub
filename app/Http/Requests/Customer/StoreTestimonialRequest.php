<?php

declare(strict_types=1);

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class StoreTestimonialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isCustomer();
    }

    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:255'],
            'organisation' => ['nullable', 'string', 'max:255'],
            'product_or_service' => ['required', 'string', 'max:500'],
            'testimonial_text' => ['required', 'string', 'max:3000'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'permission_granted' => ['required', 'accepted'],
        ];
    }
}
