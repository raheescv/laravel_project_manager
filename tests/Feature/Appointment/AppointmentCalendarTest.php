<?php

use App\Livewire\Appointment\Page;
use App\Livewire\Appointment\Table;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\SalonCalendar;

/**
 * The salon calendar (/appointment/employee-calendar): admins see every staff
 * column with prices and phone numbers; a plain employee sees only the
 * appointments they work on, without the client's phone or the prices.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->admin = $this->world->user;
    $this->stylist = SalonCalendar::employee($this->world, 'Amira Stylist');
    $this->colourist = SalonCalendar::employee($this->world, 'Noor Colourist');

    foreach (['view', 'create', 'edit', 'checkout'] as $action) {
        $permission = Permission::findOrCreate("appointment.{$action}", 'web');
        $this->admin->givePermissionTo($permission);
        $this->stylist->givePermissionTo($permission);
    }

    $this->cut = SalonCalendar::service($this->world, 'Haircut', 45, 80);
    $this->colour = SalonCalendar::service($this->world, 'Colour', 60, 150);
    $this->customer = $this->world->accounts['general_customer'];
    DB::table('accounts')->where('id', $this->customer)->update(['mobile' => '55512345']);

    $this->date = Carbon::tomorrow()->toDateString();
});

function calendarAs(User $user)
{
    return test()->actingAs($user)->withSession(['branch_id' => test()->world->branch->id]);
}

it('renders the calendar page with its Vue config', function (): void {
    calendarAs($this->admin)
        ->get($this->world->url('/appointment/employee-calendar'))
        ->assertSuccessful()
        ->assertSee('appointment-calendar-app', false)
        ->assertSee('calendar\/__ID__\/status', false)
        ->assertDontSee('AppointmentBookingModal', false);
});

it('gives an admin every staff column with phone numbers and prices', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 11:00", "{$this->date} 12:00", [[$this->colour, $this->colourist]]);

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

it('sends each booking\'s note so the calendar card can show it', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]])->update(['notes' => 'Allergic to latex']);

    calendarAs($this->admin)
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->assertJsonPath('data.appointments.0.notes', 'Allergic to latex');
});

it('shows an employee only their own appointments, without phone or prices', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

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
    SalonCalendar::appointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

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

it('sends a service family\'s sizes with their family so the calendar can group them', function (): void {
    $wash = SalonCalendar::service($this->world, 'Hair Wash', 30, 0);
    foreach (['S' => 40, 'XL' => 60] as $size => $price) {
        $wash->replicate()->fill(['parent_id' => $wash->id, 'size' => $size, 'mrp' => $price, 'code' => "HW{$size}"])->save();
    }

    $services = collect(calendarAs($this->admin)
        ->getJson($this->world->url('/appointment/calendar/services'))
        ->assertSuccessful()
        ->json('data'));

    $family = $services->where('family_id', $wash->id);

    expect($services->pluck('id'))->not->toContain($wash->id)
        ->and($family->pluck('size')->sort()->values()->all())->toBe(['S', 'XL'])
        ->and($family->pluck('family_name')->unique()->all())->toBe(['Hair Wash'])
        ->and($family->firstWhere('size', 'XL')['size_name'])->toBe('Size')
        ->and($services->firstWhere('id', $this->cut->id)['family_id'])->toBe($this->cut->id);
});

it('keeps a family head that is a size of its own, as the till offers it', function (): void {
    $wash = SalonCalendar::service($this->world, 'Hair Wash', 30, 50);
    $wash->update(['size' => 'Regular']);
    $wash->replicate()->fill(['parent_id' => $wash->id, 'size' => 'XL', 'code' => 'HWXL'])->save();

    $family = collect(calendarAs($this->admin)
        ->getJson($this->world->url('/appointment/calendar/services'))
        ->assertSuccessful()
        ->json('data'))->where('family_id', $wash->id);

    expect($family->pluck('size')->sort()->values()->all())->toBe(['Regular', 'XL']);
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
    SalonCalendar::appointment($this->world, "{$this->date} 10:30", "{$this->date} 11:30", [[$this->colour, $this->stylist]]);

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
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:00", [[$this->colour, $this->stylist]], 'cancelled');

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
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.end', "{$this->date} 11:45");

    expect($appointment->items()->count())->toBe(2);
});

it('refuses to add services to a finished appointment', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertUnprocessable();

    expect($appointment->items()->count())->toBe(1);
});

it('moves a booking through confirmed to finished', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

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
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    calendarAs($this->stylist)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'confirmed'])
        ->assertNotFound();

    expect($appointment->fresh()->status)->toBe('pending');
});

it('does not let an employee check out an appointment', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');

    calendarAs($this->stylist)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/checkout"))
        ->assertForbidden();
});

it('narrows the appointment list to the employee\'s own bookings', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 13:00", "{$this->date} 14:00", [[$this->colour, $this->colourist]]);

    expect(Appointment::query()->visibleTo($this->stylist)->count())->toBe(1)
        ->and(Appointment::query()->visibleTo($this->admin)->count())->toBe(2);
});

it('checks an appointment out into a draft sale carrying each service\'s unit', function (): void {
    DB::table('inventories')->insert([
        'tenant_id' => $this->world->tenant->id,
        'branch_id' => $this->world->branch->id,
        'product_id' => $this->cut->id,
        'quantity' => 0,
        'batch' => (string) Str::uuid(),
        'cost' => 0,
        'barcode_prefix' => '',
        'barcode_number' => (string) random_int(10000000, 99999999),
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'confirmed');

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/checkout"))
        ->assertSuccessful();

    $sale = Sale::find($appointment->fresh()->sale_id);

    expect($sale)->not->toBeNull()
        ->and($appointment->fresh()->status)->toBe('completed')
        ->and($sale->items)->toHaveCount(1)
        ->and($sale->items->first()->unit_id)->toBe($this->cut->unit_id)
        ->and((float) $sale->items->first()->unit_price)->toBe(80.0);
});

function editBooking(User $user, Appointment $appointment, array $data)
{
    return calendarAs($user)->putJson(test()->world->url("/appointment/calendar/{$appointment->id}"), [
        'account_id' => test()->customer,
        'date' => test()->date,
        'start_time' => '10:00',
        'status' => 'pending',
        'notes' => null,
        ...$data,
    ]);
}

it('edits a booking in one go: day, times, lengths, status, notes and services', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.delete', 'web'));
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->stylist]]);
    $cutLine = $appointment->items()->where('service_id', $this->cut->id)->sole();
    $blowDry = SalonCalendar::service($this->world, 'Blow dry', 30, 40);
    $newDate = Carbon::parse($this->date)->addDay()->toDateString();

    editBooking($this->admin, $appointment, [
        'date' => $newDate,
        'start_time' => '14:15',
        'status' => 'confirmed',
        'notes' => 'Allergic to ammonia',
        'items' => [
            ['id' => $cutLine->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$newDate} 14:15", 'minutes' => 45],
            ['service_id' => $blowDry->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$newDate} 15:00", 'minutes' => 45],
        ],
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$newDate} 14:15")
        ->assertJsonPath('data.end', "{$newDate} 15:45")
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.notes', 'Allergic to ammonia')
        ->assertJsonPath('data.customer.id', $this->customer);

    expect($cutLine->fresh()->employee_id)->toBe($this->colourist->id)
        ->and($appointment->items()->pluck('service_id')->sort()->values()->all())->toBe([$this->cut->id, $blowDry->id]);
});

it('replaces an appointment\'s only service without losing the appointment', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.delete', 'web'));
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    editBooking($this->admin, $appointment, ['items' => [['service_id' => $this->colour->id, 'employee_id' => $this->stylist->id]]])
        ->assertSuccessful();

    expect($appointment->fresh())->not->toBeNull()
        ->and($appointment->items()->pluck('service_id')->all())->toBe([$this->colour->id]);
});

it('keeps the line of a service that was removed and added again', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    $line = $appointment->items()->sole();

    editBooking($this->admin, $appointment, ['items' => [['service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]]])
        ->assertSuccessful();

    expect($appointment->items()->sole()->id)->toBe($line->id)
        ->and($line->fresh()->employee_id)->toBe($this->colourist->id);
});

it('needs the delete permission to take a service off a booking, and changes nothing without it', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->stylist]]);

    editBooking($this->admin, $appointment, ['start_time' => '12:00', 'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]]])
        ->assertUnprocessable();

    expect($appointment->items()->count())->toBe(2)
        ->and($appointment->fresh()->start_time->format('H:i'))->toBe('10:00');
});

it('checks an edited booking against the others but not itself', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 12:00", "{$this->date} 13:00", [[$this->colour, $this->stylist]]);
    $items = [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]];

    editBooking($this->admin, $appointment, ['start_time' => '10:15', 'items' => $items])->assertSuccessful();
    editBooking($this->admin, $appointment, ['start_time' => '11:30', 'items' => $items])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist is busy'));
});

it('refuses to edit a finished appointment, or as a staff-scoped employee', function (): void {
    $items = [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]];
    $finished = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');
    $own = SalonCalendar::appointment($this->world, "{$this->date} 12:00", "{$this->date} 12:45", [[$this->cut, $this->stylist]]);

    editBooking($this->admin, $finished, ['items' => $items])->assertUnprocessable();
    editBooking($this->stylist, $own, ['items' => $items])->assertForbidden();
});

/** "HH:MM-HH:MM" of each service, by service id. */
function serviceTimes(Appointment $appointment): array
{
    return $appointment->items()->orderBy('start_time')->get()
        ->mapWithKeys(fn (AppointmentItem $item): array => [$item->service_id => $item->start_time->format('H:i').'-'.$item->end_time->format('H:i')])
        ->all();
}

