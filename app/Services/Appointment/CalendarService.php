<?php

namespace App\Services\Appointment;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use App\Services\Employee\DutyHours;
use App\Support\ProductColours;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use RuntimeException;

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
    public const RELATIONS = ['account:id,name,mobile', 'sale:id,invoice_no,status', 'items:id,appointment_id,service_id,employee_id,start_time,end_time', 'items.service:id,name,time,mrp', 'items.employee:id,name'];

    /** Statuses that no longer hold the staff member's time. */
    public const RELEASED_STATUSES = ['cancelled', 'no response'];

    public function __construct(public User $viewer, public int $branchId) {}

    /**
     * The calendar of the branch a mobile caller works in: the one it asked for
     * when the user may operate it, else their default branch (there is no session).
     *
     * @throws RuntimeException when the user has no branch at all
     */
    public static function forOperatingBranch(User $viewer, mixed $requestedBranchId): self
    {
        $branchId = $viewer->operatingBranchId($requestedBranchId);
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        return new self($viewer, $branchId);
    }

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
     * One appointment as the page needs it. Each service carries its own start
     * and end; for a staff-scoped viewer the appointment lasts as long as theirs.
     *
     * @return array<string, mixed>
     */
    public function present(Appointment $appointment): array
    {
        $scoped = $this->staffScoped();
        $items = $this->visibleItems($appointment);
        [$start, $end] = $this->visibleWindow($appointment);

        return [
            'id' => $appointment->id,
            'status' => $appointment->status,
            'checked_in_at' => $appointment->checked_in_at?->format('Y-m-d H:i'),
            'started_at' => $appointment->started_at?->format('Y-m-d H:i'),
            'start' => $start->format('Y-m-d H:i'),
            'end' => $end->format('Y-m-d H:i'),
            'notes' => $appointment->notes,
            'sale' => $scoped || ! $appointment->sale ? null : $appointment->sale->only(['id', 'invoice_no', 'status']),
            'customer' => [
                'id' => $scoped ? null : $appointment->account_id,
                'name' => $appointment->account?->name,
                'mobile' => $scoped ? null : $appointment->account?->mobile,
            ],
            'items' => $items->map(fn (AppointmentItem $item): array => [
                'id' => $item->id,
                'service_id' => $item->service_id,
                'employee_id' => $item->employee_id,
                'employee' => $item->employee?->name,
                'name' => $item->service?->name,
                'start' => $item->start_time->format('Y-m-d H:i'),
                'end' => $item->end_time->format('Y-m-d H:i'),
                'minutes' => (int) $item->start_time->diffInMinutes($item->end_time),
                'price' => $scoped ? null : (float) $item->service?->mrp,
            ])->values()->all(),
        ];
    }

    /**
     * The services of an appointment this viewer may see, in the order they take place.
     *
     * @return Collection<int, AppointmentItem>
     */
    private function visibleItems(Appointment $appointment): Collection
    {
        return $appointment->items
            ->when($this->staffScoped(), fn (Collection $items): Collection => $items->where('employee_id', $this->viewer->id))
            ->sortBy(['start_time', 'id'])
            ->values();
    }

    /**
     * When the appointment takes place for this viewer: the whole of it, or for
     * a staff-scoped one only their own services.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    private function visibleWindow(Appointment $appointment): array
    {
        $items = $this->staffScoped() ? $this->visibleItems($appointment) : collect();

        return $items->isEmpty() ? [$appointment->start_time, $appointment->end_time] : ServiceTimes::window($items);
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
     * When the salon is open and who is on duty, per day: the salon's hours
     * ('H:i', null when closed, with the holiday's name) and each employee's
     * day as DutyHours::resolve() gives it. The calendar shades the rest.
     *
     * @param  list<int>  $employeeIds
     * @return array{hours: object, duty: object}
     */
    public function availability(CarbonInterface $from, CarbonInterface $to, array $employeeIds): array
    {
        $days = DutyHours::days($from, $to);

        return [
            'hours' => (object) collect($days)->mapWithKeys(fn (array $day): array => [$day['date'] => ['open' => $day['open'], 'close' => $day['close'], 'holiday' => $day['holiday']]])->all(),
            'duty' => (object) array_map(fn (array $dates): object => (object) $dates, DutyHours::of($employeeIds, $days)),
        ];
    }

    /**
     * The bookable services. Family heads with variants are left out: their
     * variants are booked instead, and carry their family and size / design /
     * colour so the calendar can show one card per family with a size picker.
     * staff_ids lists who may do the service (Employee → Service Staff), null
     * meaning anyone; a staff-scoped viewer gets only the services they may do.
     *
     * @return list<array{id: int, name: string, minutes: int, price: ?float, category: ?string, staff_ids: ?list<int>, family_id: int, family_name: string, size: ?string, design: ?string, option_name: string, size_name: string, color: ?string, color_name: ?string, color_hex: ?string}>
     */
    public function services(): array
    {
        $scoped = $this->staffScoped();
        $palette = ProductColours::palette();
        $serviceStaff = new ServiceStaff();

        return Product::query()
            ->service()
            ->active()
            ->where(function (Builder $query): void {
                $query->whereDoesntHave('variants')
                    ->orWhere(fn (Builder $own): Builder => $own->where('size', '<>', '')->orWhere('variant_value', '<>', '')->orWhere('color', '<>', ''));
            })
            ->with(['mainCategory:id,name', 'parent:id,name'])
            ->orderBy('name')
            ->get(['id', 'parent_id', 'name', 'time', 'mrp', 'main_category_id', 'size', 'color', 'variant_value', 'variant_option', 'variant_size_option'])
            ->when($scoped, fn ($services) => $services->filter(fn (Product $service): bool => $serviceStaff->allows($service->main_category_id, (int) $this->viewer->id)))
            ->map(function (Product $service) use ($scoped, $palette, $serviceStaff): array {
                $color = trim((string) $service->color);

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'minutes' => self::minutesFor($service),
                    'price' => $scoped ? null : (float) $service->mrp,
                    'category' => $service->mainCategory?->name,
                    'staff_ids' => $serviceStaff->forCategory($service->main_category_id),
                    'family_id' => $service->familyHeadId(),
                    'family_name' => $service->parent?->name ?? $service->name,
                    'size' => trim((string) $service->size) ?: null,
                    ...$service->variantLayersPayload(),
                    'color' => $color === '' ? null : $color,
                    'color_name' => $color === '' ? null : ProductColours::displayName($color),
                    'color_hex' => $color === '' ? null : ProductColours::hexFor($color, $palette),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One appointment, freshly read, as present() shapes it.
     *
     * @return array<string, mixed>
     */
    public function presentById(int $id): array
    {
        return $this->present(Appointment::query()->with(self::RELATIONS)->findOrFail($id));
    }

    /**
     * What Appointment\CreateAction needs for a new booking: each service with
     * who does it (a staff-scoped viewer does all of them) and when: at its own
     * time, or right after the one before it, from start_time on. The same
     * service may come more than once, one for each of a group's guests.
     *
     * With overtime, a service only has to start while its employee is on duty.
     *
     * @param  array{account_id: int|string, date: string, start_time: string, status: string, notes?: ?string, overtime?: bool, items: list<array{service_id: int|string, employee_id?: int|string|null, start_time?: ?string, minutes?: int|string|null}>}  $data
     * @return array<string, mixed>
     *
     * @throws RuntimeException when one of the staff is busy then
     */
    public function bookingPayload(array $data): array
    {
        $items = $this->assignStaff($data['items']);
        $attributes = $this->bookingAttributes($data, $items);
        $this->guardClash($attributes['items']);
        $this->guardDuty($attributes['items'], $data['status'], (bool) ($data['overtime'] ?? false));

        return [
            ...$attributes,
            'branch_id' => $this->branchId,
            'color' => '#3788d8',
        ];
    }

    /**
     * What a new and an edited booking save alike: the appointment runs from
     * its first service to its last.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the services lie more than a day apart
     */
    private function bookingAttributes(array $data, array $items): array
    {
        $items = ServiceTimes::inSequence($items, Carbon::parse($data['date'].' '.$data['start_time']));
        [$start, $end] = ServiceTimes::window($items);
        if ($start->diffInMinutes($end) > 1440) {
            throw new RuntimeException('An appointment cannot be longer than a day.');
        }

        return [
            'account_id' => (int) $data['account_id'],
            'start_time' => $start->format('Y-m-d H:i:s'),
            'end_time' => $end->format('Y-m-d H:i:s'),
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'items' => $items,
        ];
    }

    /**
     * What Appointment\UpdateAction needs to rewrite a booked appointment.
     * A service sent without its line id takes over the line of the same
     * service that was left out, so removing and re-adding one only changes it.
     * With overtime, a moved service only has to start while its employee is on
     * duty: it may run on past their hours or into their break (extra hours).
     *
     * @param  array{account_id: int|string, date: string, start_time: string, status: string, notes?: ?string, overtime?: bool, items: list<array{id?: int|string|null, service_id: int|string, employee_id: int|string, start_time?: ?string, minutes?: int|string|null}>}  $data
     * @return array<string, mixed>
     *
     * @throws RuntimeException when one of the staff is busy then
     */
    public function editedPayload(Appointment $appointment, array $data): array
    {
        $lines = $appointment->items->keyBy('id');
        $sentIds = array_map(fn (array $item): int => (int) ($item['id'] ?? 0), $data['items']);
        $left = $lines->except($sentIds);

        $items = [];
        foreach ($data['items'] as $item) {
            $line = $lines->get((int) ($item['id'] ?? 0));
            if (! $line) {
                $same = $left->where('service_id', (int) $item['service_id']);
                $line = $same->firstWhere('employee_id', (int) $item['employee_id']) ?? $same->first();
                $left = $line ? $left->except([$line->id]) : $left;
            }
            $items[] = [
                ...($line ? ['id' => $line->id] : []),
                'service_id' => (int) $item['service_id'],
                'employee_id' => (int) $item['employee_id'],
                ...self::sentTime($item),
            ];
        }

        $attributes = $this->bookingAttributes($data, $items);
        if (! in_array($data['status'], self::RELEASED_STATUSES, true)) {
            $this->guardClash($attributes['items'], $appointment->id);
        }
        $this->guardDuty(array_values(array_filter($attributes['items'], fn (array $item): bool => self::moved($item, $lines->get($item['id'] ?? 0)))), $data['status'], (bool) ($data['overtime'] ?? false));

        return [
            ...$attributes,
            'branch_id' => $appointment->branch_id,
            'removed_item_ids' => $left->modelKeys(),
        ];
    }

    /**
     * The services to add to an appointment, each with who does it and when: at
     * its own time, or after the services already there. With overtime, a
     * service only has to start while its employee is on duty.
     *
     * @param  list<array{service_id: int|string, employee_id?: int|string|null, start_time?: ?string, minutes?: int|string|null}>  $items
     * @return list<array<string, mixed>>
     *
     * @throws RuntimeException when a service has nobody on it or someone is busy
     */
    public function addedServices(Appointment $appointment, array $items, bool $overtime = false): array
    {
        $items = $this->assignStaff($items);
        if (in_array(0, array_column($items, 'employee_id'), true)) {
            throw new RuntimeException('Choose who does each service.');
        }

        $items = ServiceTimes::inSequence($items, $this->visibleWindow($appointment)[1]);
        $this->guardClash($items);
        $this->guardDuty($items, $appointment->status, $overtime);

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function assignStaff(array $items): array
    {
        $scoped = $this->staffScoped();

        return array_values(array_map(fn (array $item): array => [
            'service_id' => (int) $item['service_id'],
            'employee_id' => $scoped ? (int) $this->viewer->id : (int) ($item['employee_id'] ?? 0),
            ...self::sentTime($item),
        ], $items));
    }

    /**
     * The time a service was sent with, if any.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function sentTime(array $item): array
    {
        return array_filter(array_intersect_key($item, ['start_time' => true, 'minutes' => true]));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     *
     * @throws RuntimeException
     */
    private function guardClash(array $items, ?int $ignoreAppointmentId = null): void
    {
        $clash = self::clash($items, $ignoreAppointmentId);
        if ($clash) {
            throw new RuntimeException($clash);
        }
    }

    /**
     * Refuses services planned when their employee is not on duty: the salon is
     * closed, they are off, outside their hours or on a break (Employee → Duty
     * Roster). A finished or released appointment is only being put right.
     * Overtime checks only when each service starts: it may run on after that.
     *
     * @param  list<array<string, mixed>>  $items
     *
     * @throws RuntimeException
     */
    private function guardDuty(array $items, string $status, bool $overtime = false): void
    {
        if ($status === 'completed' || in_array($status, self::RELEASED_STATUSES, true)) {
            return;
        }
        if ($overtime) {
            $items = array_map(fn (array $item): array => [...$item, 'end_time' => Carbon::parse($item['start_time'])->addMinute()->format('Y-m-d H:i:s')], $items);
        }
        $refusal = DutyHours::refusal($items);
        if ($refusal) {
            throw new RuntimeException($refusal);
        }
    }

    /**
     * Whether an edited service is new, or has another employee or time than
     * its saved line: one left where it was keeps its place even when the
     * roster has changed since.
     *
     * @param  array<string, mixed>  $item
     */
    private static function moved(array $item, ?AppointmentItem $line): bool
    {
        return ! $line
            || (int) $line->employee_id !== (int) $item['employee_id']
            || $line->start_time->format('Y-m-d H:i:s') !== $item['start_time']
            || $line->end_time->format('Y-m-d H:i:s') !== $item['end_time'];
    }

    public static function minutesFor(?Product $service): int
    {
        $minutes = (int) ($service?->time ?? 0);

        return $minutes > 0 ? $minutes : self::DEFAULT_SERVICE_MINUTES;
    }

    /**
     * Why these services cannot take place when they are planned, as a sentence,
     * or null: an employee is held only during their own services, by another
     * booking or by another of these services.
     *
     * @param  list<array<string, mixed>>  $items  each with employee_id, start_time and end_time
     */
    public static function clash(array $items, ?int $ignoreAppointmentId = null): ?string
    {
        foreach ($items as $index => $item) {
            foreach (array_slice($items, $index + 1) as $other) {
                if ($item['employee_id'] === $other['employee_id'] && $item['start_time'] < $other['end_time'] && $item['end_time'] > $other['start_time']) {
                    return sprintf('%s cannot do two services at the same time.', User::query()->whereKey($item['employee_id'])->value('name') ?? 'The staff member');
                }
            }
        }

        $busy = AppointmentItem::query()
            ->where(function (Builder $query) use ($items): void {
                foreach ($items as $item) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('employee_id', $item['employee_id'])
                        ->where('start_time', '<', $item['end_time'])
                        ->where('end_time', '>', $item['start_time']));
                }
            })
            ->whereHas('appointment', fn (Builder $q) => $q
                ->whereNotIn('status', self::RELEASED_STATUSES)
                ->when($ignoreAppointmentId, fn (Builder $q, int $id) => $q->whereKeyNot($id)))
            ->with('employee:id,name')
            ->orderBy('start_time')
            ->first();

        return $busy
            ? sprintf('%s is busy %s – %s with another service.', $busy->employee?->name ?? 'The staff member', $busy->start_time->format('H:i'), $busy->end_time->format('H:i'))
            : null;
    }
}
