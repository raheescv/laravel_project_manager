<?php

namespace App\Http\Requests\V1\Appointment;

use App\Http\Requests\Appointment\UpdateStatusRequest as CalendarUpdateStatusRequest;

/**
 * A status change from the app: the same rules as the web calendar.
 */
class UpdateStatusRequest extends CalendarUpdateStatusRequest {}
