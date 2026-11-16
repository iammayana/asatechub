<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ServiceJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Public booking: guests and authenticated customers
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:50'],
            'category' => ['required', 'string', Rule::in(ServiceJob::CATEGORIES)],
            'device_brand' => ['required', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'service_type' => ['required', 'string', Rule::in(ServiceJob::SERVICE_TYPES)],
            'reported_fault' => ['required', 'string', 'min:5', 'max:2000'],
            'accessories_included' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', 'string', Rule::in([ServiceJob::PRIORITY_STANDARD, ServiceJob::PRIORITY_URGENT])],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.in' => 'Please select one of the supported equipment categories (laptops, desktops, projectors, printers, accessories, or other ICT).',
            'service_type.in' => 'Please select a valid service type (repair, maintenance, troubleshooting, or software setup).',
            'reported_fault.min' => 'Please provide a clear description of the fault or requested service (at least 5 characters).',
        ];
    }
}
