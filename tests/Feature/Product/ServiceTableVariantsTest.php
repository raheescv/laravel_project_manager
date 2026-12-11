<?php

use App\Livewire\Service\Table;
use App\Models\Product;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * The service list's Grouped / Every variant toggle: grouped shows one row per
 * family (a variant leads to its head) and expands to its variants; flat lists each.
 */
beforeEach(function (): void {
    Queue::fake();
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->haircut = $this->world->product;
    $this->haircut->update(['type' => 'service', 'name' => 'Haircut', 'size' => 'Short']);
    $this->long = Product::factory()->variantOf($this->haircut, 'Long')->create();
    $this->massage = Product::factory()->create(['unit_id' => $this->haircut->unit_id, 'type' => 'service', 'name' => 'Massage']);
});

function serviceListIds(array $state): array
{
    $table = Livewire::test(Table::class);
    foreach ($state as $key => $value) {
        $table->set($key, $value);
    }

    return $table->viewData('data')->pluck('id')->sort()->values()->all();
}

it('lists one row per family when grouped and every variant when flat', function (): void {
    expect(serviceListIds([]))->toBe([$this->haircut->id, $this->massage->id])
        ->and(serviceListIds(['groupVariants' => false]))->toBe([$this->haircut->id, $this->long->id, $this->massage->id]);
});

it('finds the family through a variant when grouped and the variant itself when flat', function (): void {
    expect(serviceListIds(['search' => 'Long']))->toBe([$this->haircut->id])
        ->and(serviceListIds(['groupVariants' => false, 'search' => 'Long']))->toBe([$this->long->id]);
});

it('shows the toggle and expands a family to its variants', function (): void {
    Livewire::test(Table::class)
        ->assertSee('Every variant')
        ->assertSee('2 variants')
        ->assertDontSee('Original')
        ->call('toggleFamily', $this->haircut->id)
        ->assertSee('Original')
        ->assertSee('Long')
        ->call('toggleFamily', $this->haircut->id)
        ->assertDontSee('Original');
});

it('shows the family variant values in the Variants column', function (): void {
    Livewire::test(Table::class)
        ->assertViewHas('hasVariantData', true)
        ->assertViewHas('rowVariants', fn (array $rows) => $rows[$this->haircut->id]['sizes'] === ['Short', 'Long']
            && $rows[$this->massage->id]['sizes'] === [])
        ->set('groupVariants', false)
        ->assertViewHas('rowVariants', fn (array $rows) => $rows[$this->haircut->id]['sizes'] === ['Short']
            && $rows[$this->long->id]['sizes'] === ['Long']);
});

it('hides the Variants column when no listed service has variant values', function (): void {
    $this->long->delete();
    $this->haircut->update(['size' => null]);

    Livewire::test(Table::class)
        ->assertViewHas('hasVariantData', false)
        ->assertDontSeeHtml('class="svc-variants"');
});
