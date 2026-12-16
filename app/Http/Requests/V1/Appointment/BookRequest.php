<?php

namespace App\Http\Requests\V1\Appointment;

use App\Http\Requests\Appointment\CalendarBookingRequest;
use App\Http\Requests\V1\Appointment\Concerns\NamesWalkInClient;

/**
 * A booking from the app: the web calendar's rules, or a walk-in client by name.
 */
class BookRequest extends CalendarBookingRequest
{
    use NamesWalkInClient;
}
