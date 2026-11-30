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

class ServiceModal extends Component
{
    use CapturesChequeDetails;

    public ?int $rentOutId = null;

    public ?int $editingId = null;

    public ?string $editCategoryName = null;

    public ?string $editAccountName = null;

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

    #[On('open-service-modal')]
    public function openModal($rentOutId)
    {
        $this->rentOutId = $rentOutId;
        $this->editingId = null;
        $this->editCategoryName = null;
        $this->editAccountName = null;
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
        $this->dispatch('ToggleServiceModal');
    }

    #[On('edit-service-payment')]
    public function editPayment($paymentId)
    {
        $payment = RentOutTransaction::with('rentOut:id,agreement_type')->findOrFail($paymentId);
        abort_unless(auth()->user()?->can($payment->rentOut?->agreement_type === AgreementType::Lease ? 'rent out lease.service edit' : 'rent out.service edit'), 403);
        $this->rentOutId = $payment->rent_out_id;
        $this->editingId = $payment->id;

        $this->form = [
            'date' => $payment->date->format('Y-m-d'),
            'amount' => $payment->debit > 0 ? $payment->debit : $payment->credit,
            'category' => $payment->category ?? '',
            'account_id' => $payment->account_id ?? '',
            'bank_name' => $payment->bank_name ?? '',
            'cheque_no' => $payment->cheque_no ?? '',
            'cheque_date' => $payment->cheque_date?->format('Y-m-d') ?? '',
            'remark' => $payment->remark ?? '',
        ];

        // Resolve names for TomSelect pre-population
        $this->editCategoryName = $payment->category ? Account::find($payment->category)?->name : null;
        $this->editAccountName = $payment->account?->name;

        $this->resetValidation();
        $this->dispatch('ToggleServiceModal');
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
            $this->dispatch('ToggleServiceModal');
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
        $prefix = $rentOut?->agreement_type === AgreementType::Lease ? 'rent out lease' : 'rent out';
        abort_unless(auth()->user()?->can($prefix.($this->editingId ? '.service edit' : '.payment')), 403);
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

            if ($this->editingId) {
                $response = RentOutTransactionHelper::update($this->editingId, [
                    'date' => $this->form['date'],
                    'amount' => $this->form['amount'],
                    'category' => $this->form['category'],
                    'account_id' => $this->form['account_id'],
                    'remark' => $this->form['remark'] ?? '',
                    ...$this->chequeData(),
                ]);

                if (! $response['success']) {
                    throw new \Exception($response['message']);
                }

                DB::commit();
                $this->dispatch('ToggleServiceModal');
                $this->dispatch('rent-out-updated');
                $this->dispatch('success', message: 'Service payment updated.');

                return;
            }

            $response = RentOutTransactionHelper::storeServicePayNow($this->rentOutId, array_merge($this->form, $this->chequeData()));

            if (! $response['success']) {
                throw new \Exception($response['message']);
            }

            DB::commit();
            $this->dispatch('ToggleServiceModal');
            $this->dispatch('rent-out-updated');
            $this->dispatch('success', message: 'Service payment recorded (Pay Now).');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.rent-out.tabs.service-modal', [
            'paymentMethods' => paymentMethodsOptions(),
            'isCheque' => $this->isChequeSelected(),
        ]);
    }
}
