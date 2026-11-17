<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServiceJob;
use Illuminate\Foundation\Http\FormRequest;

class RequestJobPartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user || !$user->is_active) {
            return false;
        }

        if ($user->isOwner() || $user->isSales()) {
            return true;
        }

        if ($user->isTechnician()) {
            /** @var ServiceJob|null $job */
            $job = $this->route('job');
            return $job && $job->assigned_technician_id === $user->id;
        }

        return false;
    }

    public function rules(): array
    {
        return [
            'part_name' => ['required', 'string', 'max:255'],
            'spec_compatibility' => ['required', 'string', 'max:1000'],
            'quantity_needed' => ['required', 'integer', 'min:1'],
            'customer_summary_reason' => ['nullable', 'string', 'max:1000'],
            'stocked_part_id' => ['nullable', 'integer', 'exists:workshop_parts,id'],
            'service_estimate_item_id' => ['nullable', 'integer', 'exists:service_estimate_items,id'],
        ];
    }
}
