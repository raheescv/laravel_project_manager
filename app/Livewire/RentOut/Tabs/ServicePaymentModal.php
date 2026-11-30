<?php

namespace App\Livewire\RentOut\Tabs;

use App\Enums\RentOut\AgreementType;
use App\Helpers\Facades\RentOutTransactionHelper;
use App\Livewire\RentOut\Concerns\CapturesChequeDetails;
use App\Models\Account;
use App\Models\RentOut;
use App\Models\RentOutTransaction;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;

class ServicePaymentModal extends Component
{
    use CapturesChequeDetails;

    public ?int $rentOutId = null;

    public array $form = [
        'date' => '',
        'amount' => 0,
        'category' => '',
        'account_id' => '',
        'bank_name' => '',
        'cheque_no' => '',
        'cheque_date' => '',
        'remark' => '',
    ];

    #[On('open-service-payment-modal')]
    public function openModal($rentOutId)
    {
        $this->rentOutId = $rentOutId;
        $this->form = [
            'date' => now()->format('Y-m-d'),
            'amount' => 0,
            'category' => '',
            'account_id' => '',
            'bank_name' => '',
            'cheque_no' => '',
            'cheque_date' => '',
            'remark' => '',
        ];
        $this->resetValidation();
        $this->dispatch('ToggleServicePaymentModal');
    }

    public function payLater()
    {
        $rentOut = RentOut::find($this->rentOutId);
        abort_unless(auth()->user()?->can($rentOut?->agreement_type === AgreementType::Lease ? 'rent out lease.payment' : 'rent out.payment'), 403);
        $this->validate([
            'form.date' => 'required|date',
            'form.amount' => 'required|numeric|min:0.01',
            'form.category' => 'required|string',
        ], [
            'form.date.required' => 'Date is required.',
            'form.amount.required' => 'Amount is required.',
            'form.amount.min' => 'Amount must be greater than zero.',
            'form.category.required' => 'Category is required.',
        ]);

        try {
            DB::beginTransaction();

            $response = RentOutTransactionHelper::storeServicePayLater($this->rentOutId, $this->form);

            if (! $response['success']) {
                throw new \Exception($response['message']);
            }

            DB::commit();
            $this->dispatch('ToggleServicePaymentModal');
            $this->dispatch('rent-out-updated');
            $this->dispatch('success', message: 'Service charge recorded (Pay Later).');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function payNow()
    {
        $rentOut = RentOut::find($this->rentOutId);
        abort_unless(auth()->user()?->can($rentOut?->agreement_type === AgreementType::Lease ? 'rent out lease.payment' : 'rent out.payment'), 403);
        $this->validate([
            'form.date' => 'required|date',
            'form.amount' => 'required|numeric|min:0.01',
            'form.category' => 'required|string',
            'form.account_id' => 'required',
            ...$this->chequeRules(),
        ], [
            'form.date.required' => 'Date is required.',
            'form.amount.required' => 'Amount is required.',
            'form.amount.min' => 'Amount must be greater than zero.',
            'form.category.required' => 'Category is required.',
            'form.account_id.required' => 'Payment method is required.',
            ...$this->chequeMessages(),
        ]);

        try {
            DB::beginTransaction();

            $response = RentOutTransactionHelper::storeServicePayExisting($this->rentOutId, array_merge($this->form, $this->chequeData()));

            if (! $response['success']) {
                throw new \Exception($response['message']);
            }

            DB::commit();
            $this->dispatch('ToggleServicePaymentModal');
            $this->dispatch('rent-out-updated');
            $this->dispatch('success', message: 'Service payment recorded (Pay Now).');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function render()
    {
        $serviceCharges = collect();
        if ($this->rentOutId) {
            $serviceCharges = RentOutTransaction::where('rent_out_id', $this->rentOutId)
                ->whereIn('source', ['Service', 'ServiceCharge'])
                ->selectRaw('category, sum(credit) as credit, sum(debit) as debit')
                ->groupBy('category')
                ->get();
        }

        // Resolve category IDs to names
        $categoryIds = $serviceCharges->pluck('category')->filter()->unique()->values()->toArray();
        $categoryNames = Account::whereIn('id', $categoryIds)->pluck('name', 'id')->toArray();

        // Add category_name to each row
        $serviceCharges->each(function ($row) use ($categoryNames) {
            $row->category_name = $categoryNames[$row->category] ?? $row->category;
        });

        return view('livewire.rent-out.tabs.service-payment-modal', [
            'paymentMethods' => paymentMethodsOptions(),
            'serviceCharges' => $serviceCharges,
            'isCheque' => $this->isChequeSelected(),
        ]);
    }
}
