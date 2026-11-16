<?php

declare(strict_types=1);

namespace App\Http\Requests\Services;

use App\Models\ServiceJobDiagnosis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDiagnosticFindingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'internal_bench_notes' => ['required', 'string', 'min:5'],
            'customer_summary' => ['required', 'string', 'min:5'],
            'diagnostic_status' => ['required', 'string', Rule::in(ServiceJobDiagnosis::STATUSES)],
        ];
    }
}
