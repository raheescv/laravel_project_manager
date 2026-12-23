<?php

namespace App\Livewire\EmployeeInventory;

use App\Actions\EmployeeInventory\TransferAction;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Employee Holdings" — every employee of the current branch who has stock on
 * their name, each with the products they hold. The read-out side of the
 * Dispatch Desk ({@see Page}); a line can be sent back to the branch from here.
 */
class Holdings extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $search = '';

    public int $limit = 10;

    public $branch_id;

    public function mount(): void
    {
        abort_unless(Auth::user()->can('inventory.transfer'), 403);

        $this->branch_id = session('branch_id');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLimit(): void
    {
        $this->resetPage();
    }

    /**
     * Send one holding back to branch stock, in full.
     */
    public function returnToBranch($inventoryId): void
    {
        $inventory = Inventory::query()
            ->where('branch_id', $this->branch_id)
            ->whereNotNull('employee_id')
            ->where('id', $inventoryId)
            ->first();

        if (! $inventory || $inventory->quantity <= 0) {
            $this->dispatch('error', ['message' => 'Nothing left to return on that line']);

            return;
        }

        $response = (new TransferAction())->execute([
            'inventory_id' => $inventory->id,
            'quantity' => $inventory->quantity,
            'reason' => 'Returned to branch stock',
        ], Auth::id());

        $this->dispatch($response['success'] ? 'success' : 'error', ['message' => $response['message']]);
    }

    public function render(): View
    {
        $employees = $this->employees();

        return view('livewire.employee-inventory.holdings', [
            'branch' => Branch::find($this->branch_id),
            'employees' => $employees,
            'totals' => $this->totals(),
        ]);
    }

    /**
     * One page of employees holding stock, each with the lines that match the
     * search: all their lines when the employee matches, else only the products
     * that do.
     */
    private function employees(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return User::query()
            ->with('designation:id,name')
            ->whereHas('inventories', fn (Builder $query) => $this->heldStock($query, $search))
            ->with(['inventories' => function ($query) use ($search): void {
                $this->heldStock($query, $search)
                    ->with('product:id,name,code')
                    ->orderByDesc('updated_at');
            }])
            ->orderBy('name')
            ->paginate($this->limit);
    }

    /**
     * Stock on an employee's name in this branch, narrowed by the search to the
     * employee (name/code/mobile) or the product (name/code/barcode/batch).
     */
    private function heldStock($query, string $search)
    {
        return $query
            ->where('inventories.branch_id', $this->branch_id)
            ->where('inventories.quantity', '>', 0)
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('inventories.barcode', 'like', "%{$search}%")
                        ->orWhere('inventories.batch', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($product) use ($search): void {
                            $product->where('name', 'like', "%{$search}%")
                                ->orWhere('name_arabic', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('employee', function ($employee) use ($search): void {
                            $employee->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->orWhere('mobile', 'like', "%{$search}%");
                        });
                });
            });
    }

    /**
     * Branch-wide figures for the deck, ignoring the search.
     *
     * @return array{employees:int,lines:int,units:float,value:float}
     */
    private function totals(): array
    {
        $row = Inventory::query()
            ->where('branch_id', $this->branch_id)
            ->whereNotNull('employee_id')
            ->where('quantity', '>', 0)
            ->selectRaw('COUNT(DISTINCT employee_id) as employees, COUNT(*) as line_count, SUM(quantity) as units, SUM(quantity * cost) as value')
            ->first();

        return [
            'employees' => (int) $row?->employees,
            'lines' => (int) $row?->line_count,
            'units' => (float) $row?->units,
            'value' => (float) $row?->value,
        ];
    }
}
