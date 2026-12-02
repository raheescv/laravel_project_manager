<?php

use App\Models\Account;
use App\Models\RentOutTransaction;
use Illuminate\Database\Migrations\Migration;

/**
 * A cleared cheque used to be stored with payment_type 'Cheque' whatever
 * account it cleared into, so the daybook's Payment Type column hid the real
 * payment method. Rewrite those receipts to carry the account's name.
 */
return new class() extends Migration
{
    public function up(): void
    {
        RentOutTransaction::withoutGlobalScopes()
            ->where('model', 'RentOutCheque')
            ->where('payment_type', 'Cheque')
            ->whereNotNull('account_id')
            ->get(['id', 'account_id'])
            ->groupBy('account_id')
            ->each(function ($transactions, $accountId): void {
                $accountName = Account::withoutGlobalScopes()->whereKey($accountId)->value('name');
                if (! $accountName || $accountName === 'Cheque') {
                    return;
                }

                RentOutTransaction::withoutGlobalScopes()
                    ->whereKey($transactions->pluck('id'))
                    ->update(['payment_type' => $accountName]);
            });
    }

    public function down(): void
    {
        RentOutTransaction::withoutGlobalScopes()
            ->where('model', 'RentOutCheque')
            ->whereNotNull('payment_type')
            ->update(['payment_type' => 'Cheque']);
    }
};
