<?php

use App\Helpers\Facades\MoqSolutionsHelper;
use App\Livewire\Report\MoqDayCloseSyncReport;
use App\Models\ApiLog;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\UserHasBranch;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * /report/moq_day_close_sync — the "Moq DayClose Sync" api_logs rows as a
 * table, read out of the payload the helper logs.
 */
beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 12:00:00');
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);

    $this->log = function (string $date, int $revenue, string $outlet = 'Shop Main Branch', array $attributes = []): ApiLog {
        $log = ApiLog::create([
            'tenant_id' => $this->world->tenant->id,
            'endpoint' => 'https://moq.test/live/postsales',
            'method' => 'POST',
            'service_name' => 'Moq DayClose Sync',
            'request' => json_encode(['Revenue' => $revenue, 'Date' => $date, 'Outlet' => $outlet]),
            'response' => json_encode(['status' => 'Posted']),
            'status' => 'success',
            'user_name' => 'Cashier One',
            ...$attributes,
        ]);

        return $log;
    };
    $this->ids = fn ($component): array => $component->viewData('data')->pluck('id')->all();
});

it('lists a sync logged by the real helper', function (): void {
    config(['moq.endpoint' => 'https://moq.test/live/postsales', 'moq.username' => 'u', 'moq.password' => 'p', 'moq.token' => 't']);
    Http::fake(['moq.test/*' => Http::response(['status' => 'Posted'], 200)]);
    MoqSolutionsHelper::syncDayCloseAmount(['Date' => '2026-11-19', 'Revenue' => 4321, 'Outlet' => 'Shop Main Branch']);

    $row = Livewire::test(MoqDayCloseSyncReport::class)
        ->assertOk()
        ->assertSee('4,321')
        ->assertSee('Shop Main Branch')
        ->viewData('data')->first();

    expect($row->business_date)->toBe('2026-11-19')
        ->and((int) $row->revenue)->toBe(4321)
        ->and($row->moq_status)->toBe('Posted');
});

it('filters on the business date, not on when the sync ran', function (): void {
    $october = ($this->log)('2026-10-31', 100);
    $november = ($this->log)('2026-11-01', 200);

    $component = Livewire::test(MoqDayCloseSyncReport::class);
    expect(($this->ids)($component))->toBe([$november->id]);

    $component->set('from_date', '2026-10-01')->set('to_date', '2026-10-31');
    expect(($this->ids)($component))->toBe([$october->id]);
});

it('totals only posted syncs and keeps the split when the status is filtered', function (): void {
    ($this->log)('2026-11-01', 1000);
    ($this->log)('2026-11-02', 500);
    $failed = ($this->log)('2026-11-03', 900, attributes: ['status' => 'failed', 'response' => null, 'description' => 'SSL connection timeout']);

    $component = Livewire::test(MoqDayCloseSyncReport::class)
        ->set('status', 'failed')
        ->assertSee('SSL connection timeout')
        ->assertSee('1,500')
        ->assertSee('2 posted')
        ->assertSee('1 failed');

    expect(($this->ids)($component))->toBe([$failed->id]);
});

it('matches branches on the outlet ending, whatever the app name was', function (): void {
    $west = Branch::create(['tenant_id' => $this->world->tenant->id, 'name' => 'West Main Branch', 'code' => 'WM']);
    $old = ($this->log)('2026-11-01', 1, 'OLD NAME Main Branch');
    $new = ($this->log)('2026-11-02', 2, 'New Main Branch');
    $other = ($this->log)('2026-11-03', 3, 'New West Main Branch');

    $component = Livewire::test(MoqDayCloseSyncReport::class)->set('branch_id', $this->world->branch->id);
    expect(($this->ids)($component))->toBe([$new->id, $old->id]);

    $component->set('branch_id', $west->id);
    expect(($this->ids)($component))->toBe([$other->id]);
});

it('limits a user to the outlets of their assigned branches', function (): void {
    Branch::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Other', 'code' => 'OT']);
    $mine = ($this->log)('2026-11-01', 1);
    ($this->log)('2026-11-02', 2, 'Shop Other');
    ($this->log)('2026-11-03', 3, 'Shop Deleted Branch');
    UserHasBranch::create(['tenant_id' => $this->world->tenant->id, 'user_id' => $this->world->user->id, 'branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user->fresh());

    expect(($this->ids)(Livewire::test(MoqDayCloseSyncReport::class)))->toBe([$mine->id]);
});

it('leaves out other services, other tenants and unreadable dates', function (): void {
    $mine = ($this->log)('2026-11-01', 1);
    ($this->log)('2026-11-01', 1, attributes: ['service_name' => 'Moq Test Connection']);
    ($this->log)('2026-11-01', 1, attributes: ['request' => null]);
    $foreign = ($this->log)('2026-11-01', 1);
    ApiLog::query()->whereKey($foreign->id)->update(['tenant_id' => Tenant::factory()->create()->id]);

    expect(($this->ids)(Livewire::test(MoqDayCloseSyncReport::class)))->toBe([$mine->id]);
});

it('sorts by revenue as a number and ignores unknown sort fields', function (): void {
    $small = ($this->log)('2026-11-01', 900);
    $large = ($this->log)('2026-11-02', 10000);

    $component = Livewire::test(MoqDayCloseSyncReport::class)
        ->call('sortBy', 'revenue')
        ->call('sortBy', 'token')
        ->assertSet('sortField', 'revenue');

    expect(($this->ids)($component))->toBe([$large->id, $small->id]);
});

it('opens the page only with the report permission', function (): void {
    $url = $this->world->url(route('report::moq_day_close_sync', absolute: false));

    $this->get($url)->assertForbidden();

    $this->world->user->givePermissionTo(Permission::findOrCreate('report.moq day close sync', 'web'));

    $this->get($url)->assertOk()->assertSee('MOQ Day Close Sync Report');
});
