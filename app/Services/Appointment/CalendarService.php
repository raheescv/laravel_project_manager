<?php

namespace App\Services\Appointment;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the salon calendar shows to one viewer in one branch. A staff-scoped
 * viewer (see Appointment::isStaffScoped) gets only their own column, only
 * their own services, and no customer phone numbers or prices: those are
 * left out here, on the server, not merely hidden by the page.
 */
class CalendarService
{
    /** Minutes booked for a service whose product has no duration set. */
    public const DEFAULT_SERVICE_MINUTES = 30;

    /** What present() reads; eager-load it on every appointment passed in. */
    public const RELATIONS = ['account:id,name,mobile', 'items:id,appointment_id,service_id,employee_id', 'items.service:id,name,time,mrp', 'items.employee:id,name'];

    /** Statuses that no longer hold the staff member's time. */
    public const RELEASED_STATUSES = ['cancelled', 'no response'];

    public function __construct(public User $viewer, public int $branchId) {}

    public function staffScoped(): bool
    {
        return Appointment::isStaffScoped($this->viewer);
    }

    /**
     * The calendar columns: every active employee of the branch, or only the viewer.
     *
     * @return list<array{id: int, name: string, role: ?string}>
     */
    public function staff(): array
    {
        $query = User::query()
            ->with('designation:id,name')
            ->orderBy('name');

        $query = $this->staffScoped()
            ? $query->whereKey($this->viewer->id)
            : $query->employee()->active()->whereHas('branches', fn (Builder $q) => $q->where('user_has_branches.branch_id', $this->branchId));

        return $query->get(['id', 'name', 'designation_id'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->designation?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Appointments of the branch that overlap the given days.
     *
     * @return list<array<string, mixed>>
     */
    public function appointments(CarbonInterface $from, CarbonInterface $to): array
    {
        return Appointment::query()
            ->visibleTo($this->viewer)
            ->where('branch_id', $this->branchId)
            ->where('start_time', '<', $to->copy()->endOfDay())
            ->where('end_time', '>', $from->copy()->startOfDay())
            ->with(self::RELATIONS)
            ->orderBy('start_time')
            ->get()
            ->map(fn (Appointment $appointment): array => $this->present($appointment))
            ->values()
            ->all();
    }

    /**
     * One appointment as the page needs it.
     *
     * @return array<string, mixed>
     */
    public function present(Appointment $appointment): array
    {
        $scoped = $this->staffScoped();
        $items = $scoped
            ? $appointment->items->where('employee_id', $this->viewer->id)
            : $appointment->items;

        return [
            'id' => $appointment->id,
            'status' => $appointment->status,
            'start' => $appointment->start_time->format('Y-m-d H:i'),
            'end' => $appointment->end_time->format('Y-m-d H:i'),
            'notes' => $appointment->notes,
            'customer' => [
                'name' => $appointment->account?->name,
                'mobile' => $scoped ? null : $appointment->account?->mobile,
            ],
            'items' => $items->map(fn (AppointmentItem $item): array => [
                'id' => $item->id,
                'service_id' => $item->service_id,
                'employee_id' => $item->employee_id,
                'employee' => $item->employee?->name,
                'name' => $item->service?->name,
                'minutes' => self::minutesFor($item->service),
                'price' => $scoped ? null : (float) $item->service?->mrp,
            ])->values()->all(),
        ];
    }

    /**
     * Days of the month that have an appointment, for the dots on the mini calendar.
     *
     * @return list<string>
     */
    public function busyDays(CarbonInterface $month): array
    {
        return Appointment::query()
            ->visibleTo($this->viewer)
            ->where('branch_id', $this->branchId)
            ->whereNotIn('status', self::RELEASED_STATUSES)
            ->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->distinct()
            ->orderBy('date')
            ->pluck('date')
            ->map(fn ($date): string => substr((string) $date, 0, 10))
            ->values()
            ->all();
    }

    /**
     * The bookable services. Family heads with variants are left out: their variants are booked instead.
     *
     * @return list<array{id: int, name: string, minutes: int, price: ?float, category: ?string}>
     */
    public function services(): array
    {
        $scoped = $this->staffScoped();

        return Product::query()
            ->service()
            ->active()
            ->whereDoesntHave('variants')
            ->with('mainCategory:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'time', 'mrp', 'main_category_id'])
            ->map(fn (Product $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'minutes' => self::minutesFor($service),
                'price' => $scoped ? null : (float) $service->mrp,
                'category' => $service->mainCategory?->name,
            ])
            ->values()
            ->all();
    }

    public static function minutesFor(?Product $service): int
    {
        $minutes = (int) ($service?->time ?? 0);

        return $minutes > 0 ? $minutes : self::DEFAULT_SERVICE_MINUTES;
    }

    /**
     * The first booking that keeps one of these employees busy inside the window, as a sentence, or null.
     *
     * @param  list<int>  $employeeIds
     */
    public static function clash(array $employeeIds, CarbonInterface $start, CarbonInterface $end, ?int $ignoreAppointmentId = null): ?string
    {
        $item = AppointmentItem::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereHas('appointment', fn (Builder $q) => $q
                ->whereNotIn('status', self::RELEASED_STATUSES)
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->when($ignoreAppointmentId, fn (Builder $q, int $id) => $q->whereKeyNot($id)))
            ->with(['employee:id,name', 'appointment:id,start_time,end_time'])
            ->first();

        if (! $item) {
            return null;
        }

        return sprintf(
            '%s is busy %s – %s with another appointment.',
            $item->employee?->name ?? 'The staff member',
            $item->appointment->start_time->format('H:i'),
            $item->appointment->end_time->format('H:i'),
        );
    }
}
