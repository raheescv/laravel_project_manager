<?php

use App\Actions\KitchenProduction\CancelAction;
use App\Actions\KitchenProduction\CreateAction;
use App\Actions\KitchenProduction\DeleteAction;
use App\Actions\KitchenProduction\UpdateAction;
use App\Livewire\KitchenProduction\View;
use App\Models\Inventory;
use App\Models\InventoryLog;
use App\Models\KitchenProduction;
use App\Models\Product;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create(stock: 10);
    $this->inventory = Inventory::query()
        ->where('product_id', $this->world->product->id)
        ->where('branch_id', $this->world->branch->id)
        ->whereNull('employee_id')
        ->firstOrFail();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id, 'branch_name' => $this->world->branch->name]);
});

function kitchenStock(Inventory $inventory): float
{
    return (float) Inventory::query()->whereKey($inventory->id)->value('quantity');
}

function grantKitchen(array $permissions): void
{
    foreach ($permissions as $permission) {
        auth()->user()->givePermissionTo(Permission::findOrCreate('kitchen production.'.$permission, 'web'));
    }
}

/**
 * @param  array<int, array<string, mixed>>  $items
 * @return array<string, mixed>
 */
function kitchenPayload(string $status, array $items): array
{
    return [
        'branch_id' => session('branch_id'),
        'date' => now()->toDateString(),
        'title' => 'Morning batch',
        'remarks' => 'Biryani for lunch',
        'status' => $status,
        'items' => $items,
    ];
}

it('adds the produced quantity to the branch stock when completed', function (): void {
    $response = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 25],
    ]), $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(35.0);

    $production = KitchenProduction::firstOrFail();
    expect($production->status)->toBe('completed')
        ->and($production->completed_by)->toBe($this->world->user->id)
        ->and($production->total_quantity)->toBe(25.0)
        ->and($production->total_cost)->toBe(250.0)
        ->and($production->items()->value('product_id'))->toBe($this->world->product->id);

    $log = InventoryLog::query()->where('model', 'KitchenProduction')->where('model_id', $production->id)->firstOrFail();
    expect((float) $log->quantity_in)->toBe(25.0)
        ->and($log->remarks)->toBe("Kitchen Production:{$production->reference} [Morning batch]");
});

it('saves a draft without touching stock, then completes it', function (): void {
    $response = (new CreateAction())->execute(kitchenPayload('pending', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 5],
    ]), $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(10.0);

    $production = $response['data'];
    $itemId = $production->items()->value('id');

    $response = (new UpdateAction())->execute(kitchenPayload('completed', [
        ['id' => $itemId, 'inventory_id' => $this->inventory->id, 'quantity' => 7],
    ]), $production->id, $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(17.0)
        ->and($production->fresh()->status)->toBe('completed');
});

it('reverses and re-applies the stock when a completed production is edited', function (): void {
    grantKitchen(['edit completed']);
    $second = Product::factory()->create([
        'tenant_id' => $this->world->tenant->id,
        'unit_id' => $this->world->product->unit_id,
        'department_id' => $this->world->product->department_id,
        'main_category_id' => $this->world->product->main_category_id,
    ]);
    $secondInventory = Inventory::query()->where('product_id', $second->id)->where('branch_id', $this->world->branch->id)->first()
        ?? Inventory::create([
            'tenant_id' => $this->world->tenant->id,
            'branch_id' => $this->world->branch->id,
            'product_id' => $second->id,
            'quantity' => 3,
            'cost' => 4,
            'batch' => 'General',
            'barcode_number' => '55500011',
            'created_by' => $this->world->user->id,
            'updated_by' => $this->world->user->id,
        ]);
    $secondInventory->forceFill(['quantity' => 3])->saveQuietly();

    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 20],
    ]), $this->world->user->id)['data'];
    expect(kitchenStock($this->inventory))->toBe(30.0);

    $itemId = $production->items()->value('id');
    $response = (new UpdateAction())->execute(kitchenPayload('completed', [
        ['id' => $itemId, 'inventory_id' => $this->inventory->id, 'quantity' => 12],
        ['inventory_id' => $secondInventory->id, 'quantity' => 6],
    ]), $production->id, $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(22.0)
        ->and(kitchenStock($secondInventory))->toBe(9.0)
        ->and($production->fresh()->total_quantity)->toBe(18.0);

    $response = (new UpdateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $secondInventory->id, 'quantity' => 1],
    ]), $production->id, $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(10.0)
        ->and(kitchenStock($secondInventory))->toBe(4.0)
        ->and($production->items()->count())->toBe(1);
});

it('refuses to edit a completed production without the edit completed permission', function (): void {
    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 4],
    ]), $this->world->user->id)['data'];

    $response = (new UpdateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 9],
    ]), $production->id, $this->world->user->id);

    expect($response['success'])->toBeFalse()
        ->and($response['message'])->toContain('permission')
        ->and(kitchenStock($this->inventory))->toBe(14.0);
});

