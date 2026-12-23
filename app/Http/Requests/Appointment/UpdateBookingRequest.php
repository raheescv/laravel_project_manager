<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use App\Services\TenantService;
use Illuminate\Validation\Rule;

/**
 * A booked appointment as rewritten in the salon calendar's booking sheet. Adds
 * to a new booking: the ids of the services it already held, and any status it
 * may already have.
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
            'status' => ['required', Rule::in($this->statuses())],
            'overtime' => ['sometimes', 'boolean'],
            'items.*.id' => ['nullable', 'integer'],
            // A service taken off the list since stays on the appointments that have it.
            'items.*.service_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $tenantId)->where('type', 'service')],
        ];
    }

    /**
     * The booking statuses, and "completed" for a finished appointment, which stays finished.
     *
     * @return list<string>
     */
    private function statuses(): array
    {
        $finished = Appointment::query()->whereKey((int) $this->route('id'))->value('status') === 'completed';

        return $finished ? ['completed'] : ['pending', 'confirmed', 'arrived', 'in progress', 'cancelled', 'no response'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => 'That status cannot be set here.',
        ];
    }
}
