<?php

namespace App\Services\Appointment;

use App\Models\Account;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A client's earlier visits for the salon calendar's "History" panel: their
 * other appointments and the POS sales of services that never came from an
 * appointment (a checked-out appointment's sale is shown as the appointment).
 * A staff-scoped viewer sees the services and who did them, but no prices.
 */
class ClientHistory
{
    /** The most visits returned, newest first; the page filters them. */
    public const LIMIT = 200;

    public function __construct(public bool $staffScoped) {}

    /**
     * @return array{
     *     customer: array{name: ?string, mobile: ?string},
     *     walk_in: bool,
     *     summary: array<string, mixed>,
     *     visits: list<array<string, mixed>>
     * }
     */
    public function for(Appointment $current): array
    {
        $account = Account::query()->find($current->account_id, ['id', 'name', 'mobile', 'slug']);
        $walkIn = ! $account || $account->slug === 'general_customer';

        $visits = $walkIn ? collect() : $this->appointments($current)
            ->concat($this->sales($account->id))
            ->sortByDesc('at')
            ->take(self::LIMIT)
            ->values();

        return [
            'customer' => ['name' => $account?->name, 'mobile' => $this->staffScoped ? null : $account?->mobile],
            'walk_in' => $walkIn,
            'summary' => $this->summary($visits),
            'visits' => $visits->map(fn (array $visit): array => collect($visit)->except('at')->all())->all(),
        ];
    }

    /**
     * Totals over the visits that took place (not upcoming, cancelled or unanswered).
     *
     * @param  Collection<int, array<string, mixed>>  $visits
     * @return array<string, mixed>
     */
    private function summary(Collection $visits): array
    {
        $past = $visits->where('upcoming', false)->whereNotIn('status', CalendarService::RELEASED_STATUSES)->values();
        $services = $past->flatMap(fn (array $visit): array => $visit['services']);
        $spent = $this->staffScoped ? null : round((float) $past->sum('total'), 2);

        return [
            'visits' => $past->count(),
            'upcoming' => $visits->where('upcoming', true)->whereNotIn('status', [...CalendarService::RELEASED_STATUSES, 'completed'])->count(),
            'cancelled' => $visits->whereIn('status', CalendarService::RELEASED_STATUSES)->count(),
            'first_visit' => $past->last()['date'] ?? null,
            'last_visit' => $past->first()['date'] ?? null,
            'spent' => $spent,
            'average' => $spent === null || $past->isEmpty() ? null : round($spent / $past->count(), 2),
            'top_service' => $this->mostCommon($services->pluck('name')),
            'top_staff' => $this->mostCommon($services->pluck('employee')),
        ];
    }

    /**
     * @param  Collection<int, ?string>  $names
     * @return array{name: string, count: int}|null
     */
    private function mostCommon(Collection $names): ?array
    {
        $counts = $names->filter()->countBy()->sortDesc();

        return $counts->isEmpty() ? null : ['name' => (string) $counts->keys()->first(), 'count' => (int) $counts->first()];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function appointments(Appointment $current): Collection
    {
        return Appointment::query()
            ->where('account_id', $current->account_id)
            ->whereKeyNot($current->id)
            ->with(['branch:id,name', 'createdBy:id,name', 'sale:id,invoice_no', 'items.service:id,name,mrp', 'items.employee:id,name'])
            ->latest('start_time')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (Appointment $appointment): array {
                $services = $appointment->items
                    ->sortBy(['start_time', 'id'])
                    ->map(fn (AppointmentItem $item): array => [
                        'name' => $item->service?->name,
                        'employee_id' => $item->employee_id,
                        'employee' => $item->employee?->name,
                        'from' => $item->start_time?->format('H:i'),
                        'to' => $item->end_time?->format('H:i'),
                        'minutes' => $item->start_time && $item->end_time ? (int) $item->start_time->diffInMinutes($item->end_time) : null,
                        'price' => $this->staffScoped ? null : (float) $item->service?->mrp,
                    ])
                    ->values();

                return [
                    'key' => "appointment-{$appointment->id}",
                    'kind' => 'appointment',
                    'at' => $appointment->start_time->format('Y-m-d H:i'),
                    'date' => $appointment->start_time->format('Y-m-d'),
                    'time' => $appointment->start_time->format('H:i'),
                    'end' => $appointment->end_time?->format('H:i'),
                    'status' => $appointment->status,
                    'upcoming' => $appointment->start_time->isFuture(),
                    'reference' => $appointment->sale?->invoice_no,
                    'branch' => $appointment->branch?->name,
                    'booked_by' => $appointment->createdBy?->name,
                    'notes' => $appointment->notes,
                    'services' => $services->all(),
                    'total' => $this->staffScoped ? null : round((float) $services->sum('price'), 2),
                ];
            });
    }

    /**
     * Completed sales of services to the client that no appointment was checked out into.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function sales(int $accountId): Collection
    {
        $serviceLines = fn (Builder|HasMany $query): Builder|HasMany => $query->whereHas('product', fn (Builder $product): Builder => $product->where('type', 'service'));

        return Sale::query()
            ->completed()
            ->where('account_id', $accountId)
            ->whereNotIn('id', Appointment::query()->where('account_id', $accountId)->whereNotNull('sale_id')->select('sale_id'))
            ->whereHas('items', $serviceLines)
            ->with(['branch:id,name', 'createdUser:id,name', 'items' => $serviceLines, 'items.product:id,name,type', 'items.employee:id,name'])
            ->latest('date')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['id', 'branch_id', 'invoice_no', 'date', 'created_by', 'created_at'])
            ->map(function (Sale $sale): array {
                $services = $sale->items->map(fn (SaleItem $item): array => [
                    'name' => $item->product?->name,
                    'employee_id' => $item->employee_id,
                    'employee' => $item->employee?->name,
                    'from' => null,
                    'to' => null,
                    'minutes' => null,
                    'price' => $this->staffScoped ? null : (float) $item->total,
                ])->values();

                return [
                    'key' => "sale-{$sale->id}",
                    'kind' => 'sale',
                    'at' => $sale->date.' '.($sale->created_at?->format('H:i') ?? '00:00'),
                    'date' => (string) $sale->date,
                    'time' => null,
                    'end' => null,
                    'status' => 'sale',
                    'upcoming' => false,
                    'reference' => $sale->invoice_no,
                    'branch' => $sale->branch?->name,
                    'booked_by' => $sale->createdUser?->name,
                    'notes' => null,
                    'services' => $services->all(),
                    'total' => $this->staffScoped ? null : round((float) $services->sum('price'), 2),
                ];
            });
    }
}
