<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use Illuminate\Foundation\Http\FormRequest;

class CreateRetailTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && $user->is_active && ($user->isOwner() || $user->isSales());
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'workshop_part_id' => ['nullable', 'integer', 'exists:workshop_parts,id'],
            'service_job_id' => ['nullable', 'integer', 'exists:service_jobs,id'],
            'service_job_part_id' => ['nullable', 'integer', 'exists:service_job_parts,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
