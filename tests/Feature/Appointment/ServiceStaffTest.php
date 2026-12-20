<?php

use App\Livewire\User\ServiceStaff\Table;
use App\Models\Category;
use App\Models\CategoryEmployee;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\SalonCalendar;

/**
 * Employee → Service Staff: which employees do each main category's services.
 * A booking may only give a service to them; a category with nobody listed
 * stays open to every employee.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->admin = $this->world->user;
    SalonCalendar::openEveryDay($this->world);
    $this->stylist = SalonCalendar::employee($this->world, 'Amira Stylist');
    $this->nailTech = SalonCalendar::employee($this->world, 'Noor Nails');

    foreach (['appointment.view', 'appointment.create', 'appointment.edit', 'employee service staff.view', 'employee service staff.edit'] as $name) {
        $this->admin->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }
    foreach (['appointment.view', 'appointment.create', 'appointment.edit'] as $name) {
        $this->nailTech->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    $this->hair = Category::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Hair']);
    $this->nails = Category::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Nails']);
    $this->cut = SalonCalendar::service($this->world, 'Haircut', 45, 80);
    $this->cut->update(['main_category_id' => $this->hair->id]);
    $this->manicure = SalonCalendar::service($this->world, 'Manicure', 30, 60);
    $this->manicure->update(['main_category_id' => $this->nails->id]);

    $this->date = now()->addDay()->toDateString();
});

function mapStaff(Category $category, User $employee): void
{
    CategoryEmployee::create(['tenant_id' => $category->tenant_id, 'category_id' => $category->id, 'employee_id' => $employee->id]);
}

function bookAs(User $user, array $items)
{
    return test()->actingAs($user)->withSession(['branch_id' => test()->world->branch->id])
        ->postJson(test()->world->url('/appointment/calendar'), [
            'account_id' => test()->world->accounts['general_customer'],
            'date' => test()->date,
            'start_time' => '10:00',
            'status' => 'pending',
            'items' => $items,
        ]);
}

it('shows the Service Staff page to those allowed and refuses the rest', function (): void {
    $this->actingAs($this->admin)->withSession(['branch_id' => $this->world->branch->id])
        ->get($this->world->url('/users/employee/service-staff'))
        ->assertSuccessful()
        ->assertSee('Service Staff');

    $this->actingAs($this->stylist)
        ->get($this->world->url('/users/employee/service-staff'))
        ->assertForbidden();
});

it('lists the service categories against the branch employees, and toggles a tick', function (): void {
    $this->actingAs($this->admin);

    $component = Livewire::test(Table::class)
        ->set('branch_id', $this->world->branch->id)
        ->assertSee('Hair')
        ->assertSee('Nails')
        ->assertSee('Noor Nails')
        ->call('toggle', $this->nails->id, $this->nailTech->id);

    expect(CategoryEmployee::where('category_id', $this->nails->id)->pluck('employee_id')->all())->toBe([$this->nailTech->id]);

    $component->call('toggle', $this->nails->id, $this->nailTech->id);

    expect(CategoryEmployee::where('category_id', $this->nails->id)->exists())->toBeFalse();
});

it('ticks every shown employee with All and unticks them with Clear', function (): void {
    $this->actingAs($this->admin);

    $component = Livewire::test(Table::class)
        ->set('branch_id', $this->world->branch->id)
        ->call('assignAll', $this->hair->id);

    expect(CategoryEmployee::where('category_id', $this->hair->id)->pluck('employee_id')->sort()->values()->all())
        ->toEqual(collect([$this->stylist->id, $this->nailTech->id])->sort()->values()->all());

    $component->call('clear', $this->hair->id);

    expect(CategoryEmployee::where('category_id', $this->hair->id)->exists())->toBeFalse();
});

it('does not let a user without edit rights change the mapping', function (): void {
    $this->stylist->givePermissionTo(Permission::findOrCreate('employee service staff.view', 'web'));
    $this->actingAs($this->stylist);

    Livewire::test(Table::class)
        ->call('toggle', $this->nails->id, $this->nailTech->id)
        ->assertForbidden();
});

it('sends who may do each service with the calendar services', function (): void {
    mapStaff($this->nails, $this->nailTech);

    $services = collect($this->actingAs($this->admin)->withSession(['branch_id' => $this->world->branch->id])
        ->getJson($this->world->url('/appointment/calendar/services'))
        ->assertSuccessful()
        ->json('data'))->keyBy('name');

    expect($services['Manicure']['staff_ids'])->toBe([$this->nailTech->id])
        ->and($services['Haircut']['staff_ids'])->toBeNull();
});

it('refuses to book a service with an employee not listed for its category', function (): void {
    mapStaff($this->nails, $this->nailTech);

    bookAs($this->admin, [['service_id' => $this->manicure->id, 'employee_id' => $this->stylist->id]])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Amira Stylist does not do Nails services'));

    bookAs($this->admin, [['service_id' => $this->manicure->id, 'employee_id' => $this->nailTech->id]])
        ->assertSuccessful();
});

it('lets anyone take a service whose category lists nobody', function (): void {
    mapStaff($this->nails, $this->nailTech);

    bookAs($this->admin, [['service_id' => $this->cut->id, 'employee_id' => $this->nailTech->id]])
        ->assertSuccessful();
});

it('refuses to add a service to an appointment for an employee not listed', function (): void {
    mapStaff($this->nails, $this->nailTech);
    $appointment = SalonCalendar::appointment($this->world, "{$this->date} 10:00", "{$this->date} 10:45", [[$this->cut, $this->stylist]]);

    $this->actingAs($this->admin)->withSession(['branch_id' => $this->world->branch->id])
        ->postJson($this->world->url("/appointment/calendar/{$appointment->id}/services"), [
            'items' => [['service_id' => $this->manicure->id, 'employee_id' => $this->stylist->id]],
        ])
        ->assertUnprocessable();

    expect($appointment->items()->count())->toBe(1);
});

it('offers a staff-scoped employee only the services they may do', function (): void {
    mapStaff($this->hair, $this->stylist);

    $names = collect($this->actingAs($this->nailTech)->withSession(['branch_id' => $this->world->branch->id])
        ->getJson($this->world->url('/appointment/calendar/services'))
        ->assertSuccessful()
        ->json('data'))->pluck('name')->all();

    expect($names)->toContain('Manicure')->not->toContain('Haircut');
});
