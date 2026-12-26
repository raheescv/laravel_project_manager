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
 *
 * Every row also carries the section it belongs to — payment terms, or one
 * service category (Management Fee, Service Charge…) by its account id — so
 * the statement can be printed for just the sections asked for.
 */
class StatementEntriesAction
{
    public const SECTION_PAYMENT_TERM = 'payment_term';

    protected ?int $paymentTermCategoryId = null;

    /** @var array<int, int> */
    protected array $serviceCategoryIds = [];

    /**
     * @param  array<int, string>  $sections  section keys to keep (SECTION_PAYMENT_TERM and/or service category ids); empty keeps all
     * @return Collection<int, array{date: mixed, order: int, section: string, payment_mode: string, category: string, cheque_no: string, debit: float, credit: float, remark: string}>
     */
    public function execute(RentOut $rentOut, ?string $fromDate = null, ?string $toDate = null, array $sections = []): Collection
    {
        $entries = collect();

        foreach ($rentOut->paymentTerms as $term) {
            $entries->push([
                'date' => $term->due_date,
                'order' => 0,
                'section' => self::SECTION_PAYMENT_TERM,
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

        $this->paymentTermCategoryId = (new TransferTransactionAction())->paymentTermCategoryId($rentOut);
        $this->serviceCategoryIds = $this->serviceCategoryIdsFor($transactions);

        foreach ($transactions as $transaction) {
            $entries->push($this->transactionEntry($transaction));
        }

        $sections = array_values(array_filter(array_map('strval', $sections), fn (string $section): bool => $section !== ''));
        if ($sections !== []) {
            $entries = $entries->filter(fn (array $entry): bool => in_array($entry['section'], $sections, true));
        }

        if ($fromDate && $toDate) {
            $entries = $entries->filter(fn (array $entry): bool => Carbon::parse($entry['date'])->betweenIncluded(Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()));
        }

        // Chronological; on the same day the amount due comes before what paid it.
        return $entries->sortBy(fn (array $entry): string => Carbon::parse($entry['date'])->format('Y-m-d').'-'.$entry['order'])->values();
    }

    /**
     * The sections the SOA can be narrowed to, key => label: payment terms,
     * then every service category mapped in settings or used on this agreement.
     *
     * @return array<string, string>
     */
    public function sectionOptions(RentOut $rentOut): array
    {
        $usedIds = RentOutTransaction::where('rent_out_id', $rentOut->id)
            ->where('source', 'Service')
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category');

        $options = [self::SECTION_PAYMENT_TERM => 'Payment Terms'];
        foreach (RentOut::serviceCategoryOptions($usedIds) as $id => $name) {
            $options[(string) $id] = $name;
        }

        return $options;
    }

    /**
     * Configured service categories plus any already used on this agreement's
     * service rows, so a head later unmapped still sorts into its own section.
     *
     * @param  Collection<int, RentOutTransaction>  $transactions
     * @return array<int, int>
     */
    protected function serviceCategoryIdsFor(Collection $transactions): array
    {
        return collect(RentOut::serviceCategoryIds())
            ->merge($transactions->where('source', 'Service')->pluck('category'))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Service rows belong to their category; a payment or transfer joins a
     * service section only when tagged with a service category, otherwise it
     * is payment-term money.
     */
    protected function sectionFor(RentOutTransaction $transaction): string
    {
        $category = $transaction->category;

        if ($transaction->source === 'Service') {
            return is_numeric($category) ? (string) (int) $category : 'service';
        }

        if ($transaction->source !== 'PaymentTerm'
            && is_numeric($category)
            && (int) $category !== $this->paymentTermCategoryId
            && in_array((int) $category, $this->serviceCategoryIds, true)) {
            return (string) (int) $category;
        }

        return self::SECTION_PAYMENT_TERM;
    }

    /**
     * @return array{date: mixed, order: int, section: string, payment_mode: string, category: string, cheque_no: string, debit: float, credit: float, remark: string}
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
            'section' => $this->sectionFor($transaction),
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
