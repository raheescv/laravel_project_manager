<?php

use Tests\Support\PosWorld;

/**
 * A required TomSelect hides its <select>, so the browser's "please fill in
 * this field" bubble points at nothing. The app layout opens the first
 * invalid TomSelect instead, e.g. Property No/Unit on the maintenance form.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id, 'branch_name' => $this->world->branch->name]);
});

it('opens the first invalid required dropdown when the form is blocked', function (): void {
    $permission = config('permission.models.permission');
    $this->world->user->givePermissionTo($permission::firstOrCreate(['name' => 'maintenance.create', 'guard_name' => 'web']));

    $this->get($this->world->url(route('property::maintenance::create', [], false)))
        ->assertOk()
        ->assertSee('id="property_id"', false)
        ->assertSee("document.addEventListener('invalid'", false)
        ->assertSee('tomSelect.open();', false);
});