it('takes the stock back out when a completed production is cancelled', function (): void {
    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 8],
    ]), $this->world->user->id)['data'];

    $response = (new CancelAction())->execute($production->id, $this->world->user->id);

    expect($response['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(10.0)
        ->and($production->fresh()->status)->toBe('cancelled')
        ->and((new CancelAction())->execute($production->id, $this->world->user->id)['success'])->toBeFalse()
        ->and((new UpdateAction())->execute(kitchenPayload('completed', [
            ['inventory_id' => $this->inventory->id, 'quantity' => 1],
        ]), $production->id, $this->world->user->id)['success'])->toBeFalse()
        ->and(kitchenStock($this->inventory))->toBe(10.0);
});

it('deletes drafts and cancelled entries but not completed ones', function (): void {
    $completed = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 2],
    ]), $this->world->user->id)['data'];
    $draft = (new CreateAction())->execute(kitchenPayload('pending', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 2],
    ]), $this->world->user->id)['data'];

    expect((new DeleteAction())->execute($completed->id, $this->world->user->id)['success'])->toBeFalse()
        ->and((new DeleteAction())->execute($draft->id, $this->world->user->id)['success'])->toBeTrue()
        ->and(KitchenProduction::find($draft->id))->toBeNull();

    (new CancelAction())->execute($completed->id, $this->world->user->id);

    expect((new DeleteAction())->execute($completed->id, $this->world->user->id)['success'])->toBeTrue()
        ->and(kitchenStock($this->inventory))->toBe(10.0);
});

it('rejects an entry without products or with a zero quantity', function (array $items): void {
    $response = (new CreateAction())->execute(kitchenPayload('completed', $items), $this->world->user->id);

    expect($response['success'])->toBeFalse()
        ->and(KitchenProduction::count())->toBe(0)
        ->and(kitchenStock($this->inventory))->toBe(10.0);
})->with([
    'no products' => [[]],
    'zero quantity' => fn () => [['inventory_id' => $this->inventory->id, 'quantity' => 0]],
]);

it('refuses stock records of another branch', function (): void {
    $otherBranch = $this->world->addBranch('Doha Branch', 'DB');
    $otherInventory = Inventory::query()
        ->where('product_id', $this->world->product->id)
        ->where('branch_id', $otherBranch->id)
        ->firstOrFail();

    $response = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $otherInventory->id, 'quantity' => 5],
    ]), $this->world->user->id);

    expect($response['success'])->toBeFalse()
        ->and($response['message'])->toBe('The selected product has no stock record in this branch.')
        ->and(kitchenStock($otherInventory))->toBe((float) $otherInventory->quantity);
});

function kitchenUrl(PosWorld $world, string $name, array $parameters = []): string
{
    return $world->url(route($name, $parameters, false));
}

it('opens the Vue entry page with today as the default date', function (): void {
    grantKitchen(['create']);

    $this->get(kitchenUrl($this->world, 'kitchen-production::create'))
        ->assertSuccessful()
        ->assertSee('id="kitchen-production-app"', false)
        ->assertViewHas('config', fn (array $config): bool => $config['today'] === now()->toDateString()
            && $config['production'] === null
            && $config['branch'] === 'Main Branch'
            && $config['urls']['save'] === route('kitchen-production::store'));
});

it('finds branch products by name, code or exact barcode', function (): void {
    grantKitchen(['view']);
    $this->world->addBranch('Doha Branch', 'DB');

    $response = $this->getJson(kitchenUrl($this->world, 'kitchen-production::products', ['search' => $this->inventory->barcode]))
        ->assertSuccessful()
        ->json('data');

    expect($response)->toHaveCount(1)
        ->and($response[0]['inventory_id'])->toBe($this->inventory->id)
        ->and($response[0]['exact'])->toBeTrue()
        ->and((float) $response[0]['stock'])->toBe(10.0);

    $byName = $this->getJson(kitchenUrl($this->world, 'kitchen-production::products', ['search' => $this->world->product->name]))->json('data');
    expect(collect($byName)->pluck('inventory_id')->all())->toBe([$this->inventory->id]);
});

it('completes a production through the save endpoint', function (): void {
    grantKitchen(['create']);

    $response = $this->postJson(kitchenUrl($this->world, 'kitchen-production::store'), [
        'date' => now()->toDateString(),
        'title' => 'Lunch prep',
        'remarks' => null,
        'status' => 'completed',
        'items' => [['inventory_id' => $this->inventory->id, 'quantity' => 15, 'remarks' => 'Tray 1']],
    ])->assertSuccessful();

    $production = KitchenProduction::firstOrFail();
    expect($response->json('data.redirect'))->toBe(route('kitchen-production::view', $production->id))
        ->and($response->json('message'))->toBe('Kitchen production completed and stock added')
        ->and(kitchenStock($this->inventory))->toBe(25.0)
        ->and($production->items()->value('remarks'))->toBe('Tray 1');
});

