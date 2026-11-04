<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ImportProductImageUrlRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        return $user !== null && (bool) $user->is_active && ($user->isOwner() || $user->isSales());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'url' => [
                'required',
                'string',
                'max:2048',
                'url',
                'regex:/^https:\/\//i',
            ],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.required' => 'Please provide a direct HTTPS image URL to import.',
            'url.url' => 'The provided value must be a valid URL.',
            'url.regex' => 'Only secure HTTPS image URLs are permitted (e.g. https://...). Non-HTTPS schemes are rejected.',
            'url.max' => 'The image URL must not exceed 2048 characters.',
        ];
    }
}
