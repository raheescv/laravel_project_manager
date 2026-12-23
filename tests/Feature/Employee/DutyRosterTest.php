<?php

use App\Models\Category;
use App\Models\CategoryEmployee;
use App\Models\EmployeeDuty;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkingDay;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\SalonCalendar;

/**
 * Employee → Duty Roster: a week of who works when. Nothing set = the salon's
 * hours; a weekly pattern per weekday; a one-day change wins for its date.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->manager = $this->world->user;
    $this->aisha = SalonCalendar::employee($this->world, 'Aisha Stylist');
    $this->joy = SalonCalendar::employee($this->world, 'Joy Nails');

    foreach (['employee duty roster.view', 'employee duty roster.edit'] as $name) {
        $this->manager->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    WorkingDay::query()->delete();
    foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Saturday'] as $order => $day) {
        WorkingDay::create(['day_name' => $day, 'is_working' => true, 'start_time' => '10:00', 'end_time' => '22:00', 'order_no' => $order]);
    }
    WorkingDay::create(['day_name' => 'Friday', 'is_working' => true, 'start_time' => '14:00', 'end_time' => '23:00', 'order_no' => 6]);

    $this->week = '2027-01-03';
    $this->business = ['mode' => 'business', 'start' => null, 'end' => null, 'break_start' => null, 'break_end' => null];
});

function rosterAs(User $user)
{
    return test()->actingAs($user)->withSession(['branch_id' => test()->world->branch->id]);
}

/**
 * @param  array<int, array<string, ?string>>  $changes  weekday => duty
 * @return list<array<string, ?string>>
 */
function pattern(array $changes = []): array
{
    return array_map(fn (int $weekday): array => $changes[$weekday] ?? test()->business, range(0, 6));
}

it('shows the roster page to those allowed and refuses the rest', function (): void {
    rosterAs($this->manager)->get($this->world->url('/users/employee/duty-roster'))
        ->assertSuccessful()
        ->assertSee('duty-roster-app', false)
        ->assertViewHas('config', fn (array $config): bool => $config['can']['edit'] === true);

    rosterAs($this->aisha)->get($this->world->url('/users/employee/duty-roster'))->assertForbidden();
});

it('sends seven days from the given day with salon hours, holidays and the branch staff on salon hours by default', function (): void {
    Holiday::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Founders Day', 'date' => '2027-01-11']);
    $hair = Category::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Hair']);
    CategoryEmployee::create(['tenant_id' => $this->world->tenant->id, 'category_id' => $hair->id, 'employee_id' => $this->aisha->id]);

    $data = rosterAs($this->manager)
        ->getJson($this->world->url('/users/employee/duty-roster/data?week=2027-01-06'))
        ->assertSuccessful()
        ->json('data');

    expect($data['week'])->toBe('2027-01-06')
        ->and(collect($data['days'])->pluck('date')->all())->toBe(['2027-01-06', '2027-01-07', '2027-01-08', '2027-01-09', '2027-01-10', '2027-01-11', '2027-01-12'])
        ->and(collect($data['days'])->pluck('weekday')->all())->toBe([3, 4, 5, 6, 0, 1, 2])
        ->and($data['days'][2])->toMatchArray(['open' => '14:00', 'close' => '23:00'])
        ->and($data['days'][5])->toMatchArray(['open' => null, 'close' => null, 'holiday' => 'Founders Day'])
        ->and($data['categories'])->toBe([['id' => $hair->id, 'name' => 'Hair']]);

    $aisha = collect($data['staff'])->firstWhere('id', $this->aisha->id);
    expect($aisha['pattern'])->toBe(pattern())
        ->and($aisha['dates'])->toBe([])
        ->and($aisha['categories'])->toBe([$hair->id])
        ->and(collect($data['staff'])->pluck('id'))->toContain($this->joy->id);
});

