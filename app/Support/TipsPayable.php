<?php

namespace App\Support;

use App\Models\Account;
use App\Models\AccountCategory;
use App\Services\TenantService;
use Illuminate\Support\Facades\DB;

/**
 * The locked liability account that holds tips collected on sales until they
 * are paid out to staff. AccountSeeder creates it for new tenants; older
 * tenants get it on their first tipped sale.
 */
final class TipsPayable
{
    public const SLUG = 'tips_payable';

    /** The current tenant's Tips Payable account id, created on first use. */
    public static function accountId(): int
    {
        $existing = Account::slugIdMap()[self::SLUG] ?? null;
        if ($existing) {
            return (int) $existing;
        }

        $tenantId = app(TenantService::class)->getCurrentTenantId();
        $category = AccountCategory::firstOrCreate(['tenant_id' => $tenantId, 'name' => 'Current Liabilities']);

        $id = DB::table('accounts')->where('tenant_id', $tenantId)->where('slug', self::SLUG)->value('id')
            ?? DB::table('accounts')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => 'Tips Payable',
                'slug' => self::SLUG,
                'account_type' => 'liability',
                'description' => 'Tips collected on sales and held for staff',
                'account_category_id' => $category->id,
                'is_locked' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        TenantCache::forget('accounts_slug_id_map');

        return (int) $id;
    }
}
