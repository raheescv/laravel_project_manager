<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Changing a product's cost or MRP from the stock check screen is a special
 * right: the permission is created but handed to nobody, so it has to be
 * switched on deliberately per role in Settings → Roles.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'inventory.stock check price edit', 'guard_name' => 'web']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'inventory.stock check price edit')->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
