<?php

use App\Actions\Settings\ApiClient\CreateAction;
use App\Actions\Settings\ApiClient\IssueTokenAction;
use App\Actions\Settings\ApiClient\RevokeTokenAction;
use App\Enums\RentOut\AgreementType;
use App\Enums\RentOut\RentOutStatus;
use App\Http\Middleware\AuthenticateApiClient;
use App\Livewire\Settings\ApiClient\Table;
use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Services\TenantService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * The partner API hands one project's units to an outside website: its token opens
 * nothing else, stops working once revoked, and never carries confidential data.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->group = PropertyGroup::create(['name' => 'Skyline']);
    $this->unit = partnerUnit($this->world, $this->group, '101', ['size' => 120.5, 'balcony_size' => 10, 'sale_price' => 1500000, 'kahramaa' => 'KAH-SECRET', 'remark' => 'REMARK-SECRET']);
    $this->client = (new CreateAction())->execute(['name' => '3D website', 'property_group_ids' => [$this->group->id]], $this->world->user->id)['data'];
    $this->token = (new IssueTokenAction())->execute($this->client->id, 365, $this->world->user->id)['data'];
    $this->unitsUrl = $this->world->url('api/v1/partner/units');
});

function partnerUnit(PosWorld $world, PropertyGroup $group, string $number, array $data = []): Property
{
    $building = PropertyBuilding::firstOrCreate(['property_group_id' => $group->id, 'name' => $group->name.' Tower'], ['branch_id' => $world->branch->id]);

    return Property::create($data + [
        'branch_id' => $world->branch->id, 'property_group_id' => $group->id, 'property_building_id' => $building->id,
        'property_type_id' => PropertyType::firstOrCreate(['name' => '2 BR'])->id, 'number' => $number,
    ])->refresh();
}

function partnerAgreement(PosWorld $world, Property $unit, AgreementType $type, RentOutStatus $status): RentOut
{
    return RentOut::create([
        'tenant_id' => $world->tenant->id, 'branch_id' => $world->branch->id, 'property_id' => $unit->id,
        'property_building_id' => $unit->property_building_id, 'property_group_id' => $unit->property_group_id,
        'property_type_id' => $unit->property_type_id, 'account_id' => $world->accounts['general_customer'],
        'agreement_type' => $type, 'status' => $status, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'rent' => 987654,
    ]);
}

/** Guards remember their user between requests of one test; a real request starts clean. */
function partnerGet($test, string $url, ?string $token, array $headers = [])
{
    Auth::forgetGuards();

    return $test->getJson($url, $headers + ($token ? ['Authorization' => 'Bearer '.$token] : []));
}

it('returns exactly the agreed fields for the units of its own project', function (): void {
    $other = PropertyGroup::create(['name' => 'Marina']);
    $foreign = partnerUnit($this->world, $other, '900');
    partnerUnit($this->world, $this->group, '102', ['flag' => 'disabled']);

    $response = partnerGet($this, $this->unitsUrl.'?property_group_id='.$other->id, $this->token)->assertOk();

    expect($response->json('data'))->toEqual([[
        'id' => $this->unit->id, 'project_id' => $this->group->id, 'project' => 'Skyline', 'building' => 'Skyline Tower', 'unit_number' => '101', 'floor' => null,
        'unit_type' => '2 BR', 'size_sqm' => 120.5, 'balcony_sqm' => 10, 'status' => 'available', 'sale_price' => 1500000,
    ]])->and($response->getContent())->not->toContain('SECRET');

    partnerGet($this, $this->unitsUrl.'/'.$this->unit->id, $this->token)->assertOk()->assertJsonPath('data.unit_number', '101');
    partnerGet($this, $this->unitsUrl.'/'.$foreign->id, $this->token)->assertNotFound();
});

