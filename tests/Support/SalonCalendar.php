<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use App\Models\UserHasBranch;
use Illuminate\Support\Str;

/**
 * Salon calendar fixtures on top of a PosWorld: staff, timed services and
 * appointments. Shared by the web calendar and the mobile API tests.
 */
class SalonCalendar
{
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
        foreach ($lines as [$service, $employee]) {
            AppointmentItem::create([
                'tenant_id' => $world->tenant->id,
                'appointment_id' => $appointment->id,
                'service_id' => $service->id,
                'employee_id' => $employee->id,
                'created_by' => $world->user->id,
                'updated_by' => $world->user->id,
            ]);
        }

        return $appointment;
    }
}
