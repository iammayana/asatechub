<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UploadProductImageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null
            && (bool) $user->is_active
            && ($user->isOwner() || $user->isSales());
    }

    /**
     * Get the validation rules that apply to the request.
     * Enforces DEC-P2-10: max 5MB, JPG/PNG/WebP, server-side MIME and binary inspection.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['required_with:images', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Custom validation error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.image' => 'The uploaded file must be a valid image.',
            'image.mimes' => 'Product images must be JPG, PNG, or WebP format per DEC-P2-10.',
            'image.max' => 'Product image size cannot exceed 5MB (5,120 KB) per DEC-P2-10.',
            'images.*.image' => 'Each uploaded file must be a valid image.',
            'images.*.mimes' => 'Each product image must be JPG, PNG, or WebP format per DEC-P2-10.',
            'images.*.max' => 'Each product image cannot exceed 5MB (5,120 KB) per DEC-P2-10.',
            'images.max' => 'You cannot upload more than 8 images at once.',
        ];
    }
}
