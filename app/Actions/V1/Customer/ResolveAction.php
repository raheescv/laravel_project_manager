<?php

namespace App\Actions\V1\Customer;

use App\Actions\Account\CreateAction as AccountCreateAction;
use App\Models\Account;
use App\Models\AccountCategory;
use RuntimeException;

/**
 * The customer account a mobile caller named by name and phone: the existing
 * one with that name (and phone, when given), or a new one. Sales and salon
 * bookings both reach a walk-in client this way.
 */
class ResolveAction
{
    public function execute(string $name, ?string $mobile): Account
    {
        $name = trim($name);
        $mobile = $mobile ? trim($mobile) : null;

        $existing = Account::customer()->where('name', $name);
        if ($mobile) {
            $existing = $existing->where('mobile', $mobile);
        }
        $existing = $existing->first();

        if ($existing) {
            return $existing;
        }

        $response = (new AccountCreateAction())->execute([
            'account_type' => 'asset',
            'account_category_id' => AccountCategory::firstOrCreate(['name' => 'Account Receivable'])->id,
            'name' => $name,
            'mobile' => $mobile,
            'model' => 'customer',
        ]);

        if (! $response['success']) {
            throw new RuntimeException($response['message']);
        }

        return $response['data'];
    }
}
