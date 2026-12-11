<?php

namespace App\Actions\V1\Appointment;

use App\Models\User;
use App\Services\Appointment\CalendarService;

/**
 * The bookable services with their duration, category and (for everyone but a
 * staff-scoped employee) price.
 */
class ServicesAction
{
    /**
     * @return list<array{id: int, name: string, minutes: int, price: ?float, category: ?string}>
     */
    public function execute(User $user, mixed $requestedBranchId): array
    {
        return CalendarService::forOperatingBranch($user, $requestedBranchId)->services();
    }
}
