<?php

namespace App\Http\Controllers;

use App\Actions\Appointment\AddServicesAction;
use App\Actions\Appointment\CheckoutAction;
use App\Actions\Appointment\CreateAction;
use App\Actions\Appointment\UpdateAction;
use App\Actions\Appointment\UpdateStatusAction;
use App\Http\Requests\Appointment\AddServicesRequest;
use App\Http\Requests\Appointment\CalendarBookingRequest;
use App\Http\Requests\Appointment\UpdateBookingRequest;
use App\Http\Requests\Appointment\UpdateStatusRequest;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\WorkingDay;
use App\Services\Appointment\CalendarService;
use App\Services\Appointment\ClientHistory;
use App\Traits\ApiResponseTrait;
use Carbon\Carbon;
use Closure;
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
                'editCompleted' => $user->can('appointment.edit completed') && ! $calendar->staffScoped(),
                'delete' => $user->can('appointment.delete'),
                'checkout' => $user->can('appointment.checkout') && ! $calendar->staffScoped(),
                'list' => $user->can('appointment.view'),
                'roster' => $user->can('employee duty roster.view') && ! $calendar->staffScoped(),
                'markOff' => $user->can('employee duty roster.edit') && ! $calendar->staffScoped(),
            ],
            'statuses' => appointmentStatuses(),
            'workingHours' => (object) WorkingDay::schedule(),
            'urls' => [
                'data' => route('appointment::calendar.data'),
                'services' => route('appointment::calendar.services'),
                'book' => route('appointment::calendar.book'),
                'update' => route('appointment::calendar.update', '__ID__'),
                'addServices' => route('appointment::calendar.add-services', '__ID__'),
                'status' => route('appointment::calendar.status', '__ID__'),
                'history' => route('appointment::calendar.history', '__ID__'),
                'checkout' => route('appointment::calendar.checkout', '__ID__'),
                'customers' => route('account::list'),
                'list' => route('appointment::list'),
                'roster' => route('users::employee::duty-roster'),
                'markOff' => route('users::employee::duty-roster.off'),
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
        $staff = $calendar->staff();

        return $this->sendSuccess([
            'staff' => $staff,
            'appointments' => $calendar->appointments($from, $to),
            'busy_days' => $calendar->busyDays($month),
            ...$calendar->availability($from, $to, array_column($staff, 'id')),
        ], 'Appointments');
    }

    public function services(): JsonResponse
    {
        return $this->sendSuccess($this->calendarFor()->services(), 'Services');
    }

    public function book(CalendarBookingRequest $request): JsonResponse
    {
        return $this->saved(
            fn (CalendarService $calendar): array => (new CreateAction())->execute($calendar->bookingPayload($request->validated()), Auth::id()),
            'Appointment booked.',
        );
    }

    /**
     * Rewrites a booked appointment: client, services and staff, day, time and
     * length. When that changes what its sale comes to, the answer carries the
     * sale's checkout page, for the amounts and payments to be checked there.
     */
    public function update(UpdateBookingRequest $request, int $id): JsonResponse
    {
        abort_if(Appointment::isStaffScoped(Auth::user()), 403);
        $appointment = Appointment::query()->with('items')->findOrFail($id);

        return $this->saved(
            fn (CalendarService $calendar): array => (new UpdateAction())->execute($calendar->editedPayload($appointment, $request->validated()), $appointment->id, Auth::id()),
            'Appointment updated.',
            fn (array $response, CalendarService $calendar): array => [
                ...$calendar->presentById($appointment->id),
                ...(($response['sale_amount_changed'] ?? false) ? ['redirect' => route('sale::edit', $appointment->fresh()->sale_id)] : []),
            ],
        );
    }

    public function addServices(AddServicesRequest $request, int $id): JsonResponse
    {
        $appointment = Appointment::query()->visibleTo(Auth::user())->with('items')->findOrFail($id);

        return $this->saved(
            fn (CalendarService $calendar): array => (new AddServicesAction())->execute($appointment->id, $calendar->addedServices($appointment, $request->validated('items'), $request->boolean('overtime')), Auth::id()),
        );
    }

    /**
     * The client's other appointments and service sales, newest first.
     */
    public function history(int $id): JsonResponse
    {
        $appointment = Appointment::query()->visibleTo(Auth::user())->findOrFail($id);

        return $this->sendSuccess((new ClientHistory($this->calendarFor()->staffScoped()))->for($appointment), 'Client history');
    }

    public function updateStatus(UpdateStatusRequest $request, int $id): JsonResponse
    {
        $appointment = Appointment::query()->visibleTo(Auth::user())->findOrFail($id);

        return $this->saved(
            fn (): array => (new UpdateStatusAction())->execute($appointment->id, $request->validated('status'), Auth::id()),
        );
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

        return $this->saved(
            fn (): array => (new CheckoutAction())->execute($appointment->id, Auth::id()),
            'Checked out into a draft sale.',
            fn (array $response): array => ['redirect' => route('sale::edit', $response['data']['id'])],
        );
    }

    /**
     * Runs an appointment action in a transaction and answers with the saved
     * appointment (or what $present makes of the response), or with its error.
     *
     * @param  Closure(CalendarService): array<string, mixed>  $action
     * @param  (Closure(array<string, mixed>, CalendarService): array<string, mixed>)|null  $present
     */
    private function saved(Closure $action, ?string $message = null, ?Closure $present = null): JsonResponse
    {
        $calendar = $this->calendarFor();

        try {
            DB::beginTransaction();
            $response = $action($calendar);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            return $this->sendSuccess($present ? $present($response, $calendar) : $calendar->presentById($response['data']->id), $message ?? $response['message']);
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
