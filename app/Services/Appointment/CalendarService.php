<?php

namespace App\Services\Appointment;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductColours;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
    public const RELATIONS = ['account:id,name,mobile', 'items:id,appointment_id,service_id,employee_id', 'items.service:id,name,time,mrp', 'items.employee:id,name'];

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
     * who does it (a staff-scoped viewer does all of them), ending once the
     * services are done.
     *
     * @param  array{account_id: int|string, date: string, start_time: string, status: string, notes?: ?string, items: list<array{service_id: int|string, employee_id?: int|string|null}>}  $data
     * @return array<string, mixed>
     *
     * @throws RuntimeException when one of the staff is busy in that window
     */
    public function bookingPayload(array $data): array
    {
        $items = collect($this->assignStaff($data['items']))
            ->unique(fn (array $item): string => $item['service_id'].'-'.$item['employee_id'])
            ->values()
            ->all();
        $start = Carbon::parse($data['date'].' '.$data['start_time']);
        $end = $start->copy()->addMinutes(self::minutesOfItems($items));

        $this->guardClash(array_values(array_unique(array_column($items, 'employee_id'))), $start, $end);

        return [
            ...$this->bookingAttributes($data, $start, $end, $items),
            'branch_id' => $this->branchId,
            'color' => '#3788d8',
        ];
    }

    /**
     * What a new and an edited booking save alike.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{id?: int, service_id: int, employee_id: int}>  $items
     * @return array<string, mixed>
     */
    private function bookingAttributes(array $data, CarbonInterface $start, CarbonInterface $end, array $items): array
    {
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
     *
     * @param  array{account_id: int|string, date: string, start_time: string, minutes: int|string, status: string, notes?: ?string, items: list<array{id?: int|string|null, service_id: int|string, employee_id: int|string}>}  $data
     * @return array<string, mixed>
     *
     * @throws RuntimeException when one of the staff is busy in that window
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
            ];
        }

        $start = Carbon::parse($data['date'].' '.$data['start_time']);
        $end = $start->copy()->addMinutes((int) $data['minutes']);
        if (! in_array($data['status'], self::RELEASED_STATUSES, true)) {
            $this->guardClash(array_values(array_unique(array_column($items, 'employee_id'))), $start, $end, $appointment->id);
        }

        return [
            ...$this->bookingAttributes($data, $start, $end, $items),
            'branch_id' => $appointment->branch_id,
            'removed_item_ids' => $left->modelKeys(),
        ];
    }

    /**
     * The services to add to an appointment, each with who does it, once the
     * longer appointment is known to fit everyone's day.
     *
     * @param  list<array{service_id: int|string, employee_id?: int|string|null}>  $items
     * @return list<array{service_id: int, employee_id: int}>
     *
     * @throws RuntimeException when a service has nobody on it or someone is busy
     */
    public function addedServices(Appointment $appointment, array $items): array
    {
        $items = $this->assignStaff($items);
        if (in_array(0, array_column($items, 'employee_id'), true)) {
            throw new RuntimeException('Choose who does each service.');
        }

        $employees = $appointment->items->pluck('employee_id')->merge(array_column($items, 'employee_id'))->unique()->values()->all();
        $this->guardClash($employees, $appointment->start_time, $appointment->end_time->copy()->addMinutes(self::minutesOfItems($items)), $appointment->id);

        return $items;
    }

    /**
     * @param  list<array{service_id: int|string, employee_id?: int|string|null}>  $items
     * @return list<array{service_id: int, employee_id: int}>
     */
    private function assignStaff(array $items): array
    {
        $scoped = $this->staffScoped();

        return array_values(array_map(fn (array $item): array => [
            'service_id' => (int) $item['service_id'],
            'employee_id' => $scoped ? (int) $this->viewer->id : (int) ($item['employee_id'] ?? 0),
        ], $items));
    }

    /**
     * @param  list<int>  $employeeIds
     *
     * @throws RuntimeException
     */
    private function guardClash(array $employeeIds, CarbonInterface $start, CarbonInterface $end, ?int $ignoreAppointmentId = null): void
    {
        $clash = self::clash($employeeIds, $start, $end, $ignoreAppointmentId);
        if ($clash) {
            throw new RuntimeException($clash);
        }
    }

    /**
     * @param  list<array{service_id: int}>  $items
     */
    public static function minutesOfItems(array $items): int
    {
        $services = Product::query()->whereKey(array_column($items, 'service_id'))->get(['id', 'time'])->keyBy('id');

        return array_sum(array_map(fn (array $item): int => self::minutesFor($services->get($item['service_id'])), $items));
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
