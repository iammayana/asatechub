<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class VerifyCollectionCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'collection_code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'collection_code.regex' => 'The collection code must consist of exactly 6 numeric digits.',
        ];
    }
}
