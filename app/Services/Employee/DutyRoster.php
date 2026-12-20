<?php

namespace App\Services\Employee;

use App\Models\CategoryEmployee;
use App\Models\EmployeeDuty;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Employee → Duty Roster for one branch: a week of the salon's hours
 * (Settings → Working Day, Holidays) and, per employee, the weekly pattern
 * plus that week's one-day changes. The page works out each day from these,
 * so a draft can be edited before it is saved.
 */
class DutyRoster
{
    public function __construct(private int $branchId) {}

    /**
     * The active employees of the branch, by name.
     *
     * @return Collection<int, User>
     */
    public function staff(): Collection
    {
        return User::query()
            ->employee()
            ->active()
            ->whereHas('branches', fn (Builder $query) => $query->where('user_has_branches.branch_id', $this->branchId))
            ->with('designation:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'designation_id']);
    }

    /**
     * @return list<int>
     */
    public function staffIds(): array
    {
        return $this->staff()->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * The week (Sunday to Saturday) holding the given day.
     *
     * @return array{
     *     week: string,
     *     days: list<array{date: string, weekday: int, open: ?string, close: ?string, holiday: ?string}>,
     *     staff: list<array{id: int, name: string, role: ?string, categories: list<int>, pattern: list<array<string, ?string>>, dates: array<string, array<string, ?string>>}>,
     *     categories: list<array{id: int, name: string}>
     * }
     */
    public function week(CarbonInterface $day): array
    {
        $from = $day->copy()->startOfDay()->subDays($day->dayOfWeek);
        $to = $from->copy()->addDays(6);
        $days = DutyHours::days($from, $to);

        $staff = $this->staff();
        $ids = $staff->pluck('id');
        $duties = EmployeeDuty::query()
            ->whereIn('employee_id', $ids)
            ->where(fn (Builder $query) => $query->whereNotNull('weekday')->orWhereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->get()
            ->groupBy('employee_id');
        $mapped = CategoryEmployee::query()->whereIn('employee_id', $ids)->with('category:id,name')->get();
        $categoriesOf = $mapped->groupBy('employee_id');

        return [
            'week' => $from->toDateString(),
            'days' => $days,
            'staff' => $staff->map(function (User $user) use ($duties, $categoriesOf): array {
                $rows = $duties->get($user->id, collect());
                $pattern = [];
                for ($weekday = 0; $weekday < 7; $weekday++) {
                    $row = $rows->firstWhere('weekday', $weekday);
                    $pattern[] = $row ? $row->toDuty() : EmployeeDuty::standard();
                }

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->designation?->name,
                    'categories' => $categoriesOf->get($user->id, collect())->pluck('category_id')->map(fn ($id): int => (int) $id)->values()->all(),
                    'pattern' => $pattern,
                    'dates' => (object) $rows->whereNotNull('date')->mapWithKeys(fn (EmployeeDuty $row): array => [$row->date->toDateString() => $row->toDuty()])->all(),
                ];
            })->values()->all(),
            'categories' => $mapped->pluck('category')->filter()->unique('id')->sortBy('name')
                ->map(fn ($category): array => ['id' => $category->id, 'name' => $category->name])->values()->all(),
        ];
    }
}
