<?php

namespace App\Livewire\RentOut\Concerns;

use App\Models\Account;

/**
 * Bank name, cheque number and cheque date on a payment modal whose payment
 * method is a cheque account (accounts.is_cheque). Expects the component to
 * keep the method in $form['account_id'] and the details in the same $form.
 */
trait CapturesChequeDetails
{
    /**
     * Payment-method account ids flagged as cheque accounts, as strings to
     * match the select value.
     *
     * @return array<int, string>
     */
    protected function chequeAccountIds(): array
    {
        return Account::whereIn('id', array_keys(paymentMethodsOptions()))
            ->where('is_cheque', 1)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->toArray();
    }

    public function isChequeSelected(): bool
    {
        return in_array((string) ($this->form['account_id'] ?? ''), $this->chequeAccountIds(), true);
    }

    /**
     * @return array<string, string>
     */
    protected function chequeRules(): array
    {
        if (! $this->isChequeSelected()) {
            return [];
        }

        return [
            'form.bank_name' => 'required|string|max:255',
            'form.cheque_no' => 'required|string|max:255',
            'form.cheque_date' => 'nullable|date',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function chequeMessages(): array
    {
        return [
            'form.bank_name.required' => 'Bank name is required for cheque payments.',
            'form.cheque_no.required' => 'Cheque number is required for cheque payments.',
        ];
    }

    /**
     * The cheque details to store, or nulls when the method is not a cheque so
     * a switched method never keeps a stale cheque number.
     *
     * @return array{bank_name: ?string, cheque_no: ?string, cheque_date: ?string}
     */
    protected function chequeData(): array
    {
        $isCheque = $this->isChequeSelected();

        return [
            'bank_name' => $isCheque ? (trim((string) ($this->form['bank_name'] ?? '')) ?: null) : null,
            'cheque_no' => $isCheque ? (trim((string) ($this->form['cheque_no'] ?? '')) ?: null) : null,
            'cheque_date' => $isCheque ? (($this->form['cheque_date'] ?? '') ?: null) : null,
        ];
    }
}