it('reads several projects with one token and follows changes to them', function (): void {
    $this->actingAs($this->world->user);
    $this->world->user->givePermissionTo(config('permission.models.permission')::firstOrCreate(['name' => 'api client.create', 'guard_name' => 'web']));
    $marina = PropertyGroup::create(['name' => 'Marina']);
    $marinaUnit = partnerUnit($this->world, $marina, '900');
    partnerUnit($this->world, PropertyGroup::create(['name' => 'Private']), '700');

    $page = Livewire::test(Table::class)->call('edit', $this->client->id)
        ->assertSet('name', '3D website')->assertSet('property_group_ids', [(string) $this->group->id])
        ->set('property_group_ids', [(string) $this->group->id, (string) $marina->id])
        ->call('update')->assertDispatched('success')->assertDispatched('api-client-modal-close');

    expect(partnerGet($this, $this->unitsUrl, $this->token)->assertOk()->json('data.*.unit_number'))->toBe(['101', '900']);

    $this->actingAs($this->world->user);
    $page->call('edit', $this->client->id)->set('property_group_ids', [(string) $this->group->id])->call('update');
    partnerGet($this, $this->unitsUrl.'/'.$marinaUnit->id, $this->token)->assertNotFound();

    $marina->delete();
    foreach ([[], [$marina->id]] as $invalid) {
        expect((new CreateAction())->execute(['name' => 'Bad', 'property_group_ids' => $invalid], $this->world->user->id)['success'])->toBeFalse();
    }
});

it('derives the status from agreements and hides the price unless available', function (?AgreementType $type, ?RentOutStatus $status, array $unit, string $expected): void {
    $this->unit->update($unit);
    if ($type) {
        partnerAgreement($this->world, $this->unit, $type, $status);
    }

    $response = partnerGet($this, $this->unitsUrl, $this->token)->assertOk()
        ->assertJsonPath('data.0.status', $expected);

    expect($response->json('data.0.sale_price'))->toEqual($expected === 'available' ? 1500000 : null)
        ->and($response->getContent())->not->toContain('987654');
})->with([
    'booked' => [AgreementType::Lease, RentOutStatus::Booked, [], 'reserved'],
    'booking submitted, unit already marked sold' => [AgreementType::Lease, RentOutStatus::Booked, ['availability_status' => 'sold', 'status' => 'occupied'], 'reserved'],
    'sale completed' => [AgreementType::Lease, RentOutStatus::Occupied, [], 'sold'],
    'marked sold by hand' => [null, null, ['availability_status' => 'sold'], 'sold'],
    'rented out' => [AgreementType::Rental, RentOutStatus::Occupied, ['status' => 'occupied'], 'reserved'],
    'booking cancelled' => [AgreementType::Lease, RentOutStatus::Cancelled, [], 'available'],
]);

it('refuses a missing, revoked, replaced or expired token', function (): void {
    partnerGet($this, $this->unitsUrl, null)->assertUnauthorized();
    partnerGet($this, $this->unitsUrl, $this->token)->assertOk();

    $new = (new IssueTokenAction())->execute($this->client->id, 90, $this->world->user->id)['data'];
    partnerGet($this, $this->unitsUrl, $this->token)->assertUnauthorized();
    partnerGet($this, $this->unitsUrl, $new)->assertOk();

    $this->travel(91)->days();
    partnerGet($this, $this->unitsUrl, $new)->assertUnauthorized();
    $this->travelBack();

    (new RevokeTokenAction())->execute($this->client->id, $this->world->user->id);
    partnerGet($this, $this->unitsUrl, $new)->assertUnauthorized();
});

it('issues a token without expiry that still stops when revoked', function (): void {
    $token = (new IssueTokenAction())->execute($this->client->id, ApiClient::NO_EXPIRY, $this->world->user->id)['data'];

    expect($this->client->tokens()->first()->expires_at)->toBeNull();
    $this->travel(5)->years();
    partnerGet($this, $this->unitsUrl, $token)->assertOk();
    Livewire::test(Table::class)->assertSee('No expiry');

    (new RevokeTokenAction())->execute($this->client->id, $this->world->user->id);
    partnerGet($this, $this->unitsUrl, $token)->assertUnauthorized();
    expect((new IssueTokenAction())->execute($this->client->id, 9999, $this->world->user->id)['success'])->toBeFalse();
});

it('keeps partner tokens off staff routes and staff off the partner API', function (): void {
    partnerGet($this, $this->world->url('api/user'), $this->token)->assertUnauthorized();
    partnerGet($this, $this->unitsUrl, $this->world->user->createToken('mobile')->plainTextToken)->assertUnauthorized();

    $this->actingAs($this->world->user)->getJson($this->unitsUrl)->assertUnauthorized();
});

