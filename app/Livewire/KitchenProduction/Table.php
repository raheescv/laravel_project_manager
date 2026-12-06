<?php

namespace App\Livewire\KitchenProduction;

use App\Actions\KitchenProduction\DeleteAction;
use App\Models\KitchenProduction;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class Table extends Component
{
    use WithPagination;

    public $search = '';

    public $from_date = '';

    public $to_date = '';

    public $status = '';

    public $branch_id = '';

    public $limit = 20;

    /** @var array<int, int|string> */
    public $selected = [];

    public $selectAll = false;

    public $sortField = 'kitchen_productions.id';

    public $sortDirection = 'desc';

    protected $paginationTheme = 'bootstrap';

    protected $listeners = [
        'KitchenProduction-Refresh-Component' => '$refresh',
    ];

    /** @var array<int, string> */
    private const SORTABLE = [
        'kitchen_productions.id',
        'kitchen_productions.date',
        'kitchen_productions.title',
        'kitchen_productions.total_quantity',
        'kitchen_productions.status',
    ];

    public function mount(): void
    {
        $this->from_date = date('Y-m-d');
        $this->to_date = date('Y-m-d');
        $this->branch_id = session('branch_id');
    }

    public function delete(): void
    {
        abort_unless(auth()->user()?->can('kitchen production.delete'), 403);
        try {
            DB::beginTransaction();
            if (! count($this->selected)) {
                throw new \Exception('Please select any item to delete.', 1);
            }
            foreach ($this->selected as $id) {
                $response = (new DeleteAction())->execute((int) $id, Auth::id());
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }
            }
            DB::commit();
            $this->dispatch('success', ['message' => 'Successfully Deleted '.count($this->selected).' items']);
            $this->selected = [];
            $this->selectAll = false;
            $this->resetPage();
        } catch (\Throwable $th) {
            DB::rollback();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    public function updated($key, $value): void
    {
        if ($key !== 'selectAll' && ! preg_match('/^selected\..*/', $key) && $key !== 'selected') {
            $this->resetPage();
        }
    }

    public function updatedSelectAll($value): void
    {
        $this->selected = $value ? $this->query()->limit(2000)->pluck('kitchen_productions.id')->map(fn ($id): string => (string) $id)->all() : [];
    }

    public function sortBy($field): void
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
    }

    private function query()
    {
        return KitchenProduction::query()
            ->when($this->search, function ($query, $value): void {
                $value = trim($value);
                $query->where(function ($q) use ($value): void {
                    $q->where('kitchen_productions.title', 'like', "%{$value}%")
                        ->orWhere('kitchen_productions.remarks', 'like', "%{$value}%")
                        ->orWhere('kitchen_productions.id', ltrim(preg_replace('/^KP-?/i', '', $value), '0') ?: 0)
                        ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', "%{$value}%"));
                });
            })
            ->when($this->from_date, fn ($query, $value) => $query->whereDate('kitchen_productions.date', '>=', $value))
            ->when($this->to_date, fn ($query, $value) => $query->whereDate('kitchen_productions.date', '<=', $value))
            ->when($this->status, fn ($query, $value) => $query->where('kitchen_productions.status', $value))
            ->when($this->branch_id, fn ($query, $value) => $query->where('kitchen_productions.branch_id', $value));
    }

    public function render(): View
    {
        $sortField = in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'kitchen_productions.id';

        $data = $this->query()
            ->with('branch:id,name', 'createdBy:id,name')
            ->withCount('items')
            ->orderBy($sortField, $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->paginate($this->limit);

        return view('livewire.kitchen-production.table', [
            'data' => $data,
        ]);
    }
}
