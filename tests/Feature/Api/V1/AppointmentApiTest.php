<?php

use App\Models\Account;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\SalonCalendar;

/**
 * The salon calendar in the mobile app: the web calendar's rules through
 * /api/v1/appointments, with the same staff scoping.
 *
 * @see App\Http\Controllers\Api\V1\AppointmentController
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->admin = $this->world->user;
    SalonCalendar::openEveryDay($this->world);
    $this->stylist = SalonCalendar::employee($this->world, 'Amira Stylist');
    $this->colourist = SalonCalendar::employee($this->world, 'Noor Colourist');

    foreach (['view', 'create', 'edit'] as $action) {
        $permission = Permission::findOrCreate("appointment.{$action}", 'web');
        $this->admin->givePermissionTo($permission);
        $this->stylist->givePermissionTo($permission);
    }

    $this->cut = SalonCalendar::service($this->world, 'Haircut', 45, 80);
    $this->colour = SalonCalendar::service($this->world, 'Colour', 60, 150);
    $this->customer = $this->world->accounts['general_customer'];
    DB::table('accounts')->where('id', $this->customer)->update(['mobile' => '55512345']);

    $this->date = Carbon::tomorrow()->toDateString();
    $this->api = fn (string $path, string $query = ''): string => $this->world->url('/api/v1/appointments'.$path.'?branch_id='.$this->world->branch->id.$query);
});

function appointmentBooking(array $overrides = []): array
{
    return [
        'account_id' => test()->customer,
        'date' => test()->date,
        'start_time' => '10:00',
        'status' => 'pending',
        'items' => [['service_id' => test()->cut->id, 'employee_id' => test()->stylist->id]],
        ...$overrides,
    ];
}

it('gives an admin every staff column, phone numbers and prices', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    Sanctum::actingAs($this->admin);

    $response = $this->getJson(($this->api)('/calendar', "&from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->assertJsonPath('data.viewer.staff', false)
        ->assertJsonPath('data.can.create', true)
        ->assertJsonPath('data.branch.id', $this->world->branch->id)
        ->assertJsonPath('data.appointments.0.customer.mobile', '55512345')
        ->assertJsonPath('data.appointments.0.items.0.price', 80)
        ->assertJsonPath('data.busy_days', [$this->date]);

    expect(collect($response->json('data.staff'))->pluck('name')->all())->toContain('Amira Stylist', 'Noor Colourist');
});

it('shows an employee only their own column and bookings, without phone or prices', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    SalonCalendar::appointment($this->world, "{$this->date} 12:00", "{$this->date} 13:00", [[$this->colour, $this->colourist]]);
    Sanctum::actingAs($this->stylist);

    $this->getJson(($this->api)('/calendar', "&from={$this->date}&to={$this->date}"))
        ->assertSuccessful()
        ->assertJsonPath('data.viewer.staff', true)
        ->assertJsonCount(1, 'data.staff')
        ->assertJsonPath('data.staff.0.id', $this->stylist->id)
        ->assertJsonCount(1, 'data.appointments')
        ->assertJsonPath('data.appointments.0.customer.mobile', null)
        ->assertJsonPath('data.appointments.0.items.0.price', null);

    $this->getJson(($this->api)('/services'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.price', null);
});

it('refuses the calendar without appointment.view', function (): void {
    $outsider = SalonCalendar::employee($this->world, 'No Access');
    Sanctum::actingAs($outsider);

    $this->getJson(($this->api)('/calendar', "&from={$this->date}&to={$this->date}"))->assertForbidden();
});

it('shows a whole month grid, but no more than six weeks at a time', function (): void {
    $last = Carbon::parse($this->date)->addDays(41);
    SalonCalendar::appointment($this->world, "{$last->toDateString()} 10:00", "{$last->toDateString()} 10:45", [[$this->cut, $this->stylist]]);
    Sanctum::actingAs($this->stylist);

    $this->getJson(($this->api)('/calendar', "&from={$this->date}&to={$last->toDateString()}"))
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.appointments')
        ->assertJsonPath('data.appointments.0.customer.mobile', null);

    $tooFar = $last->copy()->addDay()->toDateString();
    $this->getJson(($this->api)('/calendar', "&from={$this->date}&to={$tooFar}"))->assertUnprocessable();
});

it('books a slot that ends once the services are done', function (): void {
    Sanctum::actingAs($this->admin);

    $response = $this->postJson(($this->api)(''), appointmentBooking([
        'status' => 'confirmed',
        'items' => [
            ['service_id' => $this->cut->id, 'employee_id' => $this->stylist->id],
            ['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id],
        ],
    ]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.start', "{$this->date} 10:00")
        ->assertJsonPath('data.end', "{$this->date} 11:45")
        ->assertJsonCount(2, 'data.items');

    expect(Appointment::withoutGlobalScopes()->findOrFail($response->json('data.id'))->branch_id)->toBe($this->world->branch->id);
});

it('books a walk-in client by name and phone', function (): void {
    Sanctum::actingAs($this->admin);

    $response = $this->postJson(($this->api)(''), appointmentBooking([
        'account_id' => null,
        'customer_name' => 'Fatima Walk-in',
        'customer_mobile' => '55500099',
    ]))->assertCreated()->assertJsonPath('data.customer.name', 'Fatima Walk-in');

    $account = Account::withoutGlobalScopes()->findOrFail(Appointment::withoutGlobalScopes()->findOrFail($response->json('data.id'))->account_id);
    expect($account->mobile)->toBe('55500099');
});

it('asks for a client when none is given', function (): void {
    Sanctum::actingAs($this->admin);

    $this->postJson(($this->api)(''), appointmentBooking(['account_id' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['account_id', 'customer_name']);
});

it('returns the same booking when the app resends it', function (): void {
    Sanctum::actingAs($this->admin);

    $first = $this->postJson(($this->api)(''), appointmentBooking())->assertCreated();
    $this->postJson(($this->api)(''), appointmentBooking())
        ->assertSuccessful()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Appointment::withoutGlobalScopes()->count())->toBe(1);
});

it('refuses a booking that clashes with the staff member\'s day', function (): void {
    SalonCalendar::appointment($this->world, "{$this->date} 10:30", "{$this->date} 11:30", [[$this->colour, $this->stylist]]);
    Sanctum::actingAs($this->admin);

    $this->postJson(($this->api)(''), appointmentBooking())
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist is busy'));
});

it('assigns an employee\'s booking to themselves', function (): void {
    Sanctum::actingAs($this->stylist);

    $response = $this->postJson(($this->api)(''), appointmentBooking([
        'items' => [['service_id' => $this->cut->id, 'employee_id' => $this->colourist->id]],
    ]))->assertCreated();

    expect(AppointmentItem::withoutGlobalScopes()->where('appointment_id', $response->json('data.id'))->pluck('employee_id')->all())
        ->toBe([$this->stylist->id]);
});

it('adds services and stretches the appointment', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    Sanctum::actingAs($this->admin);

    $this->postJson(($this->api)("/{$appointment->id}/services"), [
        'items' => [['service_id' => $this->colour->id, 'employee_id' => $this->colourist->id]],
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.end', "{$this->date} 11:45")
        ->assertJsonCount(2, 'data.items');
});

it('moves a booking through confirmed to finished', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    Sanctum::actingAs($this->stylist);

    $this->patchJson(($this->api)("/{$appointment->id}/status"), ['status' => 'confirmed'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'confirmed');
    $this->putJson(($this->api)("/{$appointment->id}/status"), ['status' => 'completed'])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Appointment marked as completed.');
});

it('checks a client in and starts the service from the app, with the times in the payload', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]], 'confirmed');
    Sanctum::actingAs($this->stylist);

    $this->travelTo(Carbon::parse("{$this->date} 09:55"));
    $this->patchJson(($this->api)("/{$appointment->id}/status"), ['status' => 'arrived'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'arrived')
        ->assertJsonPath('data.checked_in_at', "{$this->date} 09:55");

    $this->travelTo(Carbon::parse("{$this->date} 10:02"));
    $this->patchJson(($this->api)("/{$appointment->id}/status"), ['status' => 'in progress'])
        ->assertSuccessful()
        ->assertJsonPath('data.started_at', "{$this->date} 10:02");
});

it('hides another stylist\'s appointment from an employee', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 12:00", "{$this->date} 13:00", [[$this->colour, $this->colourist]]);
    Sanctum::actingAs($this->stylist);

    $this->patchJson(($this->api)("/{$appointment->id}/status"), ['status' => 'cancelled'])->assertNotFound();
});

it('edits a booking: one service moves to another employee and time, the other stays', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 11:45", [[$this->cut, $this->stylist], [$this->colour, $this->colourist]]);
    [$cut, $colour] = $appointment->items()->orderBy('id')->get();
    $items = [
        ['id' => $cut->id, 'service_id' => $this->cut->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 14:00", 'minutes' => 60],
        ['id' => $colour->id, 'service_id' => $this->colour->id, 'employee_id' => $this->colourist->id, 'start_time' => "{$this->date} 10:45", 'minutes' => 60],
    ];
    Sanctum::actingAs($this->admin);

    $this->putJson(($this->api)("/{$appointment->id}"), appointmentBooking(['start_time' => '10:45', 'items' => $items]))
        ->assertSuccessful()
        ->assertJsonPath('data.start', "{$this->date} 10:45")
        ->assertJsonPath('data.end', "{$this->date} 15:00")
        ->assertJsonPath('data.items.0.start', "{$this->date} 10:45")
        ->assertJsonPath('data.items.1.employee_id', $this->colourist->id)
        ->assertJsonPath('data.items.1.minutes', 60);

    $items[0]['start_time'] = "{$this->date} 11:00";
    $this->putJson(($this->api)("/{$appointment->id}"), appointmentBooking(['items' => $items]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Noor Colourist cannot do two services at the same time.');
});

it('moves a booking to a walk-in client named in the app', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);
    Sanctum::actingAs($this->admin);

    $this->putJson(($this->api)("/{$appointment->id}"), appointmentBooking(['account_id' => null, 'customer_name' => 'Huda Walk-in', 'customer_mobile' => '55598765']))
        ->assertSuccessful()
        ->assertJsonPath('data.customer.name', 'Huda Walk-in');
});

it('does not let a staff-scoped employee rewrite a booking, nor find an unknown one', function (): void {
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    Sanctum::actingAs($this->stylist);
    $this->putJson(($this->api)("/{$appointment->id}"), appointmentBooking(['start_time' => '12:00']))->assertUnprocessable();
    expect($appointment->fresh()->start_time->format('H:i'))->toBe('10:00');

    Sanctum::actingAs($this->admin);
    $this->putJson(($this->api)('/999999'), appointmentBooking())->assertNotFound();
});
