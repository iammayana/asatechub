<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServicePartReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReceiveJobPartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'quantity_received' => ['required', 'integer', 'min:1'],
            'condition_check' => ['required', 'string', Rule::in(ServicePartReceipt::CONDITIONS)],
            'quantity_accepted' => ['nullable', 'integer', 'min:0'],
            'defect_notes' => ['nullable', 'string', 'max:1000'],
            'action_taken' => ['nullable', 'string', 'max:1000'],
            'supplier_invoice_ref' => ['nullable', 'string', 'max:100'],
            'supplier_cost_kobo' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
