<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The salon calendar colours bookings Blue (pending = booked), Green
 * (confirmed) and Orange (completed = finished), so appointments gain a
 * `confirmed` status. It also creates `appointment.view all` without granting
 * it: a non-admin employee without it sees only their own appointments, with
 * the customer's contact details hidden.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'confirmed', 'completed', 'cancelled', 'no response'])->default('pending')->change();
        });

        Permission::firstOrCreate(['name' => 'appointment.view all', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('appointments')->where('status', 'confirmed')->update(['status' => 'pending']);

        Schema::table('appointments', function (Blueprint $table): void {
            $table->enum('status', ['pending', 'completed', 'cancelled', 'no response'])->default('pending')->change();
        });

        Permission::where('name', 'appointment.view all')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
