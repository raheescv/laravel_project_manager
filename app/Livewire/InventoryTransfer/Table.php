<?php

namespace App\Livewire\InventoryTransfer;

use App\Actions\InventoryTransfer\DeleteAction;
use App\Models\InventoryTransfer;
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

    public $to_branch_id = '';

    public $from_branch_id = '';

    /** Transfers this branch sends or receives. */
    public $branch_id = '';

    /** Show only requests the current branch has to approve, whatever the other filters say. */
    public bool $awaiting_approval = false;

    public $limit = 10;

    public $selected = [];

    public $selectAll = false;

    public $sortField = 'id';

    public $sortDirection = 'desc';

    protected $paginationTheme = 'bootstrap';

    protected $listeners = [
        'InventoryTransfer-Refresh-Component' => '$refresh',
    ];

    public function mount()
    {
        $this->from_date = date('Y-m-d');
        $this->to_date = date('Y-m-d');
        $this->branch_id = session('branch_id');
        $this->from_branch_id = '';
        $this->to_branch_id = '';
    }

    public function delete()
    {
        abort_unless(auth()->user()?->can('inventory transfer.delete'), 403);
        try {
            DB::beginTransaction();
            if (! count($this->selected)) {
                throw new \Exception('Please select any item to delete.', 1);
            }
            foreach ($this->selected as $id) {
                $response = (new DeleteAction())->execute($id, Auth::id());
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }
            }
            DB::commit();
            $this->dispatch('success', ['message' => 'Successfully Deleted '.count($this->selected).' items']);
            if (count($this->selected) > 10) {
                $this->resetPage();
            }
            $this->selected = [];

            $this->selectAll = false;
            $this->dispatch('RefreshProductTable');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function toggleAwaitingApproval(): void
    {
        $this->awaiting_approval = ! $this->awaiting_approval;
        $this->resetPage();
    }

    public function updated($key, $value)
    {
        if (! in_array($key, ['SelectAll']) && ! preg_match('/^selected\..*/', $key)) {
            $this->resetPage();
        }
    }

    public function updatedSelectAll($value)
    {
        if ($value) {
            $this->selected = InventoryTransfer::latest()->limit(2000)->pluck('id')->toArray();
        } else {
            $this->selected = [];
        }
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
    }

    public function render()
    {
        $awaitingApprovalCount = InventoryTransfer::query()->awaitingApprovalBy(session('branch_id'))->count();

        $data = InventoryTransfer::with('fromBranch:id,name', 'toBranch:id,name')
            ->orderBy($this->sortField, $this->sortDirection)
            ->when($this->awaiting_approval, fn ($query) => $query->awaitingApprovalBy(session('branch_id')))
            ->when($this->search ?? '', function ($query, $value) {
                return $query->where(function ($q) use ($value): void {
                    $value = trim($value);
                    $q->where('description', 'like', "%{$value}%")
                        ->orWhere('status', 'like', "%{$value}%");
                });
            })
            ->when(! $this->awaiting_approval ? ($this->from_date ?? '') : '', function ($query, $value) {
                return $query->where('date', '>=', date('Y-m-d', strtotime($value)));
            })
            ->when(! $this->awaiting_approval ? ($this->to_date ?? '') : '', function ($query, $value) {
                return $query->where('date', '<=', date('Y-m-d', strtotime($value)));
            })
            ->when(! $this->awaiting_approval ? ($this->status ?? '') : '', function ($query, $value) {
                return $query->where('status', $value);
            })
            ->when(! $this->awaiting_approval ? ($this->to_branch_id ?? '') : '', function ($query, $value) {
                return $query->where('to_branch_id', $value);
            })
            ->when(! $this->awaiting_approval ? ($this->from_branch_id ?? '') : '', function ($query, $value) {
                return $query->where('from_branch_id', $value);
            })
            ->when(! $this->awaiting_approval ? ($this->branch_id ?? '') : '', function ($query, $value) {
                return $query->where(fn ($q) => $q->where('from_branch_id', $value)->orWhere('to_branch_id', $value));
            })
            ->latest()
            ->paginate($this->limit);

        return view('livewire.inventory-transfer.table', [
            'data' => $data,
            'awaitingApprovalCount' => $awaitingApprovalCount,
        ]);
    }
}
