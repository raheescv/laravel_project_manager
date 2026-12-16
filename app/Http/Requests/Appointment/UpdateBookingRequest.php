<?php

namespace App\Http\Requests\Appointment;

use App\Services\TenantService;
use Illuminate\Validation\Rule;

/**
 * A booked appointment as rewritten in the salon calendar's booking sheet. Adds
 * to a new booking: how long it takes (reception may stretch or shorten it),
 * the ids of the services it already held, and any status it may already have.
 */
class UpdateBookingRequest extends CalendarBookingRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantService::class)->getCurrentTenantId();

        return [
            ...parent::rules(),
            'minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'status' => ['required', Rule::in(['pending', 'confirmed', 'cancelled', 'no response'])],
            'items.*.id' => ['nullable', 'integer'],
            // A service taken off the list since stays on the appointments that have it.
            'items.*.service_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('type', 'service')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'minutes.min' => 'The end time must be after the start time.',
            'minutes.max' => 'An appointment cannot be longer than a day.',
            'status.in' => 'That status cannot be set here.',
        ];
    }
}
