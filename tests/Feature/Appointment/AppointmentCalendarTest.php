<?php

use App\Livewire\Appointment\Page;
use App\Livewire\Appointment\Table;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Configuration;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\WorkingDay;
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
    SalonCalendar::openEveryDay($this->world);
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

it('sends the Settings → Working Day hours so the grid opens and closes with the company', function (): void {
    WorkingDay::query()->delete();
    WorkingDay::create(['day_name' => 'Monday', 'is_working' => true, 'start_time' => '10:00:00', 'end_time' => '22:00:00', 'order_no' => 1]);
    WorkingDay::create(['day_name' => 'Wednesday', 'is_working' => true, 'start_time' => '10:00', 'end_time' => '20:00', 'order_no' => 3]);
    WorkingDay::create(['day_name' => 'Friday', 'is_working' => false, 'start_time' => '09:00', 'end_time' => '18:00', 'order_no' => 5]);

    calendarAs($this->admin)
        ->get($this->world->url('/appointment/employee-calendar'))
        ->assertSuccessful()
        ->assertViewHas('config', fn (array $config): bool => (array) $config['workingHours'] === [
            1 => ['start_time' => '10:00', 'end_time' => '22:00'],
            3 => ['start_time' => '10:00', 'end_time' => '20:00'],
        ]);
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

it('books a walk-in as checked in, but not as released', function (): void {
    $book = fn (string $status, string $time) => calendarAs($this->admin)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => $time,
            'status' => $status,
            'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]],
        ]);

    $appointment = Appointment::withoutGlobalScopes()->findOrFail($book('arrived', '10:00')->assertSuccessful()->json('data.id'));

    expect($appointment->status)->toBe('arrived')
        ->and($appointment->checked_in_at)->not->toBeNull();

    $book('cancelled', '13:00')->assertUnprocessable()->assertJsonValidationErrors('status');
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

it('checks a client in, starts the service and keeps when each happened', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'confirmed');
    $status = fn (string $status) => calendarAs($this->stylist)->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => $status]);

    $this->travelTo(Carbon::parse("{$this->date} 10:04"));
    $status('arrived')->assertSuccessful()
        ->assertJsonPath('message', 'Appointment marked as checked in.')
        ->assertJsonPath('data.status', 'arrived')
        ->assertJsonPath('data.checked_in_at', "{$this->date} 10:04")
        ->assertJsonPath('data.started_at', null);

    $this->travelTo(Carbon::parse("{$this->date} 10:12"));
    $status('in progress')->assertSuccessful()
        ->assertJsonPath('data.checked_in_at', "{$this->date} 10:04")
        ->assertJsonPath('data.started_at', "{$this->date} 10:12");

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
        ])
        ->assertSuccessful();

    $status('pending')->assertSuccessful()->assertJsonPath('data.checked_in_at', null)->assertJsonPath('data.started_at', null);
});

it('goes straight from booked to checked in, and a checked-in client still holds the stylist\'s time', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    calendarAs($this->admin)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'arrived'])
        ->assertSuccessful();
    expect($appointment->fresh()->checked_in_at)->not->toBeNull();

    calendarAs($this->admin)
        ->postJson($this->world->url('/appointment/calendar'), [
            'account_id' => $this->customer,
            'date' => $this->date,
            'start_time' => '10:15',
            'status' => 'pending',
            'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist is busy'));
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
    stockService($this->cut);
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

