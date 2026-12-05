<?php

use App\Models\Account;
use Tests\Support\PosWorld;

/**
 * Customer emails are always stored trimmed and lowercased, on create and update.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);
});

it('stores the customer email in lowercase', function (): void {
    $customer = Account::create([
        'account_type' => 'asset',
        'model' => 'customer',
        'name' => 'Email Case Customer',
        'mobile' => '55000777',
        'email' => '  John.Doe@Example.COM ',
    ]);

    expect($customer->fresh()->email)->toBe('john.doe@example.com');

    $customer->update(['email' => 'MIXED@Case.Org']);

    expect($customer->fresh()->email)->toBe('mixed@case.org');
});

it('stores a blank customer email as null', function (): void {
    $customer = Account::create([
        'account_type' => 'asset',
        'model' => 'customer',
        'name' => 'Blank Email Customer',
        'mobile' => '55000778',
        'email' => '   ',
    ]);

    expect($customer->fresh()->email)->toBeNull();
});
