<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductAdministrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductDraftRequest extends FormRequest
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
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $productParam = $this->route('product');
        $productId = $productParam instanceof Product
            ? $productParam->id
            : Product::where('slug', (string) $productParam)->value('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:categories,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $category = Category::find($value);
                    if ($category && !in_array($category->slug, ProductAdministrationService::OFFICIAL_CATEGORIES, true)) {
                        $fail("Category '{$category->slug}' is not one of the six approved ASATECHUB canonical categories.");
                    }
                },
            ],
            'sku' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->ignore($productId),
            ],
            'brand' => ['sometimes', 'required', 'string', 'max:100'],
            'model' => ['sometimes', 'required', 'string', 'max:100'],
            'condition' => ['sometimes', 'required', 'string', Rule::in(['brand_new', 'open_box', 'certified_refurbished'])],
            'spec_summary' => ['sometimes', 'required', 'string', 'max:255'],
            'specifications' => ['nullable', 'array'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'full_description' => ['nullable', 'string'],
            'warranty_note' => ['nullable', 'string', 'max:255'],
            'delivery_note' => ['nullable', 'string', 'max:255'],
            'bin_location' => ['nullable', 'string', 'max:50'],
            'base_price_kobo' => ['nullable', 'integer', 'min:0'],
            'compare_at_price_kobo' => ['nullable', 'integer', 'min:0'],
            'cost_price_kobo' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'step' => ['nullable', 'integer', 'min:1', 'max:5'],
            '_next_step' => ['nullable', 'integer', 'min:1', 'max:5'],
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
            'name.required' => 'Product title is required.',
            'category_id.required' => 'Please select an approved category.',
            'category_id.exists' => 'The selected category does not exist.',
            'sku.unique' => 'This SKU is already in use by another product.',
            'brand.required' => 'Manufacturer brand is required.',
            'model.required' => 'Model is required.',
            'condition.required' => 'Product condition is required.',
            'condition.in' => 'Condition must be Brand New, Open Box, or Certified Refurbished.',
            'spec_summary.required' => 'Specification summary is required for product identification.',
        ];
    }
}
