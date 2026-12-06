<?php

namespace App\Livewire\InventoryTransfer;

use App\Actions\InventoryTransfer\ApproveAction;
use App\Actions\InventoryTransfer\CancelRequestAction;
use App\Actions\InventoryTransfer\ConfirmReceiptAction;
use App\Actions\InventoryTransfer\RejectAction;
use App\Models\InventoryLog;
use App\Models\InventoryTransfer;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class View extends Component
{
    public $fromBranch;

    public $toBranch;

    public $table_id;

    public $inventory_id;

    public $barcode_key;

    public $model;

    public $logs;

    /** @var array<int|string, float|int|string|null> approved quantity keyed by transfer item id */
    public array $approvedQuantities = [];

    public string $responseNote = '';

    public function refresh()
    {
        $this->mount($this->table_id);
    }

    public function mount($table_id)
    {
        $this->table_id = $table_id;
        $this->model = InventoryTransfer::with(
            'fromBranch:id,name',
            'toBranch:id,name',
            'items.product:id,name',
            'items.inventory',
            'journals.entries.account',
            'journals.entries.branch',
            'createdBy:id,name',
            'approvedBy:id,name',
            'rejectedBy:id,name',
            'receivedBy:id,name',
        )->find($this->table_id);
        if (! $this->model) {
            return redirect()->route('inventory::transfer::index');
        }
        $this->approvedQuantities = $this->model->items
            ->mapWithKeys(fn ($item) => [$item->id => round((float) $item->quantity, 3)])
            ->all();
        $this->logs = InventoryLog::where('model', 'InventoryTransfer')->where('model_id', $this->table_id)->get();
    }

    /**
     * The current branch is the one that has to answer this request.
     */
    public function canRespond(): bool
    {
        return $this->model->isAwaitingApproval()
            && $this->model->approvingBranchId() === (int) session('branch_id')
            && (bool) auth()->user()?->can('inventory transfer.approve');
    }

    /**
     * The requesting branch confirms what a dispatched stock request delivered.
     */
    public function canConfirmReceipt(): bool
    {
        return $this->model->isAwaitingReceipt()
            && (int) $this->model->to_branch_id === (int) session('branch_id')
            && (bool) auth()->user()?->can('inventory transfer.approve');
    }

    /**
     * Names of the users who have to act next, for the waiting banner.
     *
     * @return array<int, string>
     */
    public function approverNames(): array
    {
        return match (true) {
            $this->model->isAwaitingApproval() => $this->model->approvers()->pluck('name')->all(),
            $this->model->isAwaitingReceipt() => $this->model->receivers()->pluck('name')->all(),
            default => [],
        };
    }

    /**
     * The current branch raised this request and may still withdraw it.
     */
    public function canCancelRequest(): bool
    {
        $user = auth()->user();

        return $this->model->isAwaitingApproval()
            && $this->model->initiatingBranchId() === (int) session('branch_id')
            && ($user?->can('inventory transfer.create') || (int) $this->model->created_by === (int) $user?->id);
    }

    public function approve()
    {
        abort_unless($this->canRespond(), 403);
        $this->respond(fn () => (new ApproveAction())->execute((int) $this->table_id, $this->approvedQuantities, (int) Auth::id(), (int) session('branch_id'), trim($this->responseNote)));
    }

    public function confirmReceipt()
    {
        abort_unless($this->canConfirmReceipt(), 403);
        $this->respond(fn () => (new ConfirmReceiptAction())->execute((int) $this->table_id, $this->approvedQuantities, (int) Auth::id(), (int) session('branch_id'), trim($this->responseNote)));
    }

    public function reject()
    {
        abort_unless($this->canRespond() || $this->canConfirmReceipt(), 403);
        $this->respond(fn () => (new RejectAction())->execute((int) $this->table_id, (int) Auth::id(), (int) session('branch_id'), trim($this->responseNote)));
    }

    public function cancelRequest()
    {
        abort_unless($this->canCancelRequest(), 403);
        $this->respond(fn () => (new CancelRequestAction())->execute((int) $this->table_id, (int) Auth::id(), (int) session('branch_id')));
    }

    /**
     * @param  callable(): array{success: bool, message: string}  $callback
     */
    protected function respond(callable $callback): void
    {
        try {
            DB::beginTransaction();
            $response = $callback();
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();
            $this->responseNote = '';
            $this->dispatch('success', ['message' => $response['message']]);
            $this->mount($this->table_id);
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    public function render()
    {
        return view('livewire.inventory-transfer.view');
    }
}
