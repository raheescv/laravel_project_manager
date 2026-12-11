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
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.service_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('type', 'service')->whereNull('deleted_at')],
            'items.*.employee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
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
        ];
    }
}
