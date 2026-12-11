<?php

use App\Actions\Sale\CreateAction as SaleCreateAction;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * Reports ▸ Breakdown ▸ Wallet on the mobile app: every active student's card
 * for the period, as the web Student Wallet report has it, with the paid
 * pre-orders served after the period — and the same report as Excel.
 *
 * @see App\Actions\V1\Report\WalletAction
 */
beforeEach(function (): void {
    // Thursday 10 December 2026; the report runs for today.
    $this->travelTo(Carbon::parse('2026-12-10 06:00:00'));

    $this->world = PosWorld::create(stock: 100, price: 15);
    StudentWorld::enableSchool($this->world);
    StudentWorld::enablePreOrders($this->world, [(int) $this->world->product->main_category_id], ['school_days' => [1, 2, 3, 4, 5, 6, 7]]);

    foreach (['report.sale item', 'report.student wallet'] as $name) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }

    $this->sara = StudentWorld::enrol($this->world, ['admission_no' => '0121', 'grade' => '12', 'section' => 'A']);
    $this->omar = StudentWorld::enrol($this->world, ['name' => 'Omar Ali', 'card_uid' => null, 'guardians' => []]);

    StudentWorld::topUp($this->world, $this->sara, 53);
    $spend = (new SaleCreateAction())->execute(StudentWorld::salePayload($this->world, $this->sara->id, 15, card: 15), $this->world->user->id);
    expect($spend['success'])->toBeTrue($spend['message']);

    // A parent orders one 15 meal for Friday 11 and one for Saturday 12 December: 30 in all.
    $guardianToken = StudentWorld::parentToken($this->sara->guardians->first());
    foreach (['2026-12-11' => 1, '2026-12-12' => 1] as $date => $quantity) {
        app('auth')->forgetGuards();
        $this->withToken($guardianToken)->putJson(
            $this->world->url("/api/v1/parent/students/{$this->sara->id}/pre-orders/days/{$date}"),
            ['items' => [['product_id' => $this->world->product->id, 'quantity' => $quantity]]],
        )->assertOk();
    }
    app('auth')->forgetGuards();
    $this->withoutToken();

    $this->report = fn (array $query = []) => $this->getJson($this->world->url('/api/v1/admin/reports?'.http_build_query(
        $query + ['type' => 'wallet', 'startDate' => '2026-12-10', 'endDate' => '2026-12-10', 'sort' => 'name', 'direction' => 'asc']
    )));
});

it('lists each student with the period movement, the pre-orders placed after it and the closing balance', function (): void {
    Sanctum::actingAs($this->world->user);

    $data = ($this->report)()->assertSuccessful()->json('data');

    expect(array_column($data['rows'], 'student_name'))->toBe(['Omar Ali', 'Sara Ahmed'])
        ->and($data['rows'][1])->toMatchArray([
            'id' => (string) $this->sara->id,
            'admission_no' => '0121',
            'grade' => '12',
            'section' => 'A',
            'status' => 'active',
            'opening' => 0.0,
            'added' => 53.0,
            'spent' => 15.0,
            'order_placed_till' => '2026-12-12',
            'order_placed_amount' => 30.0,
            'closing' => 8.0,
        ])
        ->and($data['rows'][0]['order_placed_till'])->toBeNull()
        ->and($data['summary'])->toMatchArray([
            'students' => 2,
            'total_added' => 53,
            'total_spent' => 15,
            'total_order_placed' => 30,
            'total_amount' => 8,
        ])
        ->and($data['pagination']['total'])->toBe(2);

    // Sorted by closing balance, highest first.
    $byBalance = ($this->report)(['sort' => 'amount', 'direction' => 'desc'])->json('data.rows');
    expect(array_column($byBalance, 'student_name'))->toBe(['Sara Ahmed', 'Omar Ali']);
});

it('counts a pre-order served inside the period as spent, not as placed', function (): void {
    Sanctum::actingAs($this->world->user);

    $row = collect(($this->report)(['endDate' => '2026-12-11'])->json('data.rows'))->firstWhere('student_name', 'Sara Ahmed');

    expect($row)->toMatchArray([
        'spent' => 30.0,
        'order_placed_till' => '2026-12-12',
        'order_placed_amount' => 15.0,
        'closing' => 8.0,
    ])->and(Sale::where('source', 'pre_order')->count())->toBe(2);
});

it('is refused without the wallet report permission', function (): void {
    $cashier = User::factory()->create([
        'tenant_id' => $this->world->tenant->id,
        'default_branch_id' => $this->world->branch->id,
        'type' => 'employee',
        'is_admin' => 0,
    ]);
    $cashier->givePermissionTo(Permission::firstOrCreate(['name' => 'report.sale item', 'guard_name' => 'web']));
    Sanctum::actingAs($cashier);

    ($this->report)()->assertForbidden();
    $this->get($this->world->url('/api/v1/admin/reports/wallet/excel'))->assertForbidden();
});

it('downloads the report as the school\'s Excel sheet', function (): void {
    Sanctum::actingAs($this->world->user);

    $response = $this->get($this->world->url('/api/v1/admin/reports/wallet/excel?startDate=2026-12-10&endDate=2026-12-10'))
        ->assertOk()
        ->assertDownload('student-wallet_2026-12-10_2026-12-10.xlsx');

    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->rangeToArray('A1:M1')[0])->toBe(['Admission No', 'Student', 'Grade', 'Section', 'Status', 'Card', 'Card Status', 'Opening', 'Added', 'Spent', 'Order Placed Till', 'Order Placed Amount', 'Closing Balance'])
        ->and($sheet->getCell('A3')->getValue())->toBe('0121')
        ->and($sheet->getCell('B3')->getValue())->toBe('Sara Ahmed')
        ->and($sheet->getCell('K3')->getFormattedValue())->toBe('12-Dec-2026')
        ->and((float) $sheet->getCell('L3')->getValue())->toBe(30.0)
        ->and((float) $sheet->getCell('M3')->getValue())->toBe(8.0)
        ->and($sheet->getCell('A4')->getValue())->toBe('Total')
        ->and((float) $sheet->getCell('M4')->getCalculatedValue())->toBe(8.0);
});
