<?php

use App\Actions\EmployeeInventory\TransferAction;
use App\Livewire\EmployeeInventory\Holdings;
use App\Livewire\EmployeeInventory\Page;
use App\Models\Inventory;
use App\Models\User;
use App\Models\UserHasBranch;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * The holdings page lists every employee of the branch who has stock on their
 * name, with the products they hold, and can send a line back to the branch.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create(stock: 20);
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $permission = config('permission.models.permission');
    $this->world->user->givePermissionTo($permission::firstOrCreate([
        'name' => 'inventory.transfer',
        'guard_name' => 'web',
    ]));

    $makeEmployee = function (string $name): User {
        $employee = User::factory()->create([
            'tenant_id' => $this->world->tenant->id,
            'type' => 'employee',
            'name' => $name,
            'default_branch_id' => $this->world->branch->id,
            'is_active' => 1,
        ]);
        UserHasBranch::create(['user_id' => $employee->id, 'branch_id' => $this->world->branch->id]);

        return $employee;
    };

    $this->holder = $makeEmployee('Farooq Technician');
    $this->idle = $makeEmployee('Idle Helper');

    $this->branchRow = Inventory::query()
        ->where('product_id', $this->world->product->id)
        ->where('branch_id', $this->world->branch->id)
        ->whereNull('employee_id')
        ->firstOrFail();

    (new TransferAction())->execute([
        'inventory_id' => $this->branchRow->id,
        'employee_id' => $this->holder->id,
        'quantity' => 6,
        'reason' => 'Van stock top-up',
    ], $this->world->user->id);
});

it('lists employees holding stock with their items, skipping those with none', function (): void {
    Livewire::test(Holdings::class)
        ->assertSee('Farooq Technician')
        ->assertSee($this->world->product->name)
        ->assertDontSee('Idle Helper')
        ->assertViewHas('totals', fn (array $totals) => $totals['employees'] === 1 && $totals['units'] === 6.0);
});

it('filters by employee or product and shows an empty state on no match', function (): void {
    Livewire::test(Holdings::class)
        ->set('search', 'Farooq')
        ->assertSee($this->world->product->name)
        ->set('search', $this->world->product->name)
        ->assertSee('Farooq Technician')
        ->set('search', 'no-such-thing-xyz')
        ->assertDontSee('Farooq Technician')
        ->assertSee('No match for');
});

it('returns a holding to branch stock', function (): void {
    $employeeRow = Inventory::query()->where('employee_id', $this->holder->id)->firstOrFail();

    Livewire::test(Holdings::class)
        ->call('returnToBranch', $employeeRow->id)
        ->assertDontSee('Farooq Technician');

    expect((float) Inventory::find($employeeRow->id)->quantity)->toEqual(0.0)
        ->and((float) Inventory::find($this->branchRow->id)->quantity)->toEqual(20.0);
});

it('opens the transfer page with the employee preselected', function (): void {
    Livewire::withQueryParams(['employee_id' => $this->holder->id])
        ->test(Page::class)
        ->assertSet('employee_id', $this->holder->id);
});

it('serves the page behind the transfer permission', function (): void {
    session(['branch_name' => $this->world->branch->name]);

    $this->get(route('inventory::employee-holdings'))->assertOk()->assertSee('Employee Holdings');
});
