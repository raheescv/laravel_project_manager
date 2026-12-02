<?php

namespace App\Helpers;

use App\Actions\RentOut\Payment\StoreTransactionAction;
use App\Enums\RentOut\AgreementType;
use App\Models\Account;
use App\Models\RentOut;
use App\Models\RentOutCheque;
use App\Models\RentOutPaymentTerm;
use App\Models\RentOutSecurity;
use App\Models\RentOutUtilityTerm;
use Illuminate\Support\Facades\Auth;

class RentOutTransactionHelper
{
    protected function action(): StoreTransactionAction
    {
        return new StoreTransactionAction();
    }

    public function execute(array $data): array
    {
        return $this->action()->execute($data);
    }

    protected function paymentGroupLabel(?RentOut $rentOut): string
    {
        return $rentOut?->agreement_type?->config()->paymentGroupLabel ?? 'Rent Payment';
    }

    /**
     * The Rent Out service category with this name, or null when none is mapped.
     */
    protected function serviceCategoryId(RentOut $rentOut, string $name): ?int
    {
        $ids = RentOut::serviceCategoryIds();

        return $ids
            ? Account::where('tenant_id', $rentOut->tenant_id)->whereIn('id', $ids)->where('name', $name)->value('id')
            : null;
    }

    public function charge(int $rentOutId, array $data): array
    {
        return $this->action()->charge($rentOutId, $data);
    }

    public function chargeAndPay(int $rentOutId, array $data): array
    {
        return $this->action()->chargeAndPay($rentOutId, $data);
    }

    public function update(int $paymentId, array $data): array
    {
        return $this->action()->update($paymentId, $data);
    }

    public function revert(int $paymentId): array
    {
        return $this->action()->revert($paymentId);
    }

    public function storeManagementFee(RentOut $rentOut, int $userId): array
    {
        $accounts = Account::slugIdMap();
        $paymentMethodId = $rentOut->management_fee_payment_method_id;

        $data = [
            'date' => now()->format('Y-m-d'),
            'amount' => $rentOut->management_fee,
            // Payment method for the receipt leg; the income leg is resolved
            // from the fee's own income account below.
            'account_id' => $paymentMethodId,
            'income_account_id' => $this->serviceCategoryId($rentOut, 'Management Fee')
                ?? $accounts['service_charge'] ?? $accounts['sale'] ?? null,
            'source' => $this->sourceSlugOf($rentOut),
            'group' => 'Management Fee',
            'remark' => $rentOut->management_fee_remarks ?: 'Management fee for RentOut:'.$rentOut->id,
            'created_by' => $userId,
        ];

        // With no payment method on the booking the fee is only billed, not
        // collected — record the receivable and leave the receipt for later.
        return $paymentMethodId
            ? $this->chargeAndPay($rentOut->id, $data)
            : $this->charge($rentOut->id, $data);
    }

    /**
     * The journal source for the agreement; a RentOut created without an explicit
     * agreement_type carries none in memory until it is reloaded.
     */
    private function sourceSlugOf(RentOut $rentOut): ?string
    {
        /** @var AgreementType|null $agreementType */
        $agreementType = $rentOut->agreement_type;

        return $agreementType?->sourceSlug();
    }

    public function storeDownPayment(RentOut $rentOut, int $userId): array
    {
        return $this->execute([
            'rent_out_id' => $rentOut->id,
            'date' => $rentOut->created_at ? $rentOut->created_at->format('Y-m-d') : now()->format('Y-m-d'),
            'debit' => 0,
            'credit' => $rentOut->down_payment,
            'account_id' => $rentOut->down_payment_payment_method_id ?? 0,
            'source' => $this->sourceSlugOf($rentOut),
            'group' => 'Down Payment',
            'remark' => $rentOut->down_payment_remarks ?: 'RentOut Down Payment: '.$rentOut->id,
            'created_by' => $userId,
        ]);
    }

