<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true && $this->user()?->is_active === true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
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
            'name.required' => 'The staff member full name is required.',
            'email.required' => 'The staff member email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'role_id.required' => 'Please select an authorized staff role.',
            'role_id.exists' => 'The selected role is not an authorized ASATECHUB staff role.',
        ];
    }
}
