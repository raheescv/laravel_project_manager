<?php

namespace App\Actions\RentOut\Cheque;

use App\Actions\RentOut\Payment\ReverseTransactionAction;
use App\Enums\RentOut\ChequeStatus;
use App\Helpers\Facades\RentOutTransactionHelper;
use App\Models\RentOutCheque;
use App\Models\RentOutPaymentTerm;

class UpdateStatusAction
{
    /**
     * Update cheque status.
     * Supports two calling patterns:
     * 1. execute($id, 'cleared') — from ChequesTab (simple status string)
     * 2. execute($chequeOrId, ['status' => 'cleared', 'payment_method' => ..., ...]) — from ChequeManagementTable
     */
    public function execute($chequeOrId, $statusOrData)
    {
        try {
            // Resolve the cheque model
            if ($chequeOrId instanceof RentOutCheque) {
                $model = $chequeOrId;
            } else {
                $model = RentOutCheque::find($chequeOrId);
            }

            if (! $model) {
                throw new \Exception("RentOut Cheque not found with the specified ID: {$chequeOrId}.", 1);
            }

            // Resolve status and extra data
            if (is_array($statusOrData)) {
                $status = $statusOrData['status'] ?? $statusOrData[0] ?? null;
                $paymentMethodId = $statusOrData['payment_method'] ?? null;
                $journalDate = $statusOrData['journal_date'] ?? null;
                $remark = $statusOrData['remark'] ?? null;
            } else {
                $status = $statusOrData;
                $paymentMethodId = null;
                $journalDate = null;
                $remark = null;
            }

            $wasCleared = $model->status === ChequeStatus::Cleared;
            $isCleared = $status === ChequeStatus::Cleared->value;

            // Leaving "cleared" undoes the clearance receipt: the term gets its
            // balance back and the journal is removed.
            if ($wasCleared && ! $isCleared) {
                (new ReverseTransactionAction())->reverseForCheque($model);
            }

            $model->update(['status' => $status]);

            // Pay a term only on the move into "cleared" — re-saving an already
            // cleared cheque must not post its amount a second time.
            $termResult = null;
            if ($isCleared && ! $wasCleared) {
                $termResult = $this->handleChequeCleared($model, $paymentMethodId, $journalDate, $remark);
            }

            $return['success'] = true;
            $return['message'] = 'Successfully Updated Cheque Status';
            $return['data'] = $model;
            $return['term_result'] = $termResult;

            if ($termResult && $termResult['paid']) {
                $return['message'] = 'Cheque cleared and payment term paid successfully.';
            } elseif ($termResult && ! $termResult['paid'] && ! empty($termResult['available_terms'])) {
                $return['has_unpaid_terms'] = true;
                $return['available_terms'] = $termResult['available_terms'];
                $return['message'] = 'Cheque cleared. No matching payment term by date — please select a term to pay.';
            }
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * When a cheque is cleared, find the matching payment term and pay it.
     * If no match, return available unpaid terms for user selection.
     */
    protected function handleChequeCleared(RentOutCheque $cheque, $paymentMethodId = null, $journalDate = null, $remark = null): array
    {
        $matchingTerm = $this->matchingTermFor($cheque);

        if ($matchingTerm) {
            $this->payTermWithCheque($cheque, $matchingTerm, $paymentMethodId, $journalDate, $remark);

            return ['paid' => true, 'term_id' => $matchingTerm->id];
        }

        // No match — return available unpaid terms
        $unpaidTerms = RentOutPaymentTerm::where('rent_out_id', $cheque->rent_out_id)
            ->where('balance', '>', 0)
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($term) => [
                'id' => $term->id,
                'label' => $term->label ?? '',
                'due_date' => $term->due_date->format('d-m-Y'),
                'amount' => number_format((float) $term->total, 2),
                'balance' => number_format((float) $term->balance, 2),
                'raw_balance' => (float) $term->balance,
            ])
            ->toArray();

        return ['paid' => false, 'available_terms' => $unpaidTerms];
    }

    /**
     * The unpaid term a cleared cheque can be applied to without asking.
     *
     * Several terms can fall due on the cheque's date, so the date alone is not
     * enough: a term whose balance equals the cheque amount wins. Otherwise the
     * only same-day term is used, but only when it can absorb the whole cheque —
     * a cheque larger than the term would leave part of its amount unposted,
     * so that case goes to the term picker instead.
     */
    public function matchingTermFor(RentOutCheque $cheque): ?RentOutPaymentTerm
    {
        $sameDayTerms = RentOutPaymentTerm::where('rent_out_id', $cheque->rent_out_id)
            ->whereDate('due_date', $cheque->date)
            ->where('balance', '>', 0)
            ->orderBy('id')
            ->get();

        $chequeAmount = round((float) $cheque->amount, 2);

        $exactTerm = $sameDayTerms->first(fn (RentOutPaymentTerm $term): bool => round((float) $term->balance, 2) === $chequeAmount);
        if ($exactTerm) {
            return $exactTerm;
        }

        if ($sameDayTerms->count() === 1 && round((float) $sameDayTerms->first()->balance, 2) >= $chequeAmount) {
            return $sameDayTerms->first();
        }

        return null;
    }

    /**
     * Pay a payment term using cheque details.
     */
    public function payTermWithCheque(RentOutCheque $cheque, RentOutPaymentTerm $term, $paymentMethodId = null, $journalDate = null, $remark = null): array
    {
        $payAmount = min($cheque->amount, $term->balance);

        // Update payment term
        $term->paid = ($term->paid ?? 0) + $payAmount;
        $term->payment_mode = 'cheque';
        $term->cheque_no = $cheque->cheque_no;
        $term->paid_date = $journalDate ?? $cheque->date;
        $term->save();

        // Resolve payment method account
        if (! $paymentMethodId) {
            $paymentMethods = paymentMethodsOptions();
            $paymentMethodId = array_key_first($paymentMethods) ?? 1;
        }

        return RentOutTransactionHelper::storeChequePayment(
            $cheque,
            $term,
            (float) $payAmount,
            $paymentMethodId,
            $journalDate,
            $remark ?? ''
        );
    }
}
