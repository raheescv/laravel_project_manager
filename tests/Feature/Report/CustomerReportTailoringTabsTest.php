<?php

use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * /report/customer — the Tailoring and Tailoring Items tabs belong to the
 * tailoring module, so only users who can view tailoring orders see them.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->user = $this->world->user;
    $this->user->givePermissionTo(Permission::findOrCreate('report.customer', 'web'));
    $this->actingAs($this->user);
    session(['branch_id' => $this->world->branch->id]);
});

it('hides the tailoring tabs without the tailoring order permission', function (): void {
    $this->get($this->world->url(route('report::customer', [], false)))
        ->assertOk()
        ->assertSee('Nationality Wise')
        ->assertDontSee('#customer-tailoring', false)
        ->assertDontSee('Tailoring Items');
});

it('shows the tailoring tabs with the tailoring order permission', function (): void {
    $this->user->givePermissionTo(Permission::findOrCreate('tailoring order.view', 'web'));

    $this->get($this->world->url(route('report::customer', [], false)))
        ->assertOk()
        ->assertSee('#customer-tailoring', false)
        ->assertSee('Tailoring Items');
});