    public function storeServiceCharge(int $rentOutId, string $date, float $amount, int $serviceId, string $remark = ''): array
    {
        return $this->charge($rentOutId, [
            'date' => $date,
            'amount' => $amount,
            'income_account_id' => $this->serviceCategoryId(RentOut::findOrFail($rentOutId), 'Service Charge'),
            'source' => 'ServiceCharge',
            'model' => 'RentOutService',
            'model_id' => $serviceId,
            'paid_date' => $date,
            'reason' => 'Service Charge',
            'group' => 'Service Charge',
            'payment_type' => 'Services',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeRoi(int $rentOutId, string $date, float $amount, int $roiId, string $remark = ''): array
    {
        return $this->action()->accrueRoi($rentOutId, [
            'date' => $date,
            'amount' => $amount,
            'model_id' => $roiId,
            'paid_date' => $date,
            'reason' => 'ROI',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeRoiPayment(int $rentOutId, string $date, float $amount, int $accountId, string $remark = ''): array
    {
        return $this->action()->payRoi($rentOutId, [
            'date' => $date,
            'amount' => $amount,
            'account_id' => $accountId,
            'paid_date' => $date,
            'reason' => 'ROI Payment',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeServicePayLater(int $rentOutId, array $data): array
    {
        return $this->charge($rentOutId, $this->serviceData($data));
    }

    public function storeServicePayNow(int $rentOutId, array $data): array
    {
        return $this->chargeAndPay($rentOutId, $this->serviceData($data));
    }

    public function storeServicePayExisting(int $rentOutId, array $data): array
    {
        return $this->action()->settle($rentOutId, $this->serviceData($data));
    }

    protected function serviceData(array $data): array
    {
        $incomeAccountId = is_numeric($data['category'] ?? null) ? (int) $data['category'] : null;

        return [
            'date' => $data['date'],
            'amount' => $data['amount'],
            'account_id' => $data['account_id'] ?? '',
            // The category select is an account picker, so the chosen category
            // is the income account the charge leg must credit.
            'income_account_id' => $incomeAccountId,
            'source' => 'Service',
            'model' => 'RentOutService',
            'paid_date' => $data['date'],
            // The category is an account id; the reason reads as its name.
            'reason' => ($incomeAccountId ? Account::whereKey($incomeAccountId)->value('name') : null) ?: 'Service',
            'group' => 'Service',
            'category' => $data['category'],
            'payment_type' => 'Services',
            'remark' => $data['remark'] ?? '',
            'cheque_no' => $data['cheque_no'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'cheque_date' => $data['cheque_date'] ?? null,
            'created_by' => Auth::id(),
        ];
    }

    public function storePayout(int $rentOutId, string $date, float $amount, int $accountId, string $remark = ''): array
    {
        return $this->execute([
            'rent_out_id' => $rentOutId,
            'date' => $date,
            'credit' => 0,
            'debit' => $amount,
            'account_id' => $accountId,
            'source' => 'Payout',
            'model' => 'RentOut',
            'model_id' => $rentOutId,
            'paid_date' => $date,
            'reason' => $remark ?: 'Payout',
            'group' => 'Payout',
            'payment_type' => 'Payout',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeRentPayment(int $rentOutId, RentOutPaymentTerm $term, float $amount, int $accountId, string $payDate, string $remark = ''): array
    {
        return $this->execute([
            'rent_out_id' => $rentOutId,
            'date' => $payDate,
            'credit' => $amount,
            'debit' => 0,
            'account_id' => $accountId,
            'source' => 'PaymentTerm',
            'source_id' => $term->id,
            'model' => 'RentOutPaymentTerm',
            'model_id' => $term->id,
            'due_date' => $term->due_date->format('Y-m-d'),
            'paid_date' => $payDate,
            'reason' => $term->label ?? 'Rent Payment',
            'group' => $this->paymentGroupLabel($term->rentOut),
            'payment_type' => 'Rent',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeUtilityPayment(int $rentOutId, RentOutUtilityTerm $term, float $amount, int $accountId, string $payDate, string $remark = ''): array
    {
        return $this->execute([
            'rent_out_id' => $rentOutId,
            'date' => $payDate,
            'credit' => $amount,
            'debit' => 0,
            'account_id' => $accountId,
            'source' => 'UtilityTerm',
            'source_id' => $term->id,
            'model' => 'RentOutUtilityTerm',
            'model_id' => $term->id,
            'due_date' => $term->date->format('Y-m-d'),
            'paid_date' => $payDate,
            'reason' => $term->utility->name ?? 'Utility Payment',
            'group' => 'Utility Payment',
            'payment_type' => 'Utility',
            'remark' => $remark,
            'created_by' => Auth::id(),
        ]);
    }

    public function storeChequePayment(RentOutCheque $cheque, RentOutPaymentTerm $term, float $amount, int $accountId, ?string $journalDate = null, string $remark = ''): array
    {
        $date = $journalDate ?? $cheque->date->format('Y-m-d');

        return $this->execute([
            'rent_out_id' => $cheque->rent_out_id,
            'date' => $date,
            'credit' => $amount,
            'debit' => 0,
            'account_id' => $accountId,
            'source' => 'PaymentTerm',
            'source_id' => $term->id,
            'model' => 'RentOutCheque',
            'model_id' => $cheque->id,
            'due_date' => $term->due_date->format('Y-m-d'),
            'paid_date' => $date,
            'cheque_date' => $cheque->date->format('Y-m-d'),
            'cheque_no' => $cheque->cheque_no,
            'bank_name' => $cheque->bank_name,
            'reason' => 'Cheque #'.($cheque->cheque_no ?? '').' cleared',
            'group' => $this->paymentGroupLabel($cheque->rentOut),
            'payment_type' => Account::whereKey($accountId)->value('name') ?: 'Cheque',
            'remark' => $remark ?: ('Cheque #'.($cheque->cheque_no ?? '').' cleared'),
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * Record a security deposit collection (money IN).
     * Journal: Dr Payment Method (Cash/Bank), Cr Security Deposit (liability).
     *
     * Two rent_out_transactions rows are written to mirror the ledger:
     *  - Payment-method leg  : credit (money received)
     *  - Security-deposit leg: debit  (contra), sharing the same journal.
     */
    public function storeSecurityCollection(RentOutSecurity $security, ?int $userId = null): array
    {
        return $this->storeSecurityPair($security, false, $userId);
    }

    /**
     * Record a security deposit refund (money OUT).
     * Journal: Dr Security Deposit (liability), Cr Payment Method (Cash/Bank).
     *
     * Two rent_out_transactions rows are written to mirror the ledger:
     *  - Payment-method leg  : debit  (money paid out)
     *  - Security-deposit leg: credit (contra), sharing the same journal.
     */
    public function storeSecurityRefund(RentOutSecurity $security, ?int $userId = null): array
    {
        return $this->storeSecurityPair($security, true, $userId);
    }

    /**
     * Store both ledger legs of a security deposit movement. The first (cash)
     * leg creates the journal; the second (Security Deposit account) leg is a
     * contra row reusing that journal so the ledger nets to a single entry.
     */
    protected function storeSecurityPair(RentOutSecurity $security, bool $isRefund, ?int $userId): array
    {
        $primary = $this->execute($this->securityData($security, $isRefund, $userId));
        if (! $primary['success']) {
            return $primary;
        }

        $journalId = $primary['data']->journal_id ?? null;
        $contra = $this->action()->storeContraRow($this->securityContraData($security, $isRefund, $userId, $journalId));
        if (! $contra['success']) {
            return $contra;
        }

        return $primary;
    }

    /**
     * Resolve the locked "Security Deposit" liability account, falling back to the
     * customer account if it has not been provisioned for the tenant.
     */
    protected function securityDepositAccountId(RentOutSecurity $security): ?int
    {
        $accounts = Account::slugIdMap();

        return $accounts['security_deposit']
            ?? Account::where('tenant_id', $security->tenant_id)
                ->where('slug', 'security_deposit')
                ->where('is_locked', 1)
                ->value('id')
            ?? $security->rentOut?->account_id;
    }

    protected function securityData(RentOutSecurity $security, bool $isRefund, ?int $userId): array
    {
        $date = $isRefund
            ? ($security->returned_date?->format('Y-m-d') ?? now()->format('Y-m-d'))
            : ($security->collected_date?->format('Y-m-d')
                ?? $security->due_date?->format('Y-m-d')
                ?? now()->format('Y-m-d'));

        return [
            'rent_out_id' => $security->rent_out_id,
            'date' => $date,
            'credit' => $isRefund ? 0 : $security->amount,
            'debit' => $isRefund ? $security->amount : 0,
            'account_id' => $security->account_id,
            'counter_account_id' => $this->securityDepositAccountId($security),
            'journal_source' => 'security_deposit',
            'source' => RentOutSecurity::SOURCE,
            'source_id' => $security->id,
            'model' => 'RentOutSecurity',
            'model_id' => $security->id,
            'due_date' => $security->due_date?->format('Y-m-d'),
            'paid_date' => $date,
            'cheque_no' => $security->cheque_no,
            'bank_name' => $security->bank_name,
            'reason' => $isRefund ? 'Security Deposit Refund' : 'Security Deposit Collection',
            'group' => 'Security Deposit',
            'payment_type' => 'Security Deposit',
            'remark' => $security->remarks ?: ($isRefund ? 'Security deposit refunded' : 'Security deposit collected'),
            'created_by' => $userId ?? Auth::id(),
        ];
    }

    /**
     * Contra (mirror) leg for a security deposit movement. Same amount and
     * metadata as the primary leg, but posted against the Security Deposit
     * account with the opposite debit/credit side and no new journal (it reuses
     * the primary leg's journal via $journalId).
     */
    protected function securityContraData(RentOutSecurity $security, bool $isRefund, ?int $userId, ?int $journalId): array
    {
        $data = $this->securityData($security, $isRefund, $userId);

        // Mirror the opposite side onto the Security Deposit ledger account.
        $data['account_id'] = $this->securityDepositAccountId($security) ?? $data['account_id'];
        $data['credit'] = $isRefund ? $security->amount : 0;
        $data['debit'] = $isRefund ? 0 : $security->amount;
        $data['journal_id'] = $journalId;
        $data['reason'] = $isRefund ? 'Security Deposit Refund (Ledger)' : 'Security Deposit Collection (Ledger)';

        // The journal is already created by the primary leg; do not create another.
        unset($data['counter_account_id'], $data['journal_source']);

        return $data;
    }
}