it('puts an edited booking back as it was when the calendar\'s Undo sends the earlier state', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.delete', 'web'));
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->stylist]]);
    $cutLine = $appointment->items()->where('service_id', $this->cut->id)->sole();
    $colourLine = $appointment->items()->where('service_id', $this->colour->id)->sole();
    $before = [
        ['id' => $cutLine->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:00", 'minutes' => 45],
        ['id' => $colourLine->id, 'service_id' => $this->colour->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:45", 'minutes' => 60],
    ];

    editBooking($this->admin, $appointment, [
        'start_time' => '14:00',
        'status' => 'confirmed',
        'items' => [['id' => $cutLine->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 14:00", 'minutes' => 45]],
    ])->assertSuccessful();
    expect($colourLine->fresh())->toBeNull();

    editBooking($this->admin, $appointment, ['start_time' => '10:00', 'status' => 'pending', 'overtime' => true, 'items' => $before])
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$this->date} 10:00")
        ->assertJsonPath('data.end', "{$this->date} 11:45")
        ->assertJsonPath('data.status', 'pending');

    $lines = $appointment->items()->orderBy('start_time')->get();
    expect($lines->pluck('service_id')->all())->toBe([$this->cut->id, $this->colour->id])
        ->and($lines->pluck('employee_id')->unique()->all())->toBe([$this->stylist->id])
        ->and($lines->first()->id)->toBe($cutLine->id);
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

it('books one service several times for a group, by the same stylist in turn, and bills them as the till does', function (string $rowMode, array $quantities): void {
    Configuration::updateOrCreate(['key' => 'sale_item_row_mode'], ['value' => $rowMode]);
    stockService($this->cut);
    $haircut = ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id];

    $id = bookAt([$haircut, $haircut, $haircut])
        ->assertSuccessful()
        ->assertJsonCount(3, 'data.items')
        ->assertJsonPath('data.end', "{$this->date} 12:15")
        ->json('data.id');
    $appointment = Appointment::findOrFail($id);

    expect($appointment->items()->orderBy('start_time')->get()->map(fn (AppointmentItem $item): string => $item->start_time->format('H:i').'-'.$item->end_time->format('H:i'))->all())
        ->toBe(['10:00-10:45', '10:45-11:30', '11:30-12:15']);

    calendarAs($this->admin)
        ->postJson($this->world->url("/appointment/calendar/{$id}/services"), ['items' => [$haircut]])
        ->assertSuccessful()
        ->assertJsonCount(4, 'data.items');

    calendarAs($this->admin)->postJson($this->world->url("/appointment/calendar/{$id}/checkout"))->assertSuccessful();
    $sale = Sale::findOrFail($appointment->fresh()->sale_id);

    expect($sale->items->map(fn ($item): float => (float) $item->quantity)->all())->toBe($quantities)
        ->and($sale->items->pluck('product_id')->unique()->all())->toBe([$this->cut->id])
        ->and((float) $sale->items->sum('total'))->toBe(320.0);
})->with([
    'merged rows: one line of four' => ['merge', [4.0]],
    'separate rows: a line each' => ['separate', [1.0, 1.0, 1.0, 1.0]],
]);

it('still refuses one stylist doing the same service twice at one time', function (): void {
    $haircut = ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:00"];

    bookAt([$haircut, $haircut])->assertUnprocessable()->assertJsonPath('message', 'Amira Stylist cannot do two services at the same time.');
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

it('lengthens a dragged service up to the next booking of its employee, leaving the other service alone', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 11:30", "{$this->date} 12:15", [[$this->cut, $this->stylist]]);
    [$cut, $colour] = $appointment->items()->orderBy('id')->get();
    $endsAfter = fn (int $minutes): array => ['items' => [
        ['id' => $cut->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$this->date} 10:00", 'minutes' => $minutes],
        ['id' => $colour->id, 'service_id' => $this->colour->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 10:45", 'minutes' => 60],
    ]];

    editBooking($this->admin, $appointment, $endsAfter(90))->assertSuccessful();
    expect(serviceTimes($appointment))->toBe([$this->cut->id => '10:00-11:30', $this->colour->id => '10:45-11:45']);

    editBooking($this->admin, $appointment, $endsAfter(105))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist is busy'));
    expect(serviceTimes($appointment))->toBe([$this->cut->id => '10:00-11:30', $this->colour->id => '10:45-11:45']);
});

it('moves a whole booking to another day with the same staff and gaps, unless one of them is busy there', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    [$cut, $colour] = $appointment->items()->orderBy('id')->get();
    $nextDay = Carbon::parse($this->date)->addDay()->toDateString();
    SalonCalendar::appointment($this->world, "{$nextDay} 16:00", "{$nextDay} 17:00", [[$this->colour, $this->colourist]]);
    $on = fn (string $start, string $then): array => ['date' => $nextDay, 'start_time' => $start, 'items' => [
        ['id' => $cut->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id, 'start_time' => "{$nextDay} {$start}", 'minutes' => 45],
        ['id' => $colour->id, 'service_id' => $this->colour->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$nextDay} {$then}", 'minutes' => 60],
    ]];

    editBooking($this->admin, $appointment, $on('15:00', '15:45'))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Noor Colourist is busy'));

    editBooking($this->admin, $appointment, $on('13:00', '13:45'))
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$nextDay} 13:00")
        ->assertJsonPath('data.end', "{$nextDay} 14:45");
    expect(serviceTimes($appointment))->toBe([$this->cut->id => '13:00-13:45', $this->colour->id => '13:45-14:45'])
        ->and($appointment->items()->orderBy('id')->pluck('employee_id')->all())->toBe([$this->stylist->id, $this->colourist->id]);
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

/**
 * A client of their own (not the shared walk-in account) for the history panel.
 */
function namedClient(string $name): int
{
    $walkIn = DB::table('accounts')->find(test()->customer);

    return DB::table('accounts')->insertGetId([
        'tenant_id' => $walkIn->tenant_id,
        'account_category_id' => $walkIn->account_category_id,
        'account_type' => 'asset',
        'model' => 'customer',
        'name' => $name,
        'mobile' => '55598765',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * A completed till sale of services to the client, one line per [service, employee].
 *
 * @param  list<array{0: Product, 1: User}>  $lines
 */
function serviceSale(int $accountId, string $date, string $invoiceNo, array $lines): int
{
    $world = test()->world;
    $saleId = DB::table('sales')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'branch_id' => $world->branch->id,
        'account_id' => $accountId,
        'invoice_no' => $invoiceNo,
        'date' => $date,
        'status' => 'completed',
        'created_by' => $world->user->id,
        'created_at' => "{$date} 15:00:00",
        'updated_at' => "{$date} 15:00:00",
    ]);
    foreach ($lines as [$service, $employee]) {
        DB::table('sale_items')->insert([
            'tenant_id' => $world->tenant->id,
            'sale_id' => $saleId,
            'employee_id' => $employee->id,
            'inventory_id' => 0,
            'product_id' => $service->id,
            'unit_id' => $service->unit_id,
            'unit_price' => $service->mrp,
            'quantity' => 1,
            'discount' => 0,
            'tax' => 0,
            'created_by' => $world->user->id,
            'updated_by' => $world->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $saleId;
}

it('shows a client\'s earlier appointments and service sales with dates and staff, newest first', function (): void {
    $client = namedClient('Blogger');
    $lastMonth = Carbon::today()->subMonth()->toDateString();
    $lastWeek = Carbon::today()->subWeek()->toDateString();
    $earlier = SalonCalendar::appointment($this->world, "{$lastMonth} 10:00", "{$lastMonth} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]], 'completed');
    $checkedOut = SalonCalendar::appointment($this->world, "{$lastWeek} 12:00", "{$lastWeek} 12:45", [[$this->cut, $this->colourist]], 'completed');
    $current = SalonCalendar::appointment($this->world, "{$this->date} 18:30", "{$this->date} 19:15", [[$this->cut, $this->stylist]]);
    $someoneElse = SalonCalendar::appointment($this->world, "{$lastWeek} 09:00", "{$lastWeek} 09:45", [[$this->cut, $this->stylist]], 'completed');
    Appointment::query()->whereKey([$earlier->id, $checkedOut->id, $current->id])->update(['account_id' => $client]);

    $tillSale = serviceSale($client, Carbon::today()->subDays(3)->toDateString(), 'INV-77', [[$this->colour, $this->stylist]]);
    $checkedOut->update(['sale_id' => serviceSale($client, $lastWeek, 'INV-70', [[$this->cut, $this->colourist]])]);

    $history = calendarAs($this->admin)
        ->getJson($this->world->url("/appointment/calendar/{$current->id}/history"))
        ->assertSuccessful()
        ->json('data');

    expect($history['walk_in'])->toBeFalse()
        ->and($history['customer']['name'])->toBe('Blogger')
        ->and(array_column($history['visits'], 'key'))->toBe(["sale-{$tillSale}", "appointment-{$checkedOut->id}", "appointment-{$earlier->id}"])
        ->and($history['visits'][0])->toMatchArray(['kind' => 'sale', 'reference' => 'INV-77', 'total' => 150.0])
        ->and($history['visits'][0]['services'][0])->toMatchArray(['name' => 'Colour', 'employee' => 'Amira Stylist'])
        ->and($history['visits'][2])->toMatchArray(['date' => $lastMonth, 'time' => '10:00', 'status' => 'completed', 'total' => 230.0])
        ->and(array_column($history['visits'][2]['services'], 'employee'))->toBe(['Amira Stylist', 'Noor Colourist'])
        ->and(array_column($history['visits'][2]['services'], 'minutes'))->toBe([45, 60])
        ->and($history['summary'])->toMatchArray(['visits' => 3, 'last_visit' => Carbon::today()->subDays(3)->toDateString(), 'first_visit' => $lastMonth, 'upcoming' => 0])
        ->and((float) $history['summary']['spent'])->toBe(460.0)
        ->and((float) $history['summary']['average'])->toBe(153.33)
        ->and($history['summary']['top_staff']['count'])->toBe(2)
        ->and($history['summary']['top_service']['count'])->toBe(2)
        ->and($history['visits'][1])->toMatchArray(['reference' => 'INV-70', 'booked_by' => $this->admin->name])
        ->and($history['visits'][2]['services'][1])->toMatchArray(['from' => '10:45', 'to' => '11:45'])
        ->and(collect($history['visits'])->pluck('key'))->not->toContain("appointment-{$someoneElse->id}");
});

it('hides prices in the client history from a staff-scoped employee', function (): void {
    $client = namedClient('Blogger');
    $lastWeek = Carbon::today()->subWeek()->toDateString();
    $earlier = SalonCalendar::appointment($this->world, "{$lastWeek} 10:00", "{$lastWeek} 10:45", [[$this->cut, $this->colourist]], 'completed');
    $current = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    Appointment::query()->whereKey([$earlier->id, $current->id])->update(['account_id' => $client]);

    $history = calendarAs($this->stylist)
        ->getJson($this->world->url("/appointment/calendar/{$current->id}/history"))
        ->assertSuccessful()
        ->json('data');

    expect($history['visits'])->toHaveCount(1)
        ->and($history['visits'][0]['total'])->toBeNull()
        ->and($history['visits'][0]['services'][0])->toMatchArray(['name' => 'Haircut', 'employee' => 'Noor Colourist', 'price' => null])
        ->and($history['summary']['spent'])->toBeNull();
});

it('has no history for the shared walk-in account and none for appointments the viewer cannot see', function (): void {
    $walkIn = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 12:00", "{$this->date} 12:45", [[$this->cut, $this->stylist]], 'completed');
    $notTheirs = SalonCalendar::appointment($this->world, "{$this->date} 14:00", "{$this->date} 14:45", [[$this->colour, $this->colourist]]);

    calendarAs($this->admin)
        ->getJson($this->world->url("/appointment/calendar/{$walkIn->id}/history"))
        ->assertSuccessful()
        ->assertJsonPath('data.walk_in', true)
        ->assertJsonPath('data.visits', []);

    calendarAs($this->stylist)
        ->getJson($this->world->url("/appointment/calendar/{$notTheirs->id}/history"))
        ->assertNotFound();
});

/** Puts a service on sale at the branch, as checkout needs it to be. */
function stockService(Product $service): int
{
    $world = test()->world;

    return DB::table('inventories')->insertGetId([
        'tenant_id' => $world->tenant->id,
        'branch_id' => $world->branch->id,
        'product_id' => $service->id,
        'quantity' => 0,
        'batch' => (string) Str::uuid(),
        'cost' => 0,
        'barcode_prefix' => '',
        'barcode_number' => (string) random_int(10000000, 99999999),
        'created_by' => $world->user->id,
        'updated_by' => $world->user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** A finished appointment checked out into its (draft) sale. */
function checkedOut(array $lines): Appointment
{
    foreach ($lines as [$service]) {
        stockService($service);
    }
    $end = Carbon::parse(test()->date.' 10:00')->addMinutes(collect($lines)->sum(fn (array $line): int => $line[0]->time))->format('Y-m-d H:i');
    $appointment = SalonCalendar::appointment(test()->world, test()->date.' 10:00', $end, $lines, 'confirmed');
    calendarAs(test()->admin)->postJson(test()->world->url("/appointment/calendar/{$appointment->id}/checkout"))->assertSuccessful();

    return $appointment->fresh();
}

it('opens a finished appointment for editing only with "edit completed"', function (): void {
    $finished = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');
    $items = [['id' => $finished->items()->sole()->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]];

    editBooking($this->admin, $finished, ['status' => 'completed', 'items' => $items])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, '"edit completed"'));

    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));

    editBooking($this->admin, $finished, ['status' => 'completed', 'notes' => 'Wrong stylist on the card', 'items' => $items])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.notes', 'Wrong stylist on the card')
        ->assertJsonPath('data.items.0.employee_id', $this->colourist->id);
});

it('moves a finished appointment that was not billed back to an earlier status', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $finished = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'completed');
    $items = [['id' => $finished->items()->sole()->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]];

    editBooking($this->admin, $finished, ['status' => 'confirmed', 'items' => $items])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'confirmed');

    expect($finished->fresh()->status)->toBe('confirmed');
});

it('keeps a finished appointment billed on a completed sale finished, until that sale is deleted', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    $sale = Sale::find($appointment->sale_id);
    $sale->update(['status' => 'completed']);
    $items = [['id' => $appointment->items()->sole()->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]];

    editBooking($this->admin, $appointment, ['status' => 'pending', 'items' => $items])->assertUnprocessable();
    calendarAs($this->admin)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'in progress'])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, $sale->invoice_no));
    expect($appointment->fresh()->status)->toBe('completed');

    $sale->delete();

    editBooking($this->admin, $appointment, ['status' => 'pending', 'items' => $items])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'pending');

    expect($appointment->fresh())->status->toBe('pending')->sale_id->toBeNull();
});

