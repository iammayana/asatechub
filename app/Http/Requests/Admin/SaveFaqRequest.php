<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Faq;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || ! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            return false;
        }

        $faq = $this->route('faq');
        if ($faq instanceof Faq && $user->isSales() && $faq->status === Faq::STATUS_PUBLISHED) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string'],
            'category' => ['required', 'string', Rule::in(Faq::CATEGORIES)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
