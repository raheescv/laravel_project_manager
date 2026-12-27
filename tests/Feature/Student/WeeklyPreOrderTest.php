<?php

use App\Actions\Student\GetBalanceAction;
use App\Models\CanteenMenu;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StudentPreOrder;
use App\Models\StudentPreOrderCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * The weekly pre-order keeps its own meals for each school day, and the parent can
 * pay the coming week at once (from the card here; QPayTopupTest covers the bank
 * card). A paid day goes back on the card when it changes before its orders close.
 */
beforeEach(function (): void {
    // Sunday 20 September 2026, 06:00: today's orders close at 07:30. The week to pay is Sun 20 – Sat 26.
    $this->travelTo(Carbon::parse('2026-09-20 06:00:00'));

    $this->world = PosWorld::create(stock: 100, price: 5);
    StudentWorld::enableSchool($this->world);
    $this->student = StudentWorld::enrol($this->world);
    $this->token = StudentWorld::parentToken($this->student->guardians->first());
    StudentWorld::enablePreOrders($this->world, [(int) $this->world->product->main_category_id]);

    $this->rice = $this->world->product;
    $this->pasta = weeklyMeal($this->world, 'Pasta Box', 8);
});

/** One more meal on the pre-order menu, stocked at the branch. */
function weeklyMeal(PosWorld $world, string $name, float $price): Product
{
    $product = Product::create([
        'tenant_id' => $world->tenant->id, 'type' => 'product', 'name' => $name, 'code' => 'P'.Str::upper(Str::random(6)),
        'unit_id' => $world->product->unit_id, 'department_id' => $world->product->department_id,
        'main_category_id' => $world->product->main_category_id, 'mrp' => $price, 'tax' => 0,
        'created_by' => $world->user->id, 'updated_by' => $world->user->id,
    ]);
    DB::table('inventories')->insert([
        'tenant_id' => $world->tenant->id, 'branch_id' => $world->branch->id, 'product_id' => $product->id,
        'quantity' => 100, 'batch' => (string) Str::uuid(), 'cost' => 1, 'barcode_prefix' => '', 'barcode_number' => (string) random_int(10000000, 99999999),
        'created_by' => $world->user->id, 'updated_by' => $world->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $product;
}

function weeklyJson($test, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return $test->withToken($test->token)->json($method, $test->world->url("/api/v1/parent/students/{$test->student->id}/pre-orders/".ltrim($path, '/')), $data);
}

/** Sunday: rice ×1 (5) · Monday: pasta ×2 (16) · Wednesday: rice + pasta (13) — 34 a week. */
function weeklyPlan($test, array $overrides = []): array
{
    return array_replace([
        7 => [['product_id' => $test->rice->id, 'quantity' => 1]],
        1 => [['product_id' => $test->pasta->id, 'quantity' => 2]],
        2 => [],
        3 => [['product_id' => $test->rice->id, 'quantity' => 1], ['product_id' => $test->pasta->id, 'quantity' => 1]],
    ], $overrides);
}

function saveWeekly($test, array $plan, ?string $pay = null)
{
    return weeklyJson($test, 'PUT', 'weekly', array_filter([
        'plan' => collect($plan)->map(fn (array $items, int $weekday) => ['weekday' => $weekday, 'items' => $items])->values()->all(),
        'pay' => $pay,
    ]));
}

function weeklyBalance($test): float
{
    return (new GetBalanceAction())->execute($test->student->id);
}

it('keeps its own meals for each school day', function (): void {
    $response = saveWeekly($this, weeklyPlan($this))->assertOk()->assertJsonPath('message', 'Weekly order saved');

    $plan = collect($response->json('data.weekly.plan'))->keyBy('weekday');
    $days = collect($response->json('data.days'))->keyBy('date');

    expect($response->json('data.weekly.weekdays'))->toBe([1, 3, 7])
        ->and($plan[1]['items'][0]['product_id'])->toBe($this->pasta->id)
        ->and($plan[1]['total'])->toEqual(16)
        ->and($plan[2]['items'])->toBe([])
        ->and($plan[3]['items_count'])->toBe(2)
        ->and($days['2026-09-21']['source'])->toBe('weekly')
        ->and($days['2026-09-21']['order']['items'])->toHaveCount(1)
        ->and($days['2026-09-21']['order']['total'])->toEqual(16)
        ->and($days['2026-09-22']['source'])->toBeNull()
        ->and($days['2026-09-23']['order']['total'])->toEqual(13)
        ->and($response->json('data.weekly.week.from'))->toBe('2026-09-20')
        ->and(collect($response->json('data.weekly.week.days'))->pluck('date')->all())->toBe(['2026-09-20', '2026-09-21', '2026-09-23'])
        ->and($response->json('data.weekly.week.due'))->toEqual(34);

    // Saved again with a different Monday: only Monday's lines move.
    saveWeekly($this, weeklyPlan($this, [1 => [['product_id' => $this->rice->id, 'quantity' => 3]]]))->assertOk();
    $weekly = StudentPreOrder::sole();
    expect($weekly->itemsForWeekday(1)->pluck('quantity', 'product_id')->all())->toBe([$this->rice->id => 3])
        ->and($weekly->itemsForWeekday(3))->toHaveCount(2);
});

it('refuses a meal on a day it is not served, a closed day and a week without meals', function (): void {
    CanteenMenu::create(['product_id' => $this->pasta->id, 'courses' => [['name' => 'Main', 'note' => null, 'dishes' => ['1' => ['name' => 'Kofta', 'description' => '']]]]]);

    saveWeekly($this, weeklyPlan($this, [3 => [['product_id' => $this->pasta->id, 'quantity' => 1]]]))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Pasta Box is not served on Wednesdays.');
    saveWeekly($this, [5 => [['product_id' => $this->rice->id, 'quantity' => 1]]])
        ->assertStatus(422)
        ->assertJsonPath('message', 'The canteen is closed on Fridays.');
    saveWeekly($this, [7 => [], 1 => []])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Add a meal to at least one day of the weekly order.');

    expect(StudentPreOrder::count())->toBe(0);
});

it('still takes one list of meals for the chosen days from an older portal', function (): void {
    weeklyJson($this, 'PUT', 'weekly', ['weekdays' => [7, 2], 'items' => [['product_id' => $this->rice->id, 'quantity' => 2]]])->assertOk();

    $weekly = StudentPreOrder::sole();
    expect($weekly->weekdays)->toBe([2, 7])
        ->and($weekly->itemsForWeekday(7)->sole()->quantity)->toBe(2)
        ->and($weekly->itemsForWeekday(2)->sole()->quantity)->toBe(2)
        ->and($weekly->itemsForWeekday(1))->toBeEmpty();
});

it('pays the coming week from the card, one sale per day, and the day close does not charge it again', function (): void {
    StudentWorld::topUp($this->world, $this->student, 100);

    $response = saveWeekly($this, weeklyPlan($this), 'card')->assertOk()->assertJsonPath('message', 'Weekly order saved and this week is paid');

    $sales = Sale::orderBy('date')->get();
    expect($sales->map(fn (Sale $sale) => Carbon::parse($sale->date)->toDateString())->all())->toBe(['2026-09-20', '2026-09-21', '2026-09-23'])
        ->and($sales->pluck('grand_total')->map(fn ($total) => (float) $total)->all())->toBe([5.0, 16.0, 13.0])
        ->and($sales->every(fn (Sale $sale) => $sale->status === 'completed' && $sale->source === 'pre_order'))->toBeTrue()
        ->and(weeklyBalance($this))->toBe(66.0)
        ->and($response->json('data.weekly.week.paid'))->toEqual(34)
        ->and($response->json('data.weekly.week.due'))->toEqual(0)
        ->and(collect($response->json('data.days'))->firstWhere('date', '2026-09-21')['paid'])->toBeTrue();

    $this->travelTo(Carbon::parse('2026-09-20 07:30:30'));
    $this->artisan('student:pre-order-close')->assertSuccessful();

    expect(Sale::count())->toBe(3)->and(weeklyBalance($this))->toBe(66.0);
});

it('saves nothing when the card cannot cover the week', function (): void {
    StudentWorld::topUp($this->world, $this->student, 20);

    saveWeekly($this, weeklyPlan($this), 'card')
        ->assertStatus(422)
        ->assertJsonPath('message', "There isn't enough on {$this->student->name}'s card for this week (34.00). Please top up, or pay by bank card.");

    expect(StudentPreOrder::count())->toBe(0)
        ->and(Sale::count())->toBe(0)
        ->and(weeklyBalance($this))->toBe(20.0);
});

it('gives back a paid day whose meals change and takes the new meals, leaving the other days paid', function (): void {
    StudentWorld::topUp($this->world, $this->student, 100);
    saveWeekly($this, weeklyPlan($this), 'card')->assertOk();
    $sunday = StudentPreOrderCollection::whereDate('date', '2026-09-20')->sole()->sale_id;
    $monday = StudentPreOrderCollection::whereDate('date', '2026-09-21')->sole()->sale_id;

    saveWeekly($this, weeklyPlan($this, [1 => [['product_id' => $this->rice->id, 'quantity' => 1]]]), 'card')->assertOk();

    expect(Sale::find($monday)->status)->toBe('cancelled')
        ->and((float) StudentPreOrderCollection::whereDate('date', '2026-09-21')->sole()->sale->grand_total)->toBe(5.0)
        ->and(StudentPreOrderCollection::whereDate('date', '2026-09-20')->sole()->sale_id)->toBe($sunday)
        ->and(weeklyBalance($this))->toBe(77.0);

    // Saved without paying: a changed paid day goes back on the card and waits for its cut-off.
    saveWeekly($this, weeklyPlan($this, [1 => [['product_id' => $this->rice->id, 'quantity' => 1]], 3 => [['product_id' => $this->rice->id, 'quantity' => 2]]]))->assertOk();

    expect(StudentPreOrderCollection::whereDate('date', '2026-09-23')->exists())->toBeFalse()
        ->and(StudentPreOrderCollection::whereDate('date', '2026-09-21')->exists())->toBeTrue()
        ->and(weeklyBalance($this))->toBe(90.0);
});

it('gives back a paid weekly day that a skip or a day order takes over', function (): void {
    StudentWorld::topUp($this->world, $this->student, 100);
    saveWeekly($this, weeklyPlan($this), 'card')->assertOk();
    $wednesday = StudentPreOrderCollection::whereDate('date', '2026-09-23')->sole()->sale_id;

    weeklyJson($this, 'POST', 'days/2026-09-21/skip')->assertOk();
    expect(StudentPreOrderCollection::whereDate('date', '2026-09-21')->exists())->toBeFalse()
        ->and(weeklyBalance($this))->toBe(82.0);

    weeklyJson($this, 'PUT', 'days/2026-09-23', ['items' => [['product_id' => $this->rice->id, 'quantity' => 2]]])->assertOk();
    $day = StudentPreOrder::where('type', 'day')->whereDate('date', '2026-09-23')->sole();

    expect(Sale::find($wednesday)->status)->toBe('cancelled')
        ->and(StudentPreOrderCollection::whereDate('date', '2026-09-23')->sole()->student_pre_order_id)->toBe($day->id)
        ->and(weeklyBalance($this))->toBe(85.0);
});

it('gives back the paid days still open when the weekly order is paused, and keeps the closed ones', function (): void {
    StudentWorld::topUp($this->world, $this->student, 100);
    saveWeekly($this, weeklyPlan($this), 'card')->assertOk();

    // Sunday's orders have closed; Monday and Wednesday are still open.
    $this->travelTo(Carbon::parse('2026-09-20 09:00:00'));
    weeklyJson($this, 'POST', 'weekly/pause')->assertOk()->assertJsonPath('message', 'Weekly order paused. The paid days went back on the card.');

    expect(StudentPreOrderCollection::pluck('date')->map(fn ($date) => $date->toDateString())->all())->toBe(['2026-09-20'])
        ->and(weeklyBalance($this))->toBe(95.0);
});

it('leaves a week with no open day out of the schedule', function (): void {
    saveWeekly($this, weeklyPlan($this))->assertOk();
    weeklyJson($this, 'POST', 'weekly/pause')->assertOk();

    $response = weeklyJson($this, 'GET', '')->assertOk();
    expect($response->json('data.weekly.week.days'))->toBe([])
        ->and($response->json('data.weekly.week.due'))->toEqual(0);
});
