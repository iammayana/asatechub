<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RejectRestockRequest extends FormRequest
{
    /**
     * SENSITIVE SECURITY BOUNDARY (PO-P2-02):
     * Rejecting physical restock deliveries is strictly restricted to active Owner staff.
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
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'A detailed rejection reason is mandatory when declining incoming delivery stock.',
            'reason.min' => 'The rejection reason must be at least 3 characters.',
        ];
    }
}
