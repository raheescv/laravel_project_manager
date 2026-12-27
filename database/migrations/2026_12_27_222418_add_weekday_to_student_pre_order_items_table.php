<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A weekly pre-order holds its own meals for each school day.
 *
 * `weekday` (ISO 1–7) says which day of the weekly order a line belongs to; 0 is a
 * day order's line. The weekly orders already saved had one list for all their
 * days, so each line is copied onto every day the order covered.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('student_pre_order_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('weekday')->default(0)->after('product_id');
            $table->unique(['student_pre_order_id', 'weekday', 'product_id'], 'student_pre_order_items_day_unique');
        });

        Schema::table('student_pre_order_items', function (Blueprint $table) {
            $table->dropUnique('student_pre_order_items_unique');
        });

        $now = now();
        DB::table('student_pre_orders')
            ->where('type', 'weekly')
            ->orderBy('id')
            ->each(function (object $order) use ($now): void {
                $weekdays = array_values(array_unique(array_map('intval', (array) json_decode((string) $order->weekdays, true))));
                if (! $weekdays) {
                    return;
                }

                $lines = DB::table('student_pre_order_items')->where('student_pre_order_id', $order->id)->where('weekday', 0)->get();
                foreach ($lines as $line) {
                    foreach (array_slice($weekdays, 1) as $weekday) {
                        DB::table('student_pre_order_items')->insert([
                            'tenant_id' => $line->tenant_id,
                            'student_pre_order_id' => $line->student_pre_order_id,
                            'product_id' => $line->product_id,
                            'weekday' => $weekday,
                            'quantity' => $line->quantity,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                    DB::table('student_pre_order_items')->where('id', $line->id)->update(['weekday' => $weekdays[0]]);
                }
            });
    }

    public function down(): void
    {
        DB::table('student_pre_order_items')
            ->join('student_pre_orders', 'student_pre_orders.id', '=', 'student_pre_order_items.student_pre_order_id')
            ->where('student_pre_orders.type', 'weekly')
            ->select('student_pre_order_items.id', 'student_pre_order_items.student_pre_order_id', 'student_pre_order_items.product_id')
            ->orderBy('student_pre_order_items.id')
            ->get()
            ->groupBy(fn (object $line) => $line->student_pre_order_id.'-'.$line->product_id)
            ->each(fn ($lines) => DB::table('student_pre_order_items')->whereIn('id', $lines->skip(1)->pluck('id'))->delete());

        Schema::table('student_pre_order_items', function (Blueprint $table) {
            $table->unique(['student_pre_order_id', 'product_id'], 'student_pre_order_items_unique');
        });

        Schema::table('student_pre_order_items', function (Blueprint $table) {
            $table->dropUnique('student_pre_order_items_day_unique');
            $table->dropColumn('weekday');
        });
    }
};
