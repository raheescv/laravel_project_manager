<?php

namespace App\Http\Requests\V1\Appointment;

use App\Http\Requests\Appointment\UpdateBookingRequest;
use App\Http\Requests\V1\Appointment\Concerns\NamesWalkInClient;

/**
 * A booked appointment as rewritten in the app: the web calendar's rules, or a
 * walk-in client by name.
 */
class UpdateRequest extends UpdateBookingRequest
{
    use NamesWalkInClient;
}
