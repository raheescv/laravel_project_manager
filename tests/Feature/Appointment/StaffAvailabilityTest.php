<?php

use App\Models\Appointment;
use App\Models\EmployeeDuty;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkingDay;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\SalonCalendar;

/**
 * The salon calendar follows the business hours (Settings → Working Day,
 * Holidays) and each employee's duty (Employee → Duty Roster): it is told
 * when the salon is closed and who is off, and refuses bookings then.
 *
 * Week of Sun 3 Jan 2027: open 10:00–22:00, Friday closed, Tuesday 5th is a
 * holiday. Aisha works 12:00–20:00 with a break 15:00–15:30 on Mondays, is off
 * every Wednesday and has Thursday 7th off. Joy has nothing set: salon hours.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->admin = $this->world->user;
    $this->aisha = SalonCalendar::employee($this->world, 'Aisha Stylist');
    $this->joy = SalonCalendar::employee($this->world, 'Joy Nails');

    foreach (['appointment.view', 'appointment.create', 'appointment.edit', 'employee duty roster.view', 'employee duty roster.edit'] as $name) {
        $this->admin->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    WorkingDay::query()->delete();
    foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday'] as $order => $day) {
        WorkingDay::create(['day_name' => $day, 'is_working' => true, 'start_time' => '10:00', 'end_time' => '22:00', 'order_no' => $order]);
    }
    WorkingDay::create(['day_name' => 'Friday', 'is_working' => false, 'start_time' => '10:00', 'end_time' => '22:00', 'order_no' => 6]);
    Holiday::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Founders Day', 'date' => '2027-01-05']);

    $duty = fn (array $attributes) => EmployeeDuty::factory()->create(['tenant_id' => $this->world->tenant->id, 'employee_id' => $this->aisha->id, ...$attributes]);
    $duty(['weekday' => 1, 'mode' => 'own', 'start_time' => '12:00', 'end_time' => '20:00', 'break_start' => '15:00', 'break_end' => '15:30']);
    $duty(['weekday' => 3, 'mode' => 'off', 'start_time' => null, 'end_time' => null, 'break_start' => null, 'break_end' => null]);
    EmployeeDuty::factory()->on('2027-01-07')->off()->create(['tenant_id' => $this->world->tenant->id, 'employee_id' => $this->aisha->id]);

    $this->cut = SalonCalendar::service($this->world, 'Haircut', 45, 80);
    $this->customer = $this->world->accounts['general_customer'];
});

function availabilityAs(User $user)
{
    return test()->actingAs($user)->withSession(['branch_id' => test()->world->branch->id]);
}

function bookDuring(string $date, string $time, User $employee)
{
    return availabilityAs(test()->admin)->postJson(test()->world->url('/appointment/calendar'), [
        'account_id' => test()->customer,
        'date' => $date,
        'start_time' => $time,
        'status' => 'pending',
        'items' => [['service_id' => test()->cut->id, 'employee_id' => $employee->id]],
    ]);
}

it('tells the calendar the salon hours, holidays and who is on duty each day', function (): void {
    $data = availabilityAs($this->admin)
        ->getJson($this->world->url('/appointment/calendar/data?from=2027-01-03&to=2027-01-09'))
        ->assertSuccessful()
        ->json('data');

    $aisha = $data['duty'][$this->aisha->id];
    expect($data['hours']['2027-01-03'])->toBe(['open' => '10:00', 'close' => '22:00', 'holiday' => null])
        ->and($data['hours']['2027-01-05'])->toBe(['open' => null, 'close' => null, 'holiday' => 'Founders Day'])
        ->and($data['hours']['2027-01-08'])->toBe(['open' => null, 'close' => null, 'holiday' => null])
        ->and($aisha['2027-01-04'])->toBe(['kind' => 'on', 'label' => 'Own hours', 'once' => false, 'from' => 720, 'to' => 1200, 'rest' => [900, 930]])
        ->and($aisha['2027-01-05'])->toMatchArray(['kind' => 'closed', 'label' => 'Founders Day'])
        ->and($aisha['2027-01-06'])->toMatchArray(['kind' => 'off', 'label' => 'Weekly off', 'once' => false])
        ->and($aisha['2027-01-07'])->toMatchArray(['kind' => 'off', 'label' => 'Day off', 'once' => true])
        ->and($aisha['2027-01-08'])->toMatchArray(['kind' => 'closed', 'label' => 'Salon closed'])
        ->and($data['duty'][$this->joy->id]['2027-01-03'])->toMatchArray(['kind' => 'on', 'from' => 600, 'to' => 1320, 'rest' => null]);
});

it('refuses bookings when the salon is closed or the employee is not on duty', function (string $date, string $time, string $who, ?string $refusal): void {
    $response = bookDuring($date, $time, $this->{$who});

    $refusal === null
        ? $response->assertSuccessful()
        : $response->assertUnprocessable()->assertJsonPath('message', $refusal);
})->with([
    'on duty' => ['2027-01-04', '12:00', 'aisha', null],
    'salon hours by default' => ['2027-01-04', '21:15', 'joy', null],
    'before the salon opens' => ['2027-01-03', '09:30', 'joy', 'Joy Nails works 10:00 – 22:00 on Sun 3 Jan.'],
    'past closing' => ['2027-01-03', '21:30', 'joy', 'Joy Nails works 10:00 – 22:00 on Sun 3 Jan.'],
    'before their own hours' => ['2027-01-04', '11:30', 'aisha', 'Aisha Stylist works 12:00 – 20:00 on Mon 4 Jan.'],
    'on their break' => ['2027-01-04', '14:30', 'aisha', 'Aisha Stylist is on a break 15:00 – 15:30 on Mon 4 Jan.'],
    'weekly day off' => ['2027-01-06', '12:00', 'aisha', 'Aisha Stylist is off on Wed 6 Jan.'],
    'one day off' => ['2027-01-07', '12:00', 'aisha', 'Aisha Stylist is off on Thu 7 Jan.'],
    'holiday' => ['2027-01-05', '12:00', 'joy', 'The salon is closed on Tue 5 Jan (Founders Day).'],
    'closed weekday' => ['2027-01-08', '12:00', 'joy', 'The salon is closed on Fri 8 Jan.'],
]);

it('keeps a booked service where it is after the roster changes, but will not move one into off time', function (): void {
    $appointment = SalonCalendar::appointment($this->world, '2027-01-03 12:00', '2027-01-03 12:45', [[$this->cut, $this->aisha]]);
    $line = $appointment->items()->sole();
    EmployeeDuty::factory()->on('2027-01-03')->off()->create(['tenant_id' => $this->world->tenant->id, 'employee_id' => $this->aisha->id]);

    $edit = fn (string $start) => availabilityAs($this->admin)->putJson($this->world->url("/appointment/calendar/{$appointment->id}"), [
        'account_id' => $this->customer,
        'date' => '2027-01-03',
        'start_time' => $start,
        'status' => 'confirmed',
        'notes' => 'Bring photos',
        'items' => [['id' => $line->id, 'service_id' => $this->cut->id, 'employee_id' => $this->aisha->id, 'start_time' => "2027-01-03 {$start}", 'minutes' => 45]],
    ]);

    $edit('12:00')->assertSuccessful();
    expect($appointment->fresh()->notes)->toBe('Bring photos');

    $edit('13:00')->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist is off on Sun 3 Jan.');
});

it('lets a booking run on into a break or past their hours as extra hours, but not start then', function (): void {
    $appointment = SalonCalendar::appointment($this->world, '2027-01-04 14:00', '2027-01-04 14:45', [[$this->cut, $this->aisha]]);
    $line = $appointment->items()->sole();

    $stretch = fn (string $start, int $minutes, bool $overtime) => availabilityAs($this->admin)->putJson($this->world->url("/appointment/calendar/{$appointment->id}"), [
        'account_id' => $this->customer,
        'date' => '2027-01-04',
        'start_time' => $start,
        'status' => 'pending',
        'overtime' => $overtime,
        'items' => [['id' => $line->id, 'service_id' => $this->cut->id, 'employee_id' => $this->aisha->id, 'start_time' => "2027-01-04 {$start}", 'minutes' => $minutes]],
    ]);

    $stretch('14:00', 75, false)->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist is on a break 15:00 – 15:30 on Mon 4 Jan.');

    $stretch('14:00', 75, true)->assertSuccessful();
    expect($line->fresh()->end_time->format('H:i'))->toBe('15:15');

    $stretch('19:30', 90, true)->assertSuccessful();
    expect($line->fresh()->end_time->format('H:i'))->toBe('21:00');

    $stretch('15:10', 45, true)->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist is on a break 15:00 – 15:30 on Mon 4 Jan.');
    $stretch('20:15', 45, true)->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist works 12:00 – 20:00 on Mon 4 Jan.');
});

it('books new services that run on into extra hours from the booking form, but not ones that start off duty', function (): void {
    $book = fn (string $time, bool $overtime) => availabilityAs($this->admin)->postJson($this->world->url('/appointment/calendar'), [
        'account_id' => $this->customer,
        'date' => '2027-01-04',
        'start_time' => $time,
        'status' => 'pending',
        'overtime' => $overtime,
        'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->aisha->id, 'start_time' => "2027-01-04 {$time}", 'minutes' => 120]],
    ]);

    $book('13:30', false)->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist is on a break 15:00 – 15:30 on Mon 4 Jan.');
    $book('11:30', true)->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist works 12:00 – 20:00 on Mon 4 Jan.');
    $book('13:30', true)->assertSuccessful();

    $appointment = Appointment::query()->sole();
    availabilityAs($this->admin)->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
        'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->aisha->id, 'start_time' => '2027-01-04 19:45', 'minutes' => 45]],
    ])->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist works 12:00 – 20:00 on Mon 4 Jan.');

    availabilityAs($this->admin)->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
        'overtime' => true,
        'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->aisha->id, 'start_time' => '2027-01-04 19:45', 'minutes' => 45]],
    ])->assertSuccessful();
    expect($appointment->items()->count())->toBe(2);
});

it('refuses off-duty bookings from the mobile app too, and sends it the same availability', function (): void {
    Sanctum::actingAs($this->admin);
    $api = fn (string $path, string $query = ''): string => $this->world->url('/api/v1/appointments'.$path.'?branch_id='.$this->world->branch->id.$query);

    $this->getJson($api('/calendar', '&from=2027-01-06&to=2027-01-06'))
        ->assertSuccessful()
        ->assertJsonPath("data.duty.{$this->aisha->id}.2027-01-06.kind", 'off')
        ->assertJsonPath('data.hours.2027-01-06.open', '10:00');

    $this->postJson($api(''), [
        'account_id' => $this->customer,
        'date' => '2027-01-06',
        'start_time' => '12:00',
        'status' => 'pending',
        'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->aisha->id]],
    ])->assertUnprocessable()->assertJsonPath('message', 'Aisha Stylist is off on Wed 6 Jan.');

    expect(Appointment::query()->count())->toBe(0);
});

it('marks an employee off for several days from the calendar, counts their bookings, and puts them back', function (): void {
    SalonCalendar::appointment($this->world, '2027-01-10 12:00', '2027-01-10 12:45', [[$this->cut, $this->joy]]);
    $markOff = fn (array $data) => availabilityAs($this->admin)->postJson($this->world->url('/users/employee/duty-roster/off'), ['employee_id' => $this->joy->id, ...$data]);

    $markOff(['from' => '2027-01-10', 'to' => '2027-01-12', 'off' => true])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Marked off for 3 days.')
        ->assertJsonPath('data', ['days' => 3, 'bookings' => 1]);

    $offDates = fn (): array => EmployeeDuty::query()->where('employee_id', $this->joy->id)->where('mode', 'off')->orderBy('date')->get()->map(fn ($row) => $row->date->toDateString())->all();
    expect($offDates())->toBe(['2027-01-10', '2027-01-11', '2027-01-12']);
    bookDuring('2027-01-11', '12:00', $this->joy)->assertUnprocessable();

    $markOff(['from' => '2027-01-11', 'to' => '2027-01-11', 'off' => false])->assertSuccessful()->assertJsonPath('message', 'Back on duty.');
    expect($offDates())->toBe(['2027-01-10', '2027-01-12']);
    bookDuring('2027-01-11', '12:00', $this->joy)->assertSuccessful();
});

it('refuses marking off without permission, for another branch, or for too long', function (): void {
    $outsider = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'is_active' => 1]);
    $markOff = fn (User $as, array $data) => availabilityAs($as)->postJson($this->world->url('/users/employee/duty-roster/off'), ['employee_id' => $this->joy->id, 'from' => '2027-01-10', 'to' => '2027-01-10', 'off' => true, ...$data]);

    $markOff($this->aisha, [])->assertForbidden();
    $markOff($this->admin, ['employee_id' => $outsider->id])->assertUnprocessable()->assertJsonPath('message', "That employee is not on this branch's roster.");
    $markOff($this->admin, ['to' => '2027-03-13'])->assertUnprocessable()->assertJsonValidationErrors(['to' => 'Mark at most 62 days off at a time.']);
    $markOff($this->admin, ['to' => '2027-03-12'])->assertSuccessful();
});

it('offers the column menu only to those who may use the roster', function (): void {
    availabilityAs($this->admin)->get($this->world->url('/appointment/employee-calendar'))
        ->assertSuccessful()
        ->assertViewHas('config', fn (array $config): bool => $config['can']['roster'] && $config['can']['markOff'] && str_ends_with($config['urls']['markOff'], '/users/employee/duty-roster/off'));

    $this->admin->revokePermissionTo('employee duty roster.edit');
    availabilityAs($this->admin->fresh())->get($this->world->url('/appointment/employee-calendar'))
        ->assertViewHas('config', fn (array $config): bool => $config['can']['roster'] && ! $config['can']['markOff']);
});
