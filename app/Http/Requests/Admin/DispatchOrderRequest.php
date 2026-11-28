<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class DispatchOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'courier_name' => ['required', 'string', 'max:150'],
            'courier_tracking_reference' => ['nullable', 'string', 'max:150'],
            'promised_eta' => ['nullable', 'date'],
            'customer_message' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