function bookAt(array $items, string $start = '10:00')
{
    return calendarAs(test()->admin)->postJson(test()->world->url('/appointment/calendar'), [
        'account_id' => test()->customer,
        'date' => test()->date,
        'start_time' => $start,
        'status' => 'pending',
        'items' => $items,
    ]);
}

it('gives each service its own time, one after another unless told otherwise', function (): void {
    $id = bookAt([
        ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id],
        ['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id],
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.items.0.start', "{$this->date} 10:00")
        ->assertJsonPath('data.items.1.start', "{$this->date} 10:45")
        ->assertJsonPath('data.items.1.end', "{$this->date} 11:45")
        ->json('data.id');

    expect(serviceTimes(Appointment::findOrFail($id)))->toBe([$this->cut->id => '10:00-10:45', $this->colour->id => '10:45-11:45']);
});

it('holds an employee only during their own service', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);

    bookAt([['service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]])->assertSuccessful();
    bookAt([['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]], '10:45')->assertSuccessful();
    bookAt([['service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]], '11:00')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Noor Colourist is busy 10:45 – 11:45 with another service.');
});

it('lets two employees serve a client at once, but not one employee do two services', function (): void {
    $at = fn (User $colourist): array => [
        ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:00"],
        ['service_id' => $this->colour->id, 'employee_id' => $colourist->id, 'start_time' => "{$this->date} 10:00", 'minutes' => 75],
    ];

    bookAt($at($this->stylist))->assertUnprocessable()->assertJsonPath('message', 'Amira Stylist cannot do two services at the same time.');
    bookAt($at($this->colourist))
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$this->date} 10:00")
        ->assertJsonPath('data.end', "{$this->date} 11:15")
        ->assertJsonPath('data.items.1.minutes', 75);
});

it('moves one service of a booking and leaves the other where it is', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    [$cut, $colour] = $appointment->items()->orderBy('id')->get();

    editBooking($this->admin, $appointment, ['items' => [
        ['id' => $cut->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:00", 'minutes' => 45],
        ['id' => $colour->id, 'service_id' => $this->colour->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 14:00", 'minutes' => 60],
    ]])
        ->assertSuccessful()
        ->assertJsonPath('data.end', "{$this->date} 15:00");

    expect(serviceTimes($appointment))->toBe([$this->cut->id => '10:00-10:45', $this->colour->id => '14:00-15:00']);
});

it('adds a service at a time of its own', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 09:30"]],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$this->date} 09:30")
        ->assertJsonPath('data.end', "{$this->date} 10:45");
});

it('shows a staff-scoped employee the time of their own service', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);

    calendarAs($this->colourist->givePermissionTo('appointment.view'))
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->assertJsonPath('data.appointments.0.start', "{$this->date} 10:45")
        ->assertJsonPath('data.appointments.0.end', "{$this->date} 11:45");
});

it('keeps the service times in the list page\'s form until the appointment itself moves', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    calendarAs($this->admin);

    $form = Livewire::test(Page::class)->call('edit', $appointment->id)->set('appointments.notes', 'Window seat')->call('save');
    expect(serviceTimes($appointment))->toBe([$this->cut->id => '10:00-10:45', $this->colour->id => '10:45-11:45']);

    $form->call('edit', $appointment->id)
        ->set('appointments.start_time', "{$this->date} 12:00")
        ->set('appointments.end_time', "{$this->date} 15:30")
        ->call('save');
    expect(serviceTimes($appointment))->toBe([$this->cut->id => '12:00-13:30', $this->colour->id => '13:30-15:30']);
});

it('lists each service with its own time', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    calendarAs($this->admin);

    $rows = Livewire::test(Table::class)->set('filter.to_date', $this->date)->call('sortBy', 'appointment_items.start_time')->viewData('data');

    expect($rows->map(fn ($row): string => $row->start_time->format('H:i').'-'.$row->end_time->format('H:i'))->sort()->values()->all())->toBe(['10:00-10:45', '10:45-11:45']);
});

it('gives the services of existing appointments their times when upgrading', function (): void {
    $exact = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    $stretched = SalonCalendar::appointment($this->world, "{$this->date} 13:00", "{$this->date} 16:30", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    DB::table('appointment_items')->update(['start_time' => null, 'end_time' => null]);

    $migration = require collect(glob(database_path('migrations/*_add_times_to_appointment_items_table.php')))->sole();
    (fn () => $this->backfill())->call($migration);

    expect(serviceTimes($exact))->toBe([$this->cut->id => '10:00-10:45', $this->colour->id => '10:45-11:45'])
        ->and(serviceTimes($stretched))->toBe([$this->cut->id => '13:00-14:30', $this->colour->id => '14:30-16:30']);
});
