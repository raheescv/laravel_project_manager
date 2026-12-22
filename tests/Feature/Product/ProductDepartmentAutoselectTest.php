<?php

use App\Livewire\Product\Page;
use App\Models\Department;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * A new product's Department is preselected only when the tenant has exactly one.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
    Department::query()->delete();
});

it('preselects the department when the tenant has only one', function (): void {
    $department = Department::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Only Dept']);

    Livewire::test(Page::class, ['type' => 'product'])
        ->assertSet('products.department_id', $department->id)
        ->assertSet('products.department.name', 'Only Dept');
});

it('leaves the department empty when the tenant has more than one', function (): void {
    Department::create(['tenant_id' => $this->world->tenant->id, 'name' => 'First Dept']);
    Department::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Second Dept']);

    Livewire::test(Page::class, ['type' => 'product'])
        ->assertSet('products.department_id', null)
        ->assertSet('products.department', []);
});

it('leaves the department empty when the tenant has none', function (): void {
    Livewire::test(Page::class, ['type' => 'product'])
        ->assertSet('products.department_id', null);
});
