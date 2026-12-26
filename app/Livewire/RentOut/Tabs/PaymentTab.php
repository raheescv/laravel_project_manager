<?php

namespace App\Livewire\RentOut\Tabs;

use App\Actions\RentOut\Payment\ReverseTransactionAction;
use App\Actions\RentOut\Payment\TransferTransactionAction;
use App\Enums\RentOut\AgreementType;
use App\Exports\RentOut\AgreementPaymentsExport;
use App\Livewire\Concerns\HasColumnPreferences;
use App\Models\RentOut;
use App\Models\RentOutRoi;
use App\Models\RentOutSecurity;
use App\Models\RentOutTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PaymentTab extends Component
{
    use HasColumnPreferences;

    public $rentOutId;

    // Filters
    public $filterSource = '';

    public $filterCategory = '';

    public $filterPaymentMode = '';

    public $filterDateFrom = '';

    public $filterDateTo = '';

    // Sorting
    public $sortField = 'date';

    public $sortDirection = 'desc';

    // Selection
    public $selectedIds = [];

    public $selectAll = false;

    public function mount($rentOutId)
    {
        $this->rentOutId = $rentOutId;
        $this->initializeColumnPreferences();
    }

    protected function defaultColumns(): array
    {
        return [
            'date' => true,
            'due_date' => true,
            'cheque_date' => true,
            'source' => true,
            'group' => true,
            'category' => true,
            'reason' => true,
            'account_id' => true,
            'cheque_no' => true,
            'credit' => true,
            'remark' => true,
            'created_at' => false,
        ];
    }

    protected function columnPreferenceKey(): string
    {
        return 'rent-out.payment-tab.columns';
    }

    /** @return array<string, string> */
    public function columnLabels(): array
    {
        return [
            'date' => 'Date',
            'due_date' => 'Due Date',
            'cheque_date' => 'Cheque Date',
            'source' => 'Source',
            'group' => 'Group',
            'category' => 'Category',
            'reason' => 'Reason',
            'account_id' => 'Payment Mode',
            'cheque_no' => 'Cheque No',
            'credit' => 'Amount',
            'remark' => 'Remark',
            'created_at' => 'Created At',
        ];
    }

    #[On('rent-out-updated')]
    public function refresh() {}

    public function updatedSelectAll($value)
    {
        if ($value) {
            $this->selectedIds = $this->getFilteredPayments()->pluck('id')->map(fn ($id) => (string) $id)->toArray();
        } else {
            $this->selectedIds = [];
        }
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function resetFilters()
    {
        $this->filterSource = '';
        $this->filterCategory = '';
        $this->filterPaymentMode = '';
        $this->filterDateFrom = '';
        $this->filterDateTo = '';
    }

    public function deleteSelected()
    {
        abort_unless(Auth::user()?->can($this->permissionPrefix().'.payment edit'), 403);
        if (empty($this->selectedIds)) {
            return;
        }

        $payments = RentOutTransaction::whereIn('id', $this->selectedIds)
            ->where('rent_out_id', $this->rentOutId)
            ->get();

        // Reverse each receipt end-to-end: term paid/status, cheque status, and
        // the journal + entries, then remove the ledger row.
        DB::transaction(function () use ($payments) {
            $reverse = new ReverseTransactionAction();
            $payments->each(fn (RentOutTransaction $payment) => $reverse->reverse($payment));
        });

        $this->selectedIds = [];
        $this->selectAll = false;
        $this->dispatch('rent-out-updated');
    }

    public function deletePayment($id)
    {
        abort_unless(Auth::user()?->can($this->permissionPrefix().'.payment edit'), 403);
        $payment = RentOutTransaction::where('id', $id)
            ->where('rent_out_id', $this->rentOutId)
            ->first();

        if ($payment) {
            // Reverse the receipt end-to-end: term paid/status, cheque status, and
            // the journal + entries, then remove the ledger row.
            DB::transaction(fn () => (new ReverseTransactionAction())->reverse($payment));
        }

        $this->dispatch('rent-out-updated');
    }

    public function editPayment($paymentId)
    {
        abort_unless(Auth::user()?->can($this->permissionPrefix().'.payment edit'), 403);
        $this->dispatch('edit-payout-payment', paymentId: $paymentId);
    }

    protected function permissionPrefix(): string
    {
        return RentOut::whereKey($this->rentOutId)->value('agreement_type') === AgreementType::Lease ? 'rent out lease' : 'rent out';
    }

    public function openPayoutModal()
    {
        $this->dispatch('open-payout-modal', rentOutId: $this->rentOutId);
    }

    public function openTransferModal()
    {
        $this->dispatch('open-transfer-modal', rentOutId: $this->rentOutId);
    }

    /**
     * Receipts (credits) plus the money that left again — Transfer Out and
     * Payout debits — so the list and its totals tally with what actually
     * stays on this agreement.
     * ROI credits the customer without cash coming in, so it is left out.
     * Security deposits are held money with their own tab, so they are left out too.
     */
    protected function receiptsAndMoneyOut($query)
    {
        return $query->whereNotIn('source', [RentOutRoi::SOURCE, RentOutSecurity::SOURCE])
            ->where(function ($q) {
                $q->where('credit', '>', 0)
                    ->orWhere(fn ($q) => $q->whereIn('source', [TransferTransactionAction::SOURCE, 'Payout'])->where('debit', '>', 0));
            });
    }

    public function export(): BinaryFileResponse
    {
        abort_unless(Auth::user()?->can($this->permissionPrefix().'.export'), 403);

        return Excel::download(new AgreementPaymentsExport($this->paymentsQuery()), 'agreement-'.$this->rentOutId.'-payments-'.now()->format('Y-m-d').'.xlsx');
    }

    protected function getFilteredPayments()
    {
        return $this->paymentsQuery()->get();
    }

    protected function paymentsQuery()
    {
        $query = RentOutTransaction::with(['account', 'categoryAccount'])
            ->where('rent_out_id', $this->rentOutId)
            ->tap(fn ($q) => $this->receiptsAndMoneyOut($q));

        if ($this->filterSource) {
            $query->where('source', $this->filterSource);
        }
        if ($this->filterCategory) {
            $query->where('category', $this->filterCategory);
        }
        if ($this->filterPaymentMode) {
            $query->where('account_id', $this->filterPaymentMode);
        }
        if ($this->filterDateFrom) {
            $query->whereDate('date', '>=', $this->filterDateFrom);
        }
        if ($this->filterDateTo) {
            $query->whereDate('date', '<=', $this->filterDateTo);
        }

        return $query->orderBy($this->sortField, $this->sortDirection);
    }

    public function render()
    {
        $payments = $this->getFilteredPayments();

        // Source summary (receipts only)
        $sourceSummary = RentOutTransaction::where('rent_out_id', $this->rentOutId)
            ->tap(fn ($q) => $this->receiptsAndMoneyOut($q))
            ->selectRaw('source, SUM(credit) - SUM(debit) as total_credit, COUNT(*) as count')
            ->groupBy('source')
            ->get();

        // Available filter options (receipts only)
        $sources = RentOutTransaction::where('rent_out_id', $this->rentOutId)
            ->tap(fn ($q) => $this->receiptsAndMoneyOut($q))
            ->distinct()->pluck('source')->filter()->sort()->values();

        // category is an account id: offer the Rent Out service categories by name.
        $categories = RentOut::serviceCategoryOptions(RentOutTransaction::where('rent_out_id', $this->rentOutId)
            ->tap(fn ($q) => $this->receiptsAndMoneyOut($q))
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category'));

        $paymentModes = RentOutTransaction::with('account')
            ->where('rent_out_id', $this->rentOutId)
            ->tap(fn ($q) => $this->receiptsAndMoneyOut($q))
            ->whereNotNull('account_id')
            ->get()
            ->pluck('account.name', 'account_id')
            ->unique()
            ->filter()
            ->sort();

        $rentOut = RentOut::find($this->rentOutId);
        $paymentTermCategoryId = $rentOut ? (new TransferTransactionAction())->paymentTermCategoryId($rentOut) : null;
        if ($paymentTermCategoryId && $categories->has($paymentTermCategoryId)) {
            $categories->put($paymentTermCategoryId, 'Payment Term');
        }
        $canTransfer = Auth::user()?->can($rentOut?->agreement_type === AgreementType::Lease ? 'rent out lease.transfer payment' : 'rent out.transfer payment') ?? false;

        return view('livewire.rent-out.tabs.payment-tab', [
            'payments' => $payments,
            'sourceSummary' => $sourceSummary,
            'sources' => $sources,
            'categories' => $categories,
            'paymentTermCategoryId' => $paymentTermCategoryId,
            'paymentModes' => $paymentModes,
            'canTransfer' => $canTransfer,
            'canEditPayment' => Auth::user()?->can($this->permissionPrefix().'.payment edit') ?? false,
            'canPrintPayment' => Auth::user()?->can($this->permissionPrefix().'.print') ?? false,
            'canExport' => Auth::user()?->can($this->permissionPrefix().'.export') ?? false,
        ]);
    }
}
