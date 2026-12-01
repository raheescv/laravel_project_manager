<?php

namespace App\Livewire\RentOut\Tabs;

use App\Actions\RentOut\Security\DeleteAction;
use App\Livewire\RentOut\Concerns\ExportsAgreementTab;
use App\Models\RentOut;
use App\Models\RentOutSecurity;
use App\Support\RentOutConfig;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class SecurityTab extends Component
{
    use ExportsAgreementTab;

    public $rentOutId;

    public function mount($rentOutId)
    {
        $this->rentOutId = $rentOutId;
    }

    #[On('rent-out-updated')]
    public function refresh() {}

    public function openSecurityModal()
    {
        $rentOut = RentOut::find($this->rentOutId);

        $this->dispatch('open-security-modal',
            form: [
                'rent_out_id' => $rentOut->id,
                'amount' => 0,
                'account_id' => '',
                'bank_name' => '',
                'cheque_no' => '',
                'type' => 'deposit',
                'status' => 'submitted',
                'due_date' => now()->format('Y-m-d'),
                'collected_date' => now()->format('Y-m-d'),
                'returned_date' => '',
                'remarks' => '',
            ],
            editingId: null,
        );
    }

    public function editSecurity($id)
    {
        $security = RentOutSecurity::find($id);
        if (! $security) {
            return;
        }

        $this->dispatch('open-security-modal',
            form: [
                'rent_out_id' => $security->rent_out_id,
                'amount' => $security->amount,
                'account_id' => $security->account_id,
                'bank_name' => $security->bank_name ?? '',
                'cheque_no' => $security->cheque_no ?? '',
                'type' => $security->type->value,
                'status' => $security->status->value,
                'due_date' => $security->due_date?->format('Y-m-d') ?? '',
                'collected_date' => $security->collected_date?->format('Y-m-d') ?? '',
                'returned_date' => $security->returned_date?->format('Y-m-d') ?? '',
                'remarks' => $security->remarks ?? '',
            ],
            editingId: $id,
        );
    }

    public function deleteSecurity($id)
    {
        abort_unless(auth()->user()?->can('rent out security.delete'), 403);
        try {
            DB::beginTransaction();
            $response = (new DeleteAction())->execute($id);
            if (! $response['success']) {
                throw new \Exception($response['message']);
            }
            DB::commit();
            $this->dispatch('rent-out-updated');
            $this->dispatch('success', message: $response['message']);
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    protected function exportSlug(): string
    {
        return 'security';
    }

    protected function exportHeadings(): array
    {
        return ['#', 'Amount', 'Payment Method', 'Cheque No', 'Bank', 'Type', 'Status', 'Due Date', 'Collected Date', 'Returned Date', 'Remarks'];
    }

    protected function exportRows(): array
    {
        $securities = RentOut::with('securities.account')->find($this->rentOutId)?->securities ?? collect();

        return $securities->values()
            ->map(fn (RentOutSecurity $security, int $index): array => [
                $index + 1,
                (float) $security->amount,
                $security->account?->name ?? $security->payment_mode?->label(),
                $security->cheque_no,
                $security->bank_name,
                $security->type?->label(),
                $security->status?->label(),
                $security->due_date?->format('d-m-Y'),
                $security->collected_date?->format('d-m-Y'),
                $security->returned_date?->format('d-m-Y'),
                $security->remarks,
            ])
            ->push(['Total', (float) $securities->sum('amount'), '', '', '', '', '', '', '', '', ''])
            ->all();
    }

    public function render()
    {
        $rentOut = RentOut::with('securities.account')->find($this->rentOutId);

        return view('livewire.rent-out.tabs.security-tab', [
            'rentOut' => $rentOut,
            'canPrintReceipt' => auth()->user()?->can(RentOutConfig::make($rentOut->agreement_type->value)->printPermission) ?? false,
        ]);
    }
}
