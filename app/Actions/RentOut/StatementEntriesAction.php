<?php

namespace App\Actions\RentOut;

use App\Actions\RentOut\Payment\TransferTransactionAction;
use App\Enums\RentOut\AgreementType;
use App\Models\RentOut;
use App\Models\RentOutPaymentTerm;
use App\Models\RentOutTransaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The rows of a rent-out statement of account: each due is a debit named by
 * its category (Rent Due, Installment Due, Management Fee Due, Service Charge
 * Due…), each receipt a credit, and payment transfers both ways — a Transfer
 * Out is a debit (the money left this agreement), a Transfer In a credit.
 * Utility, payout and ROI rows have their own statements and stay out.
 */
class StatementEntriesAction
{
    /**
     * @return Collection<int, array{date: mixed, order: int, payment_mode: string, category: string, cheque_no: string, debit: float, credit: float, remark: string}>
     */
    public function execute(RentOut $rentOut, ?string $fromDate = null, ?string $toDate = null): Collection
    {
        $entries = collect();

        foreach ($rentOut->paymentTerms as $term) {
            $entries->push([
                'date' => $term->due_date,
                'order' => 0,
                'payment_mode' => $this->termCategory($rentOut, $term).' Due',
                'category' => '',
                'cheque_no' => '',
                'debit' => (float) ($term->total ?? 0),
                'credit' => 0.0,
                'remark' => $term->remarks ?? '',
            ]);
        }

        $transactions = RentOutTransaction::with(['account', 'categoryAccount'])
            ->where('rent_out_id', $rentOut->id)
            ->where(function ($q) {
                $q->where('source', 'PaymentTerm')
                    ->orWhere('source', 'Service')
                    ->orWhere('source', TransferTransactionAction::SOURCE)
                    ->orWhere(fn ($q) => $q->where('source', 'Payment')->where(fn ($q) => $q->whereNull('group')->orWhere('group', '!=', 'Utility Payment')));
            })
            ->get();

        foreach ($transactions as $transaction) {
            $entries->push($this->transactionEntry($transaction));
        }

        if ($fromDate && $toDate) {
            $entries = $entries->filter(fn (array $entry): bool => Carbon::parse($entry['date'])->betweenIncluded(Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()));
        }

        // Chronological; on the same day the amount due comes before what paid it.
        return $entries->sortBy(fn (array $entry): string => Carbon::parse($entry['date'])->format('Y-m-d').'-'.$entry['order'])->values();
    }

    /**
     * @return array{date: mixed, order: int, payment_mode: string, category: string, cheque_no: string, debit: float, credit: float, remark: string}
     */
    protected function transactionEntry(RentOutTransaction $transaction): array
    {
        $isTransfer = $transaction->source === TransferTransactionAction::SOURCE
            && $transaction->payment_type === TransferTransactionAction::PAYMENT_TYPE;
        $isServiceCharge = $transaction->source === 'Service' && $transaction->group === 'Service';
        $serviceCategory = $transaction->source === 'Service' ? $this->serviceCategory($transaction) : '';

        $paymentMode = match (true) {
            $isTransfer => $transaction->debit > 0 ? 'Transfer Out' : 'Transfer In',
            $isServiceCharge => $serviceCategory.' Due',
            default => $transaction->account?->name ?? $transaction->payment_type ?? '',
        };

        return [
            'date' => $transaction->date,
            'order' => $isServiceCharge ? 0 : 1,
            'payment_mode' => $paymentMode,
            'category' => $isServiceCharge ? '' : $serviceCategory,
            'cheque_no' => $isServiceCharge ? '' : ($transaction->cheque_no ?? ''),
            'debit' => (float) $transaction->debit,
            'credit' => (float) $transaction->credit,
            'remark' => $transaction->remark ?? '',
        ];
    }

    /**
     * A payment term's category: its label when one was chosen, otherwise
     * what the agreement collects — rent on a rental, installments on a sale.
     */
    protected function termCategory(RentOut $rentOut, RentOutPaymentTerm $term): string
    {
        $isRental = $rentOut->agreement_type === AgreementType::Rental;
        $label = strtolower(trim((string) $term->label));

        if ($label === '' || $label === 'rent payment') {
            return $isRental ? 'Rent' : 'Installment';
        }

        return paymentTermLabels()[$label] ?? Str::headline($label);
    }

    /**
     * Service rows store the income account id as their category (Management
     * Fee, Service Charge…); legacy rows may hold a slug or nothing at all.
     */
    protected function serviceCategory(RentOutTransaction $transaction): string
    {
        $category = (string) $transaction->category;

        if ($category === '') {
            return 'Service';
        }

        if (is_numeric($category)) {
            return $transaction->categoryAccount?->name ?: 'Service';
        }

        return Str::headline($category);
    }
}
