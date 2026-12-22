<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One appointment may hold the same service, by the same employee, more than
 * once: a group of guests on one booking each having it. The unique index
 * that refused that (under either of the names it was created with) gives way
 * to a plain index on appointment_id, which it used to serve lookups by.
 */
return new class() extends Migration
{
    private const UNIQUE_NAMES = ['appointment_tenant_service_employee_unique', 'appointment_items_tenant_service_employee_unique'];

    public function up(): void
    {
        Schema::table('appointment_items', function (Blueprint $table): void {
            if (! Schema::hasIndex('appointment_items', 'appointment_items_appointment_id_index')) {
                $table->index('appointment_id', 'appointment_items_appointment_id_index');
            }
            if (! Schema::hasIndex('appointment_items', ['tenant_id'])) {
                $table->index('tenant_id', 'appointment_item_tenant_id_index');
            }
        });

        foreach (self::UNIQUE_NAMES as $name) {
            if (Schema::hasIndex('appointment_items', $name)) {
                Schema::table('appointment_items', fn (Blueprint $table) => $table->dropUnique($name));
            }
        }
    }

    public function down(): void
    {
        Schema::table('appointment_items', function (Blueprint $table): void {
            if (! Schema::hasIndex('appointment_items', self::UNIQUE_NAMES[0])) {
                $table->unique(['tenant_id', 'appointment_id', 'service_id', 'employee_id'], self::UNIQUE_NAMES[0]);
            }
            if (Schema::hasIndex('appointment_items', 'appointment_items_appointment_id_index')) {
                $table->dropIndex('appointment_items_appointment_id_index');
            }
        });
    }
};