it('does not accept a token on another tenant', function (): void {
    $otherWorld = PosWorld::create();

    partnerGet($this, $otherWorld->url('api/v1/partner/units'), $this->token)->assertUnauthorized();
});

it('exposes read routes only', function (): void {
    $methods = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), rtrim(AuthenticateApiClient::PATH, '*')))
        ->flatMap(fn ($route) => $route->methods())->unique()->sort()->values()->all();

    expect($methods)->toBe(['GET', 'HEAD']);
});

it('answers 304 until something changes, including a new booking', function (): void {
    $etag = partnerGet($this, $this->unitsUrl, $this->token)->assertOk()->headers->get('ETag');
    partnerGet($this, $this->unitsUrl, $this->token, ['If-None-Match' => $etag])->assertStatus(304);

    partnerAgreement($this->world, $this->unit, AgreementType::Lease, RentOutStatus::Booked);
    partnerGet($this, $this->unitsUrl, $this->token, ['If-None-Match' => $etag])->assertOk();

    expect(ApiLog::where('service_name', 'Partner API')->where('user_name', '3D website')->count())->toBe(2);
});

it('limits each token to 60 requests a minute', function (): void {
    foreach (range(1, 60) as $i) {
        partnerGet($this, $this->unitsUrl, $this->token)->assertOk();
    }
    partnerGet($this, $this->unitsUrl, $this->token)->assertTooManyRequests();
});

it('creates, replaces and revokes tokens from the settings page', function (): void {
    app(TenantService::class)->setCurrentTenant($this->world->tenant);
    $this->actingAs($this->world->user);
    foreach (['view', 'create', 'revoke'] as $action) {
        $this->world->user->givePermissionTo(config('permission.models.permission')::firstOrCreate(['name' => 'api client.'.$action, 'guard_name' => 'web']));
    }

    $page = Livewire::test(Table::class)
        ->set('name', 'Brochure site')->set('property_group_ids', [(string) $this->group->id])
        ->call('create')->assertDispatched('success');
    $token = $page->get('newToken');
    $client = ApiClient::where('name', 'Brochure site')->firstOrFail();

    expect($token)->not->toBeEmpty()
        ->and($client->tokens()->first()->token)->toBe(hash('sha256', explode('|', $token)[1]));
    $page->assertSee($token)->call('resetForm')->assertDontSee($token);

    $page->call('renew', $client->id)->assertSet('step', 'token')->call('replaceToken')->assertDispatched('success')->assertSet('step', 'created');
    expect($page->get('newToken'))->not->toBe($token)->and($client->tokens()->count())->toBe(1);

    $page->call('resetForm')->call('revoke', $client->id)->assertSee('Revoked');
    expect($client->tokens()->count())->toBe(0)->and($client->refresh()->revoked_at)->not->toBeNull();

    $page->call('renew', $client->id)->call('replaceToken');
    $deletedToken = $page->get('newToken');
    $page->call('resetForm')->call('delete', $client->id)->assertDispatched('success')->assertDontSee('Brochure site');
    expect(ApiClient::find($client->id))->toBeNull()
        ->and(PersonalAccessToken::where('tokenable_type', ApiClient::class)->where('tokenable_id', $client->id)->exists())->toBeFalse();
    partnerGet($this, $this->unitsUrl, $deletedToken)->assertUnauthorized();
    $this->actingAs($this->world->user);

    $this->get($this->world->url('settings/api-client'))->assertOk()->assertSee('API Clients');
});

it('blocks token management without permission', function (): void {
    $this->actingAs($this->world->user);

    Livewire::test(Table::class)->call('create')->assertForbidden();
    Livewire::test(Table::class)->call('edit', $this->client->id)->assertForbidden();
    Livewire::test(Table::class)->call('update')->assertForbidden();
    Livewire::test(Table::class)->call('add')->assertForbidden();
    Livewire::test(Table::class)->call('renew', $this->client->id)->assertForbidden();
    Livewire::test(Table::class)->call('replaceToken')->assertForbidden();
    Livewire::test(Table::class)->call('revoke', $this->client->id)->assertForbidden();
    Livewire::test(Table::class)->call('delete', $this->client->id)->assertForbidden();
});
