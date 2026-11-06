<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ApproveRestockRequest extends FormRequest
{
    /**
     * SENSITIVE SECURITY BOUNDARY (PO-P2-02):
     * Approving physical stock deliveries is strictly restricted to active Owner staff.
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
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
