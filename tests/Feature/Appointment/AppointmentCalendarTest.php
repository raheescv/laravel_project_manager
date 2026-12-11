<?php

use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Product;
use App\Models\User;
use App\Models\UserHasBranch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The salon calendar (/appointment/employee-calendar): admins see every staff
 * column with prices and phone numbers; a plain employee sees only the
 * appointments they work on, without the client's phone or the prices.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->admin = $this->world->user;
    $this->stylist = calendarEmployee($this->world, 'Amira Stylist');
    $this->colourist = calendarEmployee($this->world, 'Noor Colourist');

    foreach (['view', 'create', 'edit', 'checkout'] as $action) {
        $permission = Permission::findOrCreate("appointment.{$action}", 'web');
        $this->admin->givePermissionTo($permission);
        $this->stylist->givePermissionTo($permission);
    }

    $this->cut = calendarService($this->world, 'Haircut', 45, 80);
    $this->colour = calendarService($this->world, 'Colour', 60, 150);
    $this->customer = $this->world->accounts['general_customer'];
    DB::table('accounts')->where('id', $this->customer)->update(['mobile' => '55512345']);

    $this->date = Carbon::tomorrow()->toDateString();
});

function calendarEmployee(PosWorld $world, string $name): User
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

function calendarService(PosWorld $world, string $name, int $minutes, float $price): Product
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
function calendarAppointment(PosWorld $world, string $start, string $end, array $lines, string $status = 'pending'): Appointment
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

function calendarAs(User $user)
{
    return test()->actingAs($user)->withSession(['branch_id' => test()->world->branch->id]);
}

it('renders the calendar page with its Vue config', function (): void {
    calendarAs($this->admin)
        ->get($this->world->url('/appointment/employee-calendar'))
        ->assertSuccessful()
        ->assertSee('appointment-calendar-app', false)
        ->assertSee('calendar\/__ID__\/status', false);
});

it('gives an admin every staff column with phone numbers and prices', function (): void {
    calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    calendarAppointment($this->world, "{$this->date} 11:00", "{$this->date} 12:00", [[$this->colour, $this->colourist]]);

    $data = calendarAs($this->admin)
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->json('data');

    expect(collect($data['staff'])->pluck('name')->all())->toBe(['Amira Stylist', 'Noor Colourist'])
        ->and($data['appointments'])->toHaveCount(2)
        ->and($data['appointments'][0]['customer']['mobile'])->toBe('55512345')
        ->and((float) $data['appointments'][0]['items'][0]['price'])->toBe(80.0)
        ->and($data['busy_days'])->toContain($this->date);
});

it('shows an employee only their own appointments, without phone or prices', function (): void {
    calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    calendarAppointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    $data = calendarAs($this->stylist)
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->json('data');

    expect($data['staff'])->toHaveCount(1)
        ->and($data['staff'][0]['id'])->toBe($this->stylist->id)
        ->and($data['appointments'])->toHaveCount(1)
        ->and($data['appointments'][0]['customer']['mobile'])->toBeNull()
        ->and($data['appointments'][0]['items'])->toHaveCount(1)
        ->and($data['appointments'][0]['items'][0]['employee_id'])->toBe($this->stylist->id)
        ->and($data['appointments'][0]['items'][0]['price'])->toBeNull();
});

it('lets an employee with "view all" see the whole book', function (): void {
    $this->stylist->givePermissionTo(Permission::findOrCreate('appointment.view all', 'web'));
    calendarAppointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    $data = calendarAs($this->stylist)
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->json('data');

    expect($data['appointments'])->toHaveCount(1)
        ->and($data['appointments'][0]['customer']['mobile'])->toBe('55512345');
});

it('hides prices from the service list for an employee', function (): void {
    $services = calendarAs($this->stylist)
        ->getJson($this->world->url('/appointment/calendar/services'))
        ->assertSuccessful()
        ->json('data');

    expect(collect($services)->pluck('name')->all())->toContain('Haircut', 'Colour')
        ->and(collect($services)->pluck('price')->unique()->all())->toBe([null]);
});

it('books a slot and ends it after the services', function (): void {
    $response = calendarAs($this->admin)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => '10:00',
            'status' => 'confirmed',
            'items' => [
                ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id],
                ['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id],
            ],
        ])
        ->assertSuccessful();

    $appointment = Appointment::withoutGlobalScopes()->findOrFail($response->json('data.id'));

    expect($appointment->status)->toBe('confirmed')
        ->and($appointment->start_time->format('Y-m-d H:i'))->toBe("{$this->date} 10:00")
        ->and($appointment->end_time->format('Y-m-d H:i'))->toBe("{$this->date} 11:45")
        ->and($appointment->items()->count())->toBe(2);
});

it('refuses a booking that clashes with the staff member\'s other appointment', function (): void {
    calendarAppointment($this->world, "{$this->date} 10:30", "{$this->date} 11:30", [[$this->colour, $this->stylist]]);

    calendarAs($this->admin)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => '10:00',
            'status' => 'pending',
            'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist is busy'));
});

it('ignores a cancelled appointment when checking for clashes', function (): void {
    calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 11:00", [[$this->colour, $this->stylist]], 'cancelled');

    calendarAs($this->admin)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => '10:00',
            'status' => 'pending',
            'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]],
        ])
        ->assertSuccessful();
});

it('assigns an employee\'s booking to themselves whatever they send', function (): void {
    $response = calendarAs($this->stylist)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => '15:00',
            'status' => 'pending',
            'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertSuccessful();

    expect(AppointmentItem::withoutGlobalScopes()->where('appointment_id', $response->json('data.id'))->pluck('employee_id')->all())
        ->toBe([$this->stylist->id]);
});

it('adds services and stretches the appointment', function (): void {
    $appointment = calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.end', "{$this->date} 11:45");

    expect($appointment->items()->count())->toBe(2);
});

it('refuses to add services to a finished appointment', function (): void {
    $appointment = calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertUnprocessable();

    expect($appointment->items()->count())->toBe(1);
});

it('moves a booking through confirmed to finished', function (): void {
    $appointment = calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    calendarAs($this->stylist)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'confirmed'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'confirmed');

    calendarAs($this->stylist)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'completed'])
        ->assertSuccessful();

    expect($appointment->fresh()->status)->toBe('completed');
});

it('hides another stylist\'s appointment from an employee', function (): void {
    $appointment = calendarAppointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    calendarAs($this->stylist)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'confirmed'])
        ->assertNotFound();

    expect($appointment->fresh()->status)->toBe('pending');
});

it('does not let an employee check out an appointment', function (): void {
    $appointment = calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');

    calendarAs($this->stylist)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/checkout"))
        ->assertForbidden();
});

it('narrows the appointment list to the employee\'s own bookings', function (): void {
    calendarAppointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    calendarAppointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    expect(Appointment::query()->visibleTo($this->stylist)->count())->toBe(1)
        ->and(Appointment::query()->visibleTo($this->admin)->count())->toBe(2);
});
