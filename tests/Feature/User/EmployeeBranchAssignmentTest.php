<?php

use App\Livewire\User\Employee\Page;
use App\Models\Branch;
use App\Models\Designation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserHasBranch;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Every new employee is created with a branch: the tenant's only branch is
 * assigned automatically, otherwise one has to be picked.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'employee.create', 'guard_name' => 'web']));
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
    $this->designation = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Staff '.uniqid()]);
});

it('assigns the only branch automatically to a new employee', function (): void {
    Livewire::test(Page::class)
        ->assertSet('branch_id', $this->world->branch->id)
        ->set('users.name', 'Single Branch Stylist')
        ->set('users.designation_id', $this->designation->id)
        ->call('save')
        ->assertHasNoErrors();

    $employee = User::query()->where('name', 'Single Branch Stylist')->firstOrFail();

    expect(UserHasBranch::query()->where('user_id', $employee->id)->pluck('branch_id')->all())->toBe([$this->world->branch->id])
        ->and((int) $employee->default_branch_id)->toBe($this->world->branch->id);
});

it('preselects the session branch and saves the picked branch when there are several', function (): void {
    $second = $this->world->addBranch();

    Livewire::test(Page::class)
        ->assertSet('branch_id', $this->world->branch->id)
        ->assertSee('Select branch')
        ->set('branch_id', $second->id)
        ->set('users.name', 'Second Branch Stylist')
        ->set('users.designation_id', $this->designation->id)
        ->call('save')
        ->assertHasNoErrors();

    $employee = User::query()->where('name', 'Second Branch Stylist')->firstOrFail();

    expect(UserHasBranch::query()->where('user_id', $employee->id)->pluck('branch_id')->all())->toBe([$second->id])
        ->and((int) $employee->default_branch_id)->toBe($second->id);
});

it('requires a branch for a new employee', function (): void {
    $this->world->addBranch();

    Livewire::test(Page::class)
        ->set('branch_id', '')
        ->set('users.name', 'No Branch Stylist')
        ->set('users.designation_id', $this->designation->id)
        ->call('save')
        ->assertHasErrors(['branch_id' => 'required']);

    expect(User::query()->where('name', 'No Branch Stylist')->exists())->toBeFalse();
});

it('rejects a branch from another tenant', function (): void {
    $foreignBranch = Branch::create([
        'tenant_id' => Tenant::factory()->create()->id,
        'name' => 'Foreign Branch',
        'code' => 'FB',
    ]);

    Livewire::test(Page::class)
        ->set('branch_id', $foreignBranch->id)
        ->set('users.name', 'Foreign Branch Stylist')
        ->set('users.designation_id', $this->designation->id)
        ->call('save')
        ->assertHasErrors(['branch_id' => 'exists']);
});
