<?php

namespace App\Livewire\User\ServiceStaff;

use App\Actions\CategoryEmployee\SyncAction;
use App\Actions\CategoryEmployee\ToggleAction;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CategoryEmployee;
use App\Models\User;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Employee → Service Staff: which employees do the services of each main
 * category. Bookings then offer only those employees for the category's
 * services; a category with nobody ticked stays open to everyone.
 */
class Table extends Component
{
    public string $search = '';

    /** @var int|string */
    public $branch_id = '';

    public bool $allCategories = false;

    public function mount(): void
    {
        $this->branch_id = session('branch_id') ?? '';
    }

    public function toggle(int $categoryId, int $employeeId): void
    {
        abort_unless(auth()->user()?->can('employee service staff.edit'), 403);
        try {
            DB::beginTransaction();
            $response = (new ToggleAction())->execute($categoryId, $employeeId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollback();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    public function assignAll(int $categoryId): void
    {
        $scope = $this->employees()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $this->sync($categoryId, $scope, $scope, 'Every listed employee now does this category.');
    }

    public function clear(int $categoryId): void
    {
        $scope = $this->employees()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $this->sync($categoryId, [], $scope, 'Cleared: anyone can be booked for this category.');
    }

    /**
     * @param  list<int>  $employeeIds
     * @param  list<int>  $scope
     */
    private function sync(int $categoryId, array $employeeIds, array $scope, string $message): void
    {
        abort_unless(auth()->user()?->can('employee service staff.edit'), 403);
        try {
            DB::beginTransaction();
            $response = (new SyncAction())->execute($categoryId, $employeeIds, $scope);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();
            $this->dispatch('success', ['message' => $message]);
        } catch (\Throwable $th) {
            DB::rollback();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    /** @return Collection<int, User> */
    private function employees(): Collection
    {
        return User::query()
            ->employee()
            ->active()
            ->with('designation:id,name')
            ->when($this->branch_id, fn (Builder $query, $branchId): Builder => $query->whereHas('branches', fn (Builder $q): Builder => $q->where('user_has_branches.branch_id', $branchId)))
            ->orderBy('name')
            ->get(['id', 'name', 'designation_id']);
    }

    /** @return Collection<int, Category> */
    private function categories(): Collection
    {
        $services = fn (Builder $query): Builder => $query->service()->active();

        return Category::query()
            ->when(
                $this->allCategories,
                fn (Builder $query): Builder => $query->where(fn (Builder $q): Builder => $q->whereNull('parent_id')->orWhereHas('products', $services)),
                fn (Builder $query): Builder => $query->whereHas('products', $services),
            )
            ->when(trim($this->search), fn (Builder $query, string $value): Builder => $query->where('name', 'like', "%{$value}%"))
            ->withCount(['products as services_count' => $services])
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function render(): View
    {
        $categories = $this->categories();
        $links = CategoryEmployee::query()
            ->whereIn('category_id', $categories->pluck('id'))
            ->get(['category_id', 'employee_id'])
            ->groupBy('category_id')
            ->map(fn ($rows): array => $rows->pluck('employee_id')->map(fn ($id): int => (int) $id)->all());

        return view('livewire.user.service-staff.table', [
            'categories' => $categories,
            'employees' => $this->employees(),
            'links' => $links,
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
            'canEdit' => (bool) auth()->user()?->can('employee service staff.edit'),
        ]);
    }
}
