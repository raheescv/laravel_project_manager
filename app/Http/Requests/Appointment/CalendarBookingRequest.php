<?php

namespace App\Http\Requests\Appointment;

use App\Services\TenantService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new booking from the salon calendar: a client, a day and start time, and
 * one or more services each done by a staff member. The end time is worked
 * out from the services' durations. The route's can() decides who may send it.
 */
class CalendarBookingRequest extends FormRequest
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
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'status' => ['required', Rule::in(['pending', 'confirmed'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.service_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('type', 'service')->whereNull('deleted_at')],
            'items.*.employee_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.required' => 'Choose the client.',
            'account_id.exists' => 'That client no longer exists.',
            'date.required' => 'Pick the day.',
            'start_time.required' => 'Pick a start time.',
            'status.in' => 'Save it as booked or confirmed.',
            'items.required' => 'Add at least one service.',
            'items.min' => 'Add at least one service.',
            'items.*.service_id.exists' => 'One of the services is no longer available.',
            'items.*.employee_id.required' => 'Choose who does each service.',
            'items.*.employee_id.exists' => 'One of the staff members no longer exists.',
        ];
    }
}
