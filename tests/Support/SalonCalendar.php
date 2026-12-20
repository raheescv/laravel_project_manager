<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use App\Models\UserHasBranch;
use App\Models\WorkingDay;
use App\Services\Appointment\ServiceTimes;
use Illuminate\Support\Str;

/**
 * Salon calendar fixtures on top of a PosWorld: staff, timed services and
 * appointments. Shared by the web calendar and the mobile API tests.
 */
class SalonCalendar
{
    /**
     * Settings → Working Day open every day from 08:00 to 23:00, so bookings
     * on whatever day the tests run are inside the salon's hours.
     */
    public static function openEveryDay(PosWorld $world): void
    {
        WorkingDay::query()->delete();
        foreach (array_keys(WorkingDay::DAY_INDEX) as $order => $day) {
            WorkingDay::create(['tenant_id' => $world->tenant->id, 'day_name' => ucfirst($day), 'is_working' => true, 'start_time' => '08:00', 'end_time' => '23:00', 'order_no' => $order]);
        }
    }

    public static function employee(PosWorld $world, string $name): User
    {
        $user = User::factory()->create([
            'tenant_id' => $world->tenant->id,
            'default_branch_id' => $world->branch->id,
            'name' => $name,
            'type' => 'employee',
            'is_admin' => 0,
            'is_active' => 1,
        ]);
        UserHasBranch::create(['user_id' => $user->id, 'branch_id' => $world->branch->id]);

        return $user;
    }

    public static function service(PosWorld $world, string $name, int $minutes, float $price): Product
    {
        return Product::create([
            'tenant_id' => $world->tenant->id,
            'type' => 'service',
            'name' => $name,
            'code' => 'S'.Str::upper(Str::random(6)),
            'unit_id' => $world->product->unit_id,
            'department_id' => $world->product->department_id,
            'main_category_id' => $world->product->main_category_id,
            'mrp' => $price,
            'time' => $minutes,
            'created_by' => $world->user->id,
            'updated_by' => $world->user->id,
        ]);
    }

    /**
     * One service after another, sharing out the appointment's time.
     *
     * @param  list<array{0: Product, 1: User}>  $lines
     */
    public static function appointment(PosWorld $world, string $start, string $end, array $lines, string $status = 'pending'): Appointment
    {
        $appointment = Appointment::create([
            'tenant_id' => $world->tenant->id,
            'branch_id' => $world->branch->id,
            'account_id' => $world->accounts['general_customer'],
            'start_time' => $start,
            'end_time' => $end,
            'color' => '#3788d8',
            'status' => $status,
            'created_by' => $world->user->id,
            'updated_by' => $world->user->id,
        ]);
        $items = array_map(fn (array $line): array => ['service_id' => $line[0]->id, 'employee_id' => $line[1]->id], $lines);
        foreach (ServiceTimes::sharing($items, $appointment->start_time, $appointment->end_time) as $item) {
            AppointmentItem::create([
                ...$item,
                'tenant_id' => $world->tenant->id,
                'appointment_id' => $appointment->id,
                'created_by' => $world->user->id,
                'updated_by' => $world->user->id,
            ]);
        }

        return $appointment;
    }
}
