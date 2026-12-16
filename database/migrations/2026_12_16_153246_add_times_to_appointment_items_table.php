<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each service of an appointment gets its own start and end, so an employee is
 * held only while they work. Existing appointments share their time out over
 * their services, one after another, by how long each service takes.
 */
return new class() extends Migration
{
    /** Minutes of a service whose product has no duration set, as the calendar counts them. */
    private const DEFAULT_SERVICE_MINUTES = 30;

    public function up(): void
    {
        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->dateTime('start_time')->nullable()->after('employee_id');
            $table->dateTime('end_time')->nullable()->after('start_time');
            $table->index(['employee_id', 'start_time'], 'appointment_items_employee_start_index');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('appointment_items', function (Blueprint $table): void {
            $table->dropIndex('appointment_items_employee_start_index');
            $table->dropColumn(['start_time', 'end_time']);
        });
    }

    private function backfill(): void
    {
        DB::table('appointments')->select(['id', 'start_time', 'end_time'])->orderBy('id')->chunkById(500, function ($appointments): void {
            $items = DB::table('appointment_items')
                ->leftJoin('products', 'products.id', '=', 'appointment_items.service_id')
                ->whereIn('appointment_items.appointment_id', $appointments->pluck('id'))
                ->orderBy('appointment_items.id')
                ->get(['appointment_items.id', 'appointment_items.appointment_id', 'products.time'])
                ->groupBy('appointment_id');

            foreach ($appointments as $appointment) {
                $this->shareOut($appointment, $items->get($appointment->id, collect()));
            }
        });
    }

    /**
     * @param  Collection<int, stdClass>  $items
     */
    private function shareOut(object $appointment, Collection $items): void
    {
        $start = Carbon::parse($appointment->start_time);
        $length = (int) $start->diffInMinutes(Carbon::parse($appointment->end_time));
        $minutes = $items->map(fn (object $item): int => (int) $item->time > 0 ? (int) $item->time : self::DEFAULT_SERVICE_MINUTES);
        $total = max(1, $minutes->sum());

        $done = 0;
        foreach ($items as $index => $item) {
            $from = $start->copy()->addMinutes((int) round($length * $done / $total));
            $done += $minutes[$index];
            DB::table('appointment_items')->where('id', $item->id)->update([
                'start_time' => $from,
                'end_time' => $start->copy()->addMinutes((int) round($length * $done / $total)),
            ]);
        }
    }
};