it('deletes the draft sale of a finished appointment moved back from the booking sheet', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    $saleId = $appointment->sale_id;
    expect(Sale::find($saleId)->status)->toBe('draft');

    editBooking($this->admin, $appointment, ['status' => 'confirmed', 'items' => [['id' => $appointment->items()->sole()->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]]])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.sale', null)
        ->assertJsonMissingPath('data.redirect');

    expect($appointment->fresh()->sale_id)->toBeNull()
        ->and(Sale::find($saleId))->toBeNull()
        ->and(Sale::withTrashed()->find($saleId)->items()->count())->toBe(0);
});

it('deletes the draft sale of a finished appointment moved back from the status menu', function (): void {
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    $saleId = $appointment->sale_id;

    calendarAs($this->admin)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'in progress'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'in progress');

    expect($appointment->fresh()->sale_id)->toBeNull()
        ->and(Sale::find($saleId))->toBeNull();
});

it('moves a finished appointment back from the status menu once its sale is cancelled', function (): void {
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    Sale::query()->whereKey($appointment->sale_id)->update(['status' => 'cancelled']);

    calendarAs($this->admin)
        ->patchJson($this->world->url("/appointment/calendar/{$appointment->id}/status"), ['status' => 'arrived'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'arrived');

    expect($appointment->fresh()->sale_id)->toBeNull();
});

it('tells the calendar who may edit a finished appointment, and which sale it was billed on', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);

    calendarAs($this->admin)
        ->get($this->world->url('/appointment/employee-calendar'))
        ->assertSee('"editCompleted":true', false);
    calendarAs($this->admin)
        ->getJson($this->world->url("/appointment/calendar/data?from={$this->date}&to={$this->date}"))
        ->assertJsonPath('data.appointments.0.sale.id', $appointment->sale_id)
        ->assertJsonPath('data.appointments.0.sale.invoice_no', Sale::find($appointment->sale_id)->invoice_no);
});

