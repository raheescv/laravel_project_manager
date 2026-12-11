<?php

namespace App\Http\Controllers;

use App\Actions\Appointment\AddServicesAction;
use App\Actions\Appointment\CheckoutAction;
use App\Actions\Appointment\CreateAction;
use App\Actions\Appointment\UpdateStatusAction;
use App\Http\Requests\Appointment\AddServicesRequest;
use App\Http\Requests\Appointment\CalendarBookingRequest;
use App\Http\Requests\Appointment\UpdateStatusRequest;
use App\Models\Appointment;
use App\Models\Branch;
use App\Services\Appointment\CalendarService;
use App\Traits\ApiResponseTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AppointmentController extends Controller
{
    use ApiResponseTrait;

    /**
     * The salon calendar: a Vue app (resources/js/appointment-calendar.js) fed by the config below.
     */
    public function calendar(): View
    {
        $user = Auth::user();
        $calendar = $this->calendarFor();

        $config = [
            'today' => now()->toDateString(),
            'branch' => Branch::query()->whereKey(session('branch_id'))->value('name'),
            'currency' => (string) (base_currency()['code'] ?? ''),
            'decimals' => (int) currency_decimals(),
            'viewer' => [
                'id' => $user->id,
                'name' => $user->name,
                'staff' => $calendar->staffScoped(),
            ],
            'can' => [
                'create' => $user->can('appointment.create'),
                'edit' => $user->can('appointment.edit'),
                'checkout' => $user->can('appointment.checkout') && ! $calendar->staffScoped(),
                'list' => $user->can('appointment.view'),
            ],
            'statuses' => appointmentStatuses(),
            'urls' => [
                'data' => route('appointment::calendar.data'),
                'services' => route('appointment::calendar.services'),
                'book' => route('appointment::calendar.book'),
                'addServices' => route('appointment::calendar.add-services', '__ID__'),
                'status' => route('appointment::calendar.status', '__ID__'),
                'checkout' => route('appointment::calendar.checkout', '__ID__'),
                'customers' => route('account::list'),
                'list' => route('appointment::list'),
            ],
        ];

        return view('appointment.employee-calendar', compact('config'));
    }

    public function index(): View
    {
        return view('appointment.index');
    }

    /**
     * Staff columns and appointments for a day or a week, plus the busy days of the shown month.
     */
    public function calendarData(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $from = Carbon::parse($request->string('from'));
        $to = Carbon::parse($request->string('to'));
        if ($from->diffInDays($to) > 6) {
            return $this->sendError('Show at most one week at a time.', [], 422);
        }
        $month = $request->filled('month') ? Carbon::parse($request->string('month').'-01') : $from;
        $calendar = $this->calendarFor();

        return $this->sendSuccess([
            'staff' => $calendar->staff(),
            'appointments' => $calendar->appointments($from, $to),
            'busy_days' => $calendar->busyDays($month),
        ], 'Appointments');
    }

    public function services(): JsonResponse
    {
        return $this->sendSuccess($this->calendarFor()->services(), 'Services');
    }

    public function book(CalendarBookingRequest $request): JsonResponse
    {
        $calendar = $this->calendarFor();

        try {
            DB::beginTransaction();
            $response = (new CreateAction())->execute($calendar->bookingPayload($request->validated()), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($calendar->presentById($response['data']->id), 'Appointment booked.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    public function addServices(AddServicesRequest $request, int $id): JsonResponse
    {
        $appointment = Appointment::query()->visibleTo(Auth::user())->with('items:id,appointment_id,employee_id')->findOrFail($id);
        $calendar = $this->calendarFor();

        try {
            DB::beginTransaction();
            $response = (new AddServicesAction())->execute($appointment->id, $calendar->addedServices($appointment, $request->validated('items')), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($calendar->presentById($appointment->id), $response['message']);
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    public function updateStatus(UpdateStatusRequest $request, int $id): JsonResponse
    {
        $appointment = Appointment::query()->visibleTo(Auth::user())->findOrFail($id);

        try {
            DB::beginTransaction();
            $response = (new UpdateStatusAction())->execute($appointment->id, $request->validated('status'), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($this->calendarFor()->presentById($appointment->id), $response['message']);
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    /**
     * Turns the appointment into a draft sale and sends the user to finish it.
     */
    public function checkout(int $id): JsonResponse
    {
        abort_if(Appointment::isStaffScoped(Auth::user()), 403);
        $appointment = Appointment::query()->findOrFail($id);
        if ($appointment->sale_id) {
            return $this->sendSuccess(['redirect' => route('sale::edit', $appointment->sale_id)], 'Already checked out.');
        }

        try {
            DB::beginTransaction();
            $response = (new CheckoutAction())->execute($appointment->id, Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess(['redirect' => route('sale::edit', $response['data']['id'])], 'Checked out into a draft sale.');
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }

    private function calendarFor(): CalendarService
    {
        return new CalendarService(Auth::user(), (int) session('branch_id'));
    }
}
