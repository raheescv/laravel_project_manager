<?php

namespace App\Services\Appointment;

use App\Models\CategoryEmployee;
use App\Models\Product;
use App\Models\User;
use RuntimeException;

/**
 * Who may do a service, from Employee → Service Staff: a service's main
 * category lists its employees there. A category nobody is listed for is open
 * to every employee, so a salon that never fills the page books as before.
 */
class ServiceStaff
{
    /** @var array<int, list<int>>|null */
    private ?array $byCategory = null;

    /**
     * Employee ids per main category, for the categories that have any.
     *
     * @return array<int, list<int>>
     */
    public function byCategory(): array
    {
        return $this->byCategory ??= CategoryEmployee::query()
            ->orderBy('employee_id')
            ->get(['category_id', 'employee_id'])
            ->groupBy('category_id')
            ->map(fn ($rows): array => $rows->pluck('employee_id')->map(fn ($id): int => (int) $id)->values()->all())
            ->all();
    }

    /**
     * The employees who may do services of this main category, or null when anyone may.
     *
     * @return list<int>|null
     */
    public function forCategory(?int $categoryId): ?array
    {
        return $categoryId ? ($this->byCategory()[$categoryId] ?? null) : null;
    }

    public function allows(?int $categoryId, int $employeeId): bool
    {
        $allowed = $this->forCategory($categoryId);

        return $allowed === null || in_array($employeeId, $allowed, true);
    }

    /**
     * @throws RuntimeException when the employee is not listed for the service's category
     */
    public function ensureCanDo(int $serviceId, int $employeeId): void
    {
        $service = Product::query()->with('mainCategory:id,name')->find($serviceId, ['id', 'name', 'main_category_id']);
        if (! $service || $this->allows($service->main_category_id, $employeeId)) {
            return;
        }

        $employee = User::query()->whereKey($employeeId)->value('name') ?? 'This employee';
        $category = $service->mainCategory?->name ?? 'this category';

        throw new RuntimeException("{$employee} does not do {$category} services, so cannot take {$service->name}.");
    }
}