it('sends a draft back to the list without touching stock', function (): void {
    grantKitchen(['create']);

    $response = $this->postJson(kitchenUrl($this->world, 'kitchen-production::store'), [
        'date' => now()->toDateString(),
        'title' => 'Prep for tomorrow',
        'status' => 'pending',
        'items' => [['inventory_id' => $this->inventory->id, 'quantity' => 4]],
    ])->assertSuccessful();

    expect($response->json('data.redirect'))->toBe(route('kitchen-production::index'))
        ->and(KitchenProduction::firstOrFail()->status)->toBe('pending')
        ->and(kitchenStock($this->inventory))->toBe(10.0);
});

it('answers 422 with field errors for a missing title or quantity', function (): void {
    grantKitchen(['create']);

    $this->postJson(kitchenUrl($this->world, 'kitchen-production::store'), [
        'date' => now()->toDateString(),
        'title' => '',
        'status' => 'completed',
        'items' => [['inventory_id' => $this->inventory->id, 'quantity' => 0]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'items.0.quantity']);

    expect(KitchenProduction::count())->toBe(0);
});

it('updates a completed production through the save endpoint', function (): void {
    grantKitchen(['edit', 'edit completed']);
    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 10],
    ]), $this->world->user->id)['data'];

    $this->get(kitchenUrl($this->world, 'kitchen-production::edit', ['id' => $production->id]))
        ->assertSuccessful()
        ->assertViewHas('config', fn (array $config): bool => $config['production']['status'] === 'completed'
            && $config['production']['items'][0]['quantity'] === 10.0);

    $this->putJson(kitchenUrl($this->world, 'kitchen-production::update', ['id' => $production->id]), [
        'date' => now()->toDateString(),
        'title' => 'Morning batch',
        'status' => 'completed',
        'items' => [['id' => $production->items()->value('id'), 'inventory_id' => $this->inventory->id, 'quantity' => 4]],
    ])
        ->assertSuccessful()
        ->assertJsonPath('message', 'Kitchen production updated and stock re-applied');

    expect(kitchenStock($this->inventory))->toBe(14.0);
});

it('sends a cancelled production to its view page instead of the editor', function (): void {
    grantKitchen(['edit']);
    $production = (new CreateAction())->execute(kitchenPayload('pending', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 1],
    ]), $this->world->user->id)['data'];
    (new CancelAction())->execute($production->id, $this->world->user->id);

    $this->get(kitchenUrl($this->world, 'kitchen-production::edit', ['id' => $production->id]))
        ->assertRedirect(route('kitchen-production::view', $production->id));
});

it('refuses to save without the create permission', function (): void {
    $this->postJson(kitchenUrl($this->world, 'kitchen-production::store'), [
        'date' => now()->toDateString(),
        'title' => 'Lunch prep',
        'status' => 'completed',
        'items' => [['inventory_id' => $this->inventory->id, 'quantity' => 2]],
    ])->assertForbidden();

    expect(kitchenStock($this->inventory))->toBe(10.0);
});

it('cancels from the view page only with the cancel permission', function (): void {
    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 6],
    ]), $this->world->user->id)['data'];

    Livewire::test(View::class, ['table_id' => $production->id])
        ->call('cancel')
        ->assertForbidden();

    grantKitchen(['cancel']);

    Livewire::test(View::class, ['table_id' => $production->id])
        ->call('cancel')
        ->assertSee('Cancelled');

    expect(kitchenStock($this->inventory))->toBe(10.0);
});

it('renders the list, entry, view and print pages', function (): void {
    grantKitchen(['view', 'create', 'edit', 'print', 'cancel', 'delete']);
    $production = (new CreateAction())->execute(kitchenPayload('completed', [
        ['inventory_id' => $this->inventory->id, 'quantity' => 3, 'remarks' => 'Extra spicy'],
    ]), $this->world->user->id)['data'];

    $url = fn (string $name, array $parameters = []): string => $this->world->url(route($name, $parameters, false));

    $this->get($url('kitchen-production::index'))->assertSuccessful()->assertSee('Kitchen Production');
    $this->get($url('kitchen-production::create'))->assertSuccessful()->assertSee('kitchen-production-app');
    $this->get($url('kitchen-production::view', ['id' => $production->id]))->assertSuccessful()->assertSee($production->reference)->assertSee('Extra spicy');
    $this->get($url('kitchen-production::print', ['id' => $production->id]))->assertSuccessful()->assertSee('Morning batch');
});

it('blocks the pages without the kitchen production permissions', function (): void {
    $this->get(route('kitchen-production::index'))->assertForbidden();
    $this->get(route('kitchen-production::create'))->assertForbidden();
});
