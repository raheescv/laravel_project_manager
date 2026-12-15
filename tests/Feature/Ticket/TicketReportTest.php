<?php

use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketComment;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\PosWorld;

beforeEach(function (): void {
    $this->world = PosWorld::create();

    foreach (config('permissions.ticket') as $action) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => "ticket.{$action}", 'guard_name' => 'web']));
    }

    $this->actingAs($this->world->user);
    $this->api = fn (string $path = ''): string => $this->world->url('/ticket/api'.$path);
    $this->ticket = fn (array $state = []): Ticket => Ticket::factory()->create(['created_by' => $this->world->user->id, 'updated_by' => $this->world->user->id] + $state);
});

it('takes closed tickets off the board and only counts them there', function (): void {
    ($this->ticket)(['status' => 'open', 'group' => 'Sales']);
    ($this->ticket)(['status' => 'closed', 'group' => 'Sales']);
    ($this->ticket)(['status' => 'closed', 'group' => 'Accounts']);

    $board = $this->getJson(($this->api)('/board'))->assertOk()->json('data');
    expect($board['columns'])->not->toHaveKey('closed')
        ->and($board['closed_total'])->toBe(2)
        ->and(collect($board['groups'])->pluck('count', 'name')->all())->toBe(['Sales' => 1]);

    $this->getJson(($this->api)('/board?group=Sales&status=open'))->assertJsonPath('data.closed_total', 1);
});

it('lists closed tickets in the report with their details', function (): void {
    ($this->ticket)(['title' => 'Still open', 'status' => 'open']);
    $closed = ($this->ticket)(['title' => 'Unit type issue', 'status' => 'closed', 'group' => 'Maintenance', 'priority' => 'high']);
    TicketComment::create(['ticket_id' => $closed->id, 'comment' => 'Done', 'created_by' => $this->world->user->id, 'updated_by' => $this->world->user->id]);

    $report = $this->getJson(($this->api)('/report?status=closed'))->assertOk()->json('data');
    expect($report['total'])->toBe(1)
        ->and($report['rows'][0])->toMatchArray([
            'id' => $closed->id, 'title' => 'Unit type issue', 'status' => 'closed', 'group' => 'Maintenance', 'priority' => 'high',
            'comments_count' => 1, 'attachments_count' => 0, 'creator' => $this->world->user->name,
        ]);

    $this->getJson(($this->api)('/report'))->assertJsonPath('data.total', 2);
});

it('sorts and pages the report, ignoring unknown sort columns and page sizes', function (): void {
    foreach (['low', 'urgent', null, 'medium'] as $priority) {
        ($this->ticket)(['title' => $priority ?? 'none', 'priority' => $priority, 'status' => 'closed']);
    }
    $titles = fn (string $query): array => collect($this->getJson(($this->api)('/report?'.$query))->assertOk()->json('data.rows'))->pluck('title')->all();

    expect($titles('sort=priority&direction=desc'))->toBe(['urgent', 'medium', 'low', 'none'])
        ->and($titles('sort=id&direction=asc'))->toBe(['low', 'urgent', 'none', 'medium'])
        ->and($titles('sort=password&direction=sideways&per_page=1'))->toHaveCount(4);

    Ticket::factory()->count(22)->create(['status' => 'closed']);
    $this->getJson(($this->api)('/report?page=2'))->assertJsonPath('data.last_page', 2)->assertJsonPath('data.page', 2)->assertJsonCount(1, 'data.rows');
});

it('keeps another tenant\'s tickets out of the report', function (): void {
    ($this->ticket)(['status' => 'closed']);
    $foreign = ($this->ticket)(['status' => 'closed']);
    Ticket::query()->whereKey($foreign->id)->toBase()->update(['tenant_id' => Tenant::factory()->create()->id]);

    $this->getJson(($this->api)('/report'))->assertJsonPath('data.total', 1);
});

it('serves the report page to users who can view tickets', function (): void {
    $this->withoutVite();
    $this->get($this->world->url('/ticket/report'))->assertOk()->assertSee('data-view="report"', false);

    $this->world->user->revokePermissionTo('ticket.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->get($this->world->url('/ticket/report'))->assertForbidden();
    $this->getJson(($this->api)('/report'))->assertForbidden();
});
