<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class RecordItemPickRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer', 'exists:order_items,id'],
            'picked_quantity' => ['required', 'integer', 'min:0'],
        ];
    }
}
