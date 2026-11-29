<?php

namespace App\Actions\Student;

use App\Actions\Journal\DeleteAction as JournalDeleteAction;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Sale;
use Exception;

/**
 * Remove a student who was enrolled by mistake. The caller owns the transaction.
 *
 * A student whose account has been posted to (a top-up, a refund, an office entry)
 * is part of the books. Without $deleteTransactions such a student cannot be
 * deleted — set them inactive or graduated instead. With it (the
 * "student.delete with transactions" ability) every journal that touches the
 * student's account is deleted whole, both legs, so the ledger stays balanced.
 *
 * Card purchases are sales, not loose journals: a student with sales is always
 * refused, because a sale journal can only go when the sale itself is deleted.
 */
class DeleteAction
{
    public function execute(int $accountId, int $userId, bool $deleteTransactions = false): array
    {
        try {
            $account = Account::student()->find($accountId);
            if (! $account) {
                throw new Exception("Student not found with the specified ID: $accountId.", 1);
            }

            $invoiceNumbers = Sale::withoutGlobalScopes()
                ->where('tenant_id', $account->tenant_id)
                ->where('account_id', $account->id)
                ->where('status','=','completed')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->pluck('invoice_no');
            if ($invoiceNumbers->isNotEmpty()) {
                $listed = $invoiceNumbers->take(10)->implode(', ');
                $more = $invoiceNumbers->count() > 10 ? ' and '.($invoiceNumbers->count() - 10).' more' : '';
                throw new Exception("{$account->name} has {$invoiceNumbers->count()} card purchase(s): {$listed}{$more}. Delete those sales first or mark the student inactive instead.", 1);
            }

            $journalIds = JournalEntry::where('account_id', $account->id)->distinct()->pluck('journal_id');
            if ($journalIds->isNotEmpty() && ! $deleteTransactions) {
                throw new Exception('This student already has card transactions, so the record cannot be deleted. Mark the student inactive instead.', 1);
            }

            foreach ($journalIds as $journalId) {
                $response = (new JournalDeleteAction())->execute($journalId, $userId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $account->guardians()->detach();
            $account->studentDetail()->delete();

            if (! $account->delete()) {
                throw new Exception('Oops! Something went wrong while deleting the student. Please try again.', 1);
            }

            $return['success'] = true;
            $return['message'] = 'Successfully Deleted Student';
            $return['data'] = $account;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
