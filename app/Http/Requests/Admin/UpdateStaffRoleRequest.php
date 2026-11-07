<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true && $this->user()?->is_active === true;
    }

    public function rules(): array
    {
        return [
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(function ($query) {
                    $query->whereIn('name', Role::STAFF_ROLES);
                }),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'role_id.required' => 'Please select a new staff role.',
            'role_id.exists' => 'The selected role is not an authorized ASATECHUB staff role.',
        ];
    }
}
