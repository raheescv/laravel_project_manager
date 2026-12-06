<?php

namespace App\Livewire\KitchenProduction;

use App\Actions\KitchenProduction\CancelAction;
use App\Actions\KitchenProduction\DeleteAction;
use App\Models\KitchenProduction;
use Exception;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class View extends Component
{
    public int $table_id;

    public function mount(int $table_id): void
    {
        $this->table_id = $table_id;
    }

    public function cancel(): void
    {
        abort_unless(auth()->user()?->can('kitchen production.cancel'), 403);
        try {
            DB::beginTransaction();
            $response = (new CancelAction())->execute($this->table_id, Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();
            $this->dispatch('success', ['message' => $response['message']]);
        } catch (\Throwable $th) {
            DB::rollback();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    public function delete()
    {
        abort_unless(auth()->user()?->can('kitchen production.delete'), 403);
        try {
            DB::beginTransaction();
            $response = (new DeleteAction())->execute($this->table_id, Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();
            session()->flash('success', $response['message']);

            return redirect()->route('kitchen-production::index');
        } catch (\Throwable $th) {
            DB::rollback();
            $this->dispatch('error', ['message' => $th->getMessage()]);
        }
    }

    public function render(): ViewContract
    {
        $model = KitchenProduction::with([
            'items.product:id,name,code',
            'items.inventory:id,barcode,quantity',
            'branch:id,name',
            'createdBy:id,name',
            'completedBy:id,name',
            'cancelledBy:id,name',
        ])->findOrFail($this->table_id);

        return view('livewire.kitchen-production.view', compact('model'));
    }
}