it('saves a weekly pattern and a one-day change, and keeps no rows for plain salon hours', function (): void {
    $own = ['mode' => 'own', 'start' => '13:00', 'end' => '22:00', 'break_start' => '17:00', 'break_end' => '17:30'];
    $off = ['mode' => 'off', 'start' => null, 'end' => null, 'break_start' => null, 'break_end' => null];

    rosterAs($this->manager)->putJson($this->world->url('/users/employee/duty-roster'), [
        'week' => $this->week,
        'employees' => [[
            'id' => $this->aisha->id,
            'pattern' => pattern([1 => $own, 6 => $off]),
            'dates' => ['2027-01-04' => $off, '2027-01-05' => null],
        ]],
    ])->assertSuccessful()->assertJsonPath('message', 'Duty roster saved.');

    expect(EmployeeDuty::query()->where('employee_id', $this->aisha->id)->whereNotNull('weekday')->orderBy('weekday')->get()->map->only('weekday', 'mode')->all())
        ->toBe([['weekday' => 1, 'mode' => 'own'], ['weekday' => 6, 'mode' => 'off']]);

    $data = rosterAs($this->manager)->getJson($this->world->url("/users/employee/duty-roster/data?week={$this->week}"))->json('data');
    $aisha = collect($data['staff'])->firstWhere('id', $this->aisha->id);
    expect($aisha['pattern'][1])->toBe($own)
        ->and($aisha['pattern'][6])->toBe($off)
        ->and($aisha['dates'])->toBe(['2027-01-04' => $off]);

    // Back to salon hours: the pattern rows go, and a date sent as null drops its change.
    rosterAs($this->manager)->putJson($this->world->url('/users/employee/duty-roster'), [
        'week' => $this->week,
        'employees' => [['id' => $this->aisha->id, 'pattern' => pattern(), 'dates' => ['2027-01-04' => null]]],
    ])->assertSuccessful();

    expect(EmployeeDuty::query()->where('employee_id', $this->aisha->id)->count())->toBe(0);
});

it('refuses a day that makes no sense or falls outside the week', function (array $duty, ?string $date, string $message): void {
    $employee = ['id' => $this->aisha->id, 'pattern' => $date ? pattern() : pattern([2 => $duty])];
    if ($date) {
        $employee['dates'] = [$date => $duty];
    }

    rosterAs($this->manager)->putJson($this->world->url('/users/employee/duty-roster'), ['week' => $this->week, 'employees' => [$employee]])
        ->assertUnprocessable()
        ->assertJsonFragment([$message]);

    expect(EmployeeDuty::query()->count())->toBe(0);
})->with([
    'shift ends first' => [['mode' => 'own', 'start' => '18:00', 'end' => '10:00'], null, 'The shift must end after it starts.'],
    'own hours without times' => [['mode' => 'own', 'start' => null, 'end' => null], null, 'Own hours need a start and an end time.'],
    'break outside the shift' => [['mode' => 'own', 'start' => '10:00', 'end' => '14:00', 'break_start' => '15:00', 'break_end' => '15:30'], null, 'The break must sit inside the shift.'],
    'break ends first' => [['mode' => 'business', 'break_start' => '15:00', 'break_end' => '14:00'], null, 'The break must end after it starts.'],
    'date in another week' => [['mode' => 'off'], '2027-01-12', 'A one-day change must fall inside the week shown.'],
]);

it('only changes the branch\'s own employees, and only with the edit permission', function (): void {
    $elsewhere = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'is_active' => 1]);

    rosterAs($this->manager)->putJson($this->world->url('/users/employee/duty-roster'), [
        'week' => $this->week,
        'employees' => [['id' => $elsewhere->id, 'pattern' => pattern([0 => ['mode' => 'off']])]],
    ])->assertUnprocessable()->assertJsonPath('message', 'That employee is not on this branch\'s roster.');

    $viewer = SalonCalendar::employee($this->world, 'Viewer Only');
    $viewer->givePermissionTo(Permission::findOrCreate('employee duty roster.view', 'web'));

    rosterAs($viewer)->get($this->world->url('/users/employee/duty-roster'))
        ->assertSuccessful()
        ->assertViewHas('config', fn (array $config): bool => $config['can']['edit'] === false);
    rosterAs($viewer)->putJson($this->world->url('/users/employee/duty-roster'), [
        'week' => $this->week,
        'employees' => [['id' => $this->aisha->id, 'pattern' => pattern([0 => ['mode' => 'off']])]],
    ])->assertForbidden();

    expect(EmployeeDuty::query()->count())->toBe(0);
});
