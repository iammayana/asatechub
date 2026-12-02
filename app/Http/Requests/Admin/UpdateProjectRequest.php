<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || ! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            return false;
        }

        $project = $this->route('project');
        if ($project instanceof Project && $user->isSales() && $project->status === Project::STATUS_PUBLISHED) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'client_type' => ['nullable', 'string', 'max:255'],
            'scope_summary' => ['nullable', 'string'],
            'products_services_used' => ['nullable', 'string'],
            'outcome' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
