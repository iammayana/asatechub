<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class SaveBannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'headline' => ['required', 'string', 'max:255'],
            'subtext' => ['nullable', 'string', 'max:500'],
            'button_text' => ['nullable', 'string', 'max:100'],
            'button_link' => ['nullable', 'string', 'max:500'],
            'start_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,jpg,png,webp',
                'max:5120',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile) {
                        $info = @getimagesize($value->getPathname());
                        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                            $fail('The uploaded file must be a valid JPG, PNG, or WebP raster image.');
                        }
                    }
                },
            ],
            'image_alt_text' => ['nullable', 'required_with:image', 'string', 'max:255'],
        ];
    }
}
