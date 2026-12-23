<?php

namespace App\Http\Requests\Appointment;

use App\Services\TenantService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Services added to an existing appointment from the salon calendar. For a
 * staff-scoped user the controller assigns every service to them.
 */
class AddServicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantService::class)->getCurrentTenantId();

        return [
            'overtime' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.service_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('type', 'service')->whereNull('deleted_at')],
            'items.*.employee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
            'items.*.start_time' => ['nullable', 'date_format:Y-m-d H:i'],
            'items.*.minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one service.',
            'items.min' => 'Add at least one service.',
            'items.*.service_id.exists' => 'One of the services is no longer available.',
            'items.*.employee_id.exists' => 'One of the staff members no longer exists.',
            'items.*.minutes.min' => 'A service must end after it starts.',
            'items.*.minutes.max' => 'A service cannot be longer than a day.',
        ];
    }
}
