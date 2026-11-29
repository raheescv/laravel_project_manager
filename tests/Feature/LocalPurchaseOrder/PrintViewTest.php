<?php

use App\Enums\LocalPurchaseOrder\LocalPurchaseOrderStatus;
use App\Models\Branch;
use App\Models\LocalPurchaseOrder;
use App\Models\LocalPurchaseOrderItem;
use App\Models\Product;

function renderLpoPrint(?string $description, string $companyAddress = '', ?Branch $branch = null): Illuminate\Testing\TestView
{
    $product = new Product(['name' => 'Steel Pipe', 'description' => $description]);

    $item = new LocalPurchaseOrderItem(['quantity' => 2, 'rate' => 10]);
    $item->setRelation('product', $product);

    $order = new LocalPurchaseOrder(['status' => LocalPurchaseOrderStatus::PENDING]);
    $order->id = 1;
    $order->setRelation('items', collect([$item]));
    $order->setRelation('branch', $branch);

    return test()->view('local-purchase-order.print', [
        'order' => $order,
        'companyLogo' => null,
        'companyName' => 'Acme',
        'companyAddress' => $companyAddress,
        'companyPhone' => '',
    ]);
}

it('prints the product description under the item name', function (): void {
    renderLpoPrint('2 inch galvanised, 6m length')
        ->assertSeeInOrder(['Steel Pipe', '2 inch galvanised, 6m length'])
        ->assertSee('class="item-desc"', false);
});

it('omits the description line when the product has none', function (): void {
    renderLpoPrint(null)
        ->assertSee('Steel Pipe')
        ->assertDontSee('class="item-desc"', false);
});

it('shows the company address as the deliver-to location when the branch has none', function (): void {
    renderLpoPrint(null, 'Building 195, Street 995, Zone 56 Abu Hamour', new Branch(['name' => 'BAS']))
        ->assertSeeInOrder(['Deliver To', 'Location', 'Building 195, Street 995, Zone 56 Abu Hamour']);
});

it('prefers the branch location over the company address for deliver-to', function (): void {
    renderLpoPrint(null, 'Head Office Address', new Branch(['name' => 'BAS', 'location' => 'Warehouse 7, Industrial Area']))
        ->assertSeeInOrder(['Deliver To', 'Location', 'Warehouse 7, Industrial Area']);
});
