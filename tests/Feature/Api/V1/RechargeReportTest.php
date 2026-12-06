<?php

use App\Actions\Student\PostTopupJournalAction;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * Reports ▸ Breakdown ▸ Recharges on the mobile app: student card top-ups and
 * refunds from the ledger. The recharge report permission reads everyone's;
 * a cashier with only the top-up permissions reads the ones they recorded.
 *
 * @see App\Actions\V1\Report\RechargeAction
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    StudentWorld::enableSchool($this->world);

    $this->cashier = User::factory()->create([
        'tenant_id' => $this->world->tenant->id,
        'default_branch_id' => $this->world->branch->id,
        'type' => 'employee',
        'is_admin' => 0,
    ]);

    $grant = function (User $user, string ...$names): void {
        foreach ($names as $name) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
    };
    $grant($this->world->user, 'report.sale item', 'report.student recharge');
    $grant($this->cashier, 'report.sale item', 'student topup.create');

    $this->sara = StudentWorld::enrol($this->world);
    $this->omar = StudentWorld::enrol($this->world, ['name' => 'Omar Ali', 'card_uid' => null, 'guardians' => []]);

    $post = function (int $studentId, float $amount, int $userId, bool $refund = false): void {
        $response = (new PostTopupJournalAction())->execute($studentId, $amount, $this->world->cashAccountId, [
            'branch_id' => $this->world->branch->id,
            'model' => 'StudentManualEntry',
            'model_id' => 1,
        ], $userId, $refund);
        expect($response['success'])->toBeTrue($response['message']);
    };

    // Admin: Sara +100, Sara −20. Cashier: Omar +40.
    $post($this->sara->id, 100, $this->world->user->id);
    $post($this->sara->id, 20, $this->world->user->id, refund: true);
    $post($this->omar->id, 40, $this->cashier->id);

    $this->report = fn (array $query = []) => $this->getJson(
        $this->world->url('/api/v1/admin/reports?'.http_build_query(['type' => 'recharges'] + $query))
    );
});

it('shows the full recharge history with the recharge report permission', function (): void {
    Sanctum::actingAs($this->world->user);

    $data = ($this->report)()->assertSuccessful()->json('data');

    expect($data['rows'])->toHaveCount(3)
        ->and(array_column($data['rows'], 'amount'))->toEqual([40.0, -20.0, 100.0])
        ->and($data['rows'][0])->toMatchArray([
            'student_id' => (string) $this->omar->id,
            'student_name' => 'Omar Ali',
            'type' => 'topup',
            'channel' => 'Office',
            'method' => 'Cash',
            'recorded_by' => $this->cashier->name,
        ])
        ->and($data['rows'][1]['type'])->toBe('refund')
        ->and($data['summary'])->toMatchArray([
            'rows' => 3,
            'students' => 2,
            'total_topups' => 140,
            'total_refunds' => 20,
            'total_amount' => 120,
            'scope' => 'all',
        ]);
});

it('shows a cashier without the report permission only the recharges they recorded', function (): void {
    Sanctum::actingAs($this->cashier);

    $data = ($this->report)()->assertSuccessful()->json('data');

    expect($data['rows'])->toHaveCount(1)
        ->and($data['rows'][0]['student_name'])->toBe('Omar Ali')
        ->and($data['summary'])->toMatchArray(['rows' => 1, 'total_amount' => 40, 'scope' => 'mine']);
});

it('is forbidden without any recharge or top-up permission', function (): void {
    $this->cashier->revokePermissionTo('student topup.create');
    Sanctum::actingAs($this->cashier->fresh());

    ($this->report)()->assertForbidden();
});

it('ranks by amount or student name and pages with full-set totals', function (): void {
    Sanctum::actingAs($this->world->user);

    $byAmount = ($this->report)(['sort' => 'amount'])->assertSuccessful()->json('data.rows');
    expect(array_column($byAmount, 'amount'))->toEqual([100.0, 40.0, -20.0]);

    $byName = ($this->report)(['sort' => 'name', 'direction' => 'asc'])->assertSuccessful()->json('data.rows');
    expect($byName[0]['student_name'])->toBe('Omar Ali');

    $page = ($this->report)(['per_page' => 2, 'page' => 2])->assertSuccessful()->json('data');
    expect($page['rows'])->toHaveCount(1)
        ->and($page['pagination'])->toMatchArray(['current_page' => 2, 'last_page' => 2, 'total' => 3])
        ->and($page['summary']['total_amount'])->toEqual(120.0);
});

it('drops recharges outside the date range', function (): void {
    Sanctum::actingAs($this->world->user);

    $data = ($this->report)([
        'startDate' => now()->subDays(7)->toDateString(),
        'endDate' => now()->subDay()->toDateString(),
    ])->assertSuccessful()->json('data');

    expect($data['rows'])->toBe([])
        ->and($data['summary']['total_amount'])->toEqual(0.0);
});
