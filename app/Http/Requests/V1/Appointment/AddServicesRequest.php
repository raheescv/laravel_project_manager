<?php

namespace App\Http\Requests\V1\Appointment;

use App\Http\Requests\Appointment\AddServicesRequest as CalendarAddServicesRequest;

/**
 * Services added to an appointment from the app: the same rules as the web calendar.
 */
class AddServicesRequest extends CalendarAddServicesRequest {}