it('carries an edit of a checked-out appointment over to its sale: client, staff, services, total and payment', function (): void {
    foreach (['appointment.edit completed', 'appointment.delete'] as $permission) {
        $this->admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $blowDry = SalonCalendar::service($this->world, 'Blow dry', 30, 40);
    stockService($blowDry);
    $appointment = checkedOut([[$this->cut, $this->stylist], [$this->colour, $this->stylist]]);
    $sale = Sale::with('items', 'payments')->find($appointment->sale_id);
    $cutLine = $sale->items->firstWhere('product_id', $this->cut->id);
    $colourLine = $sale->items->firstWhere('product_id', $this->colour->id);
    // Something the till sold on top of the appointment, paid with the rest.
    $tillLine = $sale->items()->create([
        'tenant_id' => $this->world->tenant->id,
        'employee_id' => $this->admin->id,
        'inventory_id' => DB::table('inventories')->where('product_id', $this->world->product->id)->value('id'),
        'product_id' => $this->world->product->id,
        'unit_id' => $this->world->product->unit_id,
        'unit_price' => 50,
        'quantity' => 1,
        'conversion_factor' => 1,
        'discount' => 0,
        'tax' => 0,
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);
    $sale->update(['gross_amount' => 280]);
    $sale->payments()->sole()->update(['amount' => 280]);
    $client = namedClient('Layla Haddad');
    $cutItem = $appointment->items()->where('service_id', $this->cut->id)->sole();

    editBooking($this->admin, $appointment, [
        'account_id' => $client,
        'status' => 'completed',
        'items' => [
            ['id' => $cutItem->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id],
            ['service_id' => $blowDry->id, 'employee_id' => $this->stylist->id],
        ],
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.redirect', route('sale::edit', $sale->id));

    $sale = $sale->fresh(['items', 'payments']);

    expect($sale->account_id)->toBe($client)
        ->and($sale->customer_name)->toBe('Layla Haddad')
        ->and($sale->items)->toHaveCount(3)
        ->and($sale->items->find($cutLine->id)->employee_id)->toBe($this->colourist->id)
        ->and($sale->items->find($colourLine->id))->toBeNull()
        ->and($sale->items->find($tillLine->id)->employee_id)->toBe($this->admin->id)
        ->and($sale->items->firstWhere('product_id', $blowDry->id))->toMatchArray(['employee_id' => $this->stylist->id, 'unit_price' => '40.00'])
        ->and((float) $sale->gross_amount)->toBe(170.0)
        ->and((float) $sale->grand_total)->toBe(170.0)
        ->and((float) $sale->payments->sole()->amount)->toBe(170.0)
        ->and((float) $sale->balance)->toBe(0.0);
});

it('keeps a group\'s merged sale line in step when one of its services is taken off or moved to another stylist', function (): void {
    foreach (['appointment.edit completed', 'appointment.delete'] as $permission) {
        $this->admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $appointment = checkedOut([[$this->cut, $this->stylist], [$this->cut, $this->stylist], [$this->cut, $this->stylist]]);
    $sale = Sale::with('items')->find($appointment->sale_id);
    $line = $sale->items->sole();
    expect((float) $line->quantity)->toBe(3.0);
    $ids = $appointment->items()->orderBy('id')->pluck('id');
    $cut = fn (int $id, User $by): array => ['id' => $id, 'service_id' => $this->cut->id, 'employee_id' => $by->id];

    editBooking($this->admin, $appointment, ['status' => 'completed', 'items' => [$cut($ids[0], $this->stylist), $cut($ids[1], $this->stylist)]])->assertSuccessful();
    $sale = $sale->fresh(['items']);

    expect($sale->items)->toHaveCount(1)
        ->and($sale->items->sole()->id)->toBe($line->id)
        ->and((float) $sale->items->sole()->quantity)->toBe(2.0)
        ->and((float) $sale->grand_total)->toBe(160.0);

    editBooking($this->admin, $appointment, ['status' => 'completed', 'items' => [$cut($ids[0], $this->stylist), $cut($ids[1], $this->colourist)]])->assertSuccessful();
    $sale = $sale->fresh(['items']);

    expect($sale->items->mapWithKeys(fn ($item): array => [$item->employee_id => (float) $item->quantity])->all())
        ->toBe([$this->stylist->id => 1.0, $this->colourist->id => 1.0])
        ->and($sale->items->find($line->id)->employee_id)->toBe($this->stylist->id)
        ->and((float) $sale->grand_total)->toBe(160.0);
});

it('leaves the sale alone when only the time or notes of a finished appointment change', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    $saleBefore = Sale::find($appointment->sale_id)->updated_at;
    $this->travel(1)->minutes();

    editBooking($this->admin, $appointment, [
        'start_time' => '11:00',
        'status' => 'completed',
        'notes' => 'Came in late',
        'items' => [['id' => $appointment->items()->sole()->id, 'service_id' => $this->cut->id, 'employee_id' => $this->stylist->id]],
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$this->date} 11:00")
        ->assertJsonMissingPath('data.redirect');

    expect(Sale::find($appointment->sale_id)->updated_at->equalTo($saleBefore))->toBeTrue();
});

it('needs "sale.edit completed" to change a completed sale, and then changes nothing', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    Sale::query()->whereKey($appointment->sale_id)->update(['status' => 'completed']);
    $item = $appointment->items()->sole();

    editBooking($this->admin, $appointment, ['status' => 'completed', 'items' => [['id' => $item->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]]])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'sale "edit completed" permission'));

    expect($item->fresh()->employee_id)->toBe($this->stylist->id)
        ->and(Sale::find($appointment->sale_id)->items()->sole()->employee_id)->toBe($this->stylist->id);
});

it('stays on the calendar when a finished appointment changes staff but not what its sale comes to', function (): void {
    $this->admin->givePermissionTo(Permission::findOrCreate('appointment.edit completed', 'web'));
    $appointment = checkedOut([[$this->cut, $this->stylist]]);
    $item = $appointment->items()->sole();

    editBooking($this->admin, $appointment, ['status' => 'completed', 'items' => [['id' => $item->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]]])
        ->assertSuccessful()
        ->assertJsonMissingPath('data.redirect');

    expect(Sale::find($appointment->sale_id)->items()->sole()->employee_id)->toBe($this->colourist->id);
});
