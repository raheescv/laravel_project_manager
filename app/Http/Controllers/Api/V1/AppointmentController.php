<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Appointment\AddServicesAction;
use App\Actions\V1\Appointment\BookAction;
use App\Actions\V1\Appointment\CalendarAction;
use App\Actions\V1\Appointment\ServicesAction;
use App\Actions\V1\Appointment\UpdateStatusAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Appointment\AddServicesRequest;
use App\Http\Requests\V1\Appointment\BookRequest;
use App\Http\Requests\V1\Appointment\CalendarRequest;
use App\Http\Requests\V1\Appointment\UpdateStatusRequest;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The salon appointment calendar in the app. An employee without
 * `appointment.view all` sees and books only their own services, and gets no
 * client phone numbers or prices.
 */
#[Group('Mobile - Appointments')]
class AppointmentController extends Controller
{
    use ApiResponseTrait;

    /**
     * Calendar.
     *
     * Staff columns, appointments between `from` and `to` (at most a week), and
     * the busy days of `month`, with the viewer and what they may do.
     */
    public function calendar(CalendarRequest $request, CalendarAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Appointments');
        } catch (ValidationException $e) {
            return $this->sendValidationError($e->errors(), $e->getMessage());
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to load the appointments: '.$e->getMessage());
        }
    }

    /**
     * Bookable services.
     *
     * Services with their duration and category; prices are left out for a
     * staff-scoped employee.
     */
    public function services(Request $request, ServicesAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request->user(), $request->input('branch_id')), 'Services');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to load the services: '.$e->getMessage());
        }
    }

    /**
     * Book.
     *
     * A client (`account_id`, or `customer_name` + `customer_mobile` for a new
     * one), a day and start time, and each service with who does it. The end time
     * follows from the services; a staff member who is busy then refuses it.
     */
    public function store(BookRequest $request, BookAction $action): JsonResponse
    {
        try {
            $result = $action->execute($request);

            return $this->sendSuccess($result['appointment'], 'Appointment booked.', $result['created'] ? 201 : 200);
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to book the appointment: '.$e->getMessage());
        }
    }

    /**
     * Add services.
     *
     * More services on the appointment, each with who does it; it runs longer by
     * their durations.
     */
    public function addServices(int $id, AddServicesRequest $request, AddServicesAction $action): JsonResponse
    {
        try {
            $result = $action->execute($id, $request);

            return $this->sendSuccess($result['appointment'], $result['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Appointment not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to add the services: '.$e->getMessage());
        }
    }

    /**
     * Change status.
     *
     * `pending` (booked), `confirmed`, `completed` (finished), `cancelled` or `no response`.
     */
    public function updateStatus(int $id, UpdateStatusRequest $request, UpdateStatusAction $action): JsonResponse
    {
        try {
            $result = $action->execute($id, $request);

            return $this->sendSuccess($result['appointment'], $result['message']);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Appointment not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to change the status: '.$e->getMessage());
        }
    }
}
