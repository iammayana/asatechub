<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RecordDamageWriteOffRequest extends FormRequest
{
    /**
     * SENSITIVE SECURITY BOUNDARY:
     * Damage write-offs directly reduce physical inventory on-hand and are restricted strictly to Owner.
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
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Please select the damaged product.',
            'product_id.exists' => 'The selected product does not exist.',
            'quantity.required' => 'Please specify the quantity to write off.',
            'quantity.min' => 'Write-off quantity must be at least 1 unit.',
            'reason.required' => 'An auditable reason note is required for damage write-offs.',
        ];
    }
}
