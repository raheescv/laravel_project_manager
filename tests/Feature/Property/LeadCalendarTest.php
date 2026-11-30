<?php

use App\Http\Controllers\Property\PropertyLeadController;
use App\Livewire\Property\PropertyLead\Calendar;
use App\Models\PropertyLead;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * "Today's Tasks" and the calendar must agree: a meeting saved with a date but
 * no time has a NULL meeting_datetime and used to vanish from the calendar.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);

    $this->makeLead = fn (string $name, string $status, ?string $date, ?string $time = null) => PropertyLead::create([
        'tenant_id' => $this->world->tenant->id,
        'branch_id' => $this->world->branch->id,
        'name' => $name,
        'type' => 'Sales',
        'source' => 'Walk-In',
        'status' => $status,
        'meeting_date' => $date,
        'meeting_time' => $time,
    ]);
});

function calendarEvents(array $query = []): array
{
    return (new PropertyLeadController())->calendarData(Request::create('/', 'GET', $query))->getData(true);
}

it('shows a meeting without a time as an all-day event', function (): void {
    $today = now()->toDateString();
    ($this->makeLead)('Timed Lead', 'Follow Up', $today, '14:30:00');
    ($this->makeLead)('Untimed Lead', 'Call Back', $today);

    $events = collect(calendarEvents())->keyBy(fn ($event) => str($event['title'])->before(' -')->toString());

    expect($events)->toHaveCount(2)
        ->and($events['Timed Lead']['start'])->toBe($today.'T14:30:00')
        ->and($events['Timed Lead'])->not->toHaveKey('allDay')
        ->and($events['Untimed Lead']['start'])->toBe($today)
        ->and($events['Untimed Lead']['allDay'])->toBeTrue();
});

it('counts today\'s tasks with the same statuses the calendar shows', function (): void {
    $today = now()->toDateString();
    ($this->makeLead)('Timed Lead', 'Follow Up', $today, '10:00:00');
    ($this->makeLead)('Untimed Lead', 'Follow Up For Visit', $today);
    ($this->makeLead)('Dropped Lead', 'Drop', $today, '11:00:00');
    ($this->makeLead)('Tomorrow Lead', 'Visit Scheduled', now()->addDay()->toDateString(), '09:00:00');

    $todaysEvents = collect(calendarEvents())->filter(fn ($event) => str_starts_with($event['start'], $today));

    expect($todaysEvents)->toHaveCount(2);
    Livewire::test(Calendar::class)->assertViewHas('todaysTasks', 2);
});

it('limits events to the visible date range', function (): void {
    ($this->makeLead)('Inside Lead', 'Follow Up', '2026-11-30');
    ($this->makeLead)('Outside Lead', 'Follow Up', '2026-12-10');

    $titles = collect(calendarEvents(['start' => '2026-11-29T00:00:00+03:00', 'end' => '2026-12-06T00:00:00+03:00']))->pluck('title');

    expect($titles)->toHaveCount(1)
        ->and($titles->first())->toStartWith('Inside Lead');
});
