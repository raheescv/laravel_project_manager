<?php

use App\Actions\Settings\EmailTemplate\CreateDefaultsAction;
use App\Actions\Student\PreOrder\SendReportAction;
use App\Actions\Student\PreOrder\SummaryAction;
use App\Console\Commands\Student\PreOrderReportCommand;
use App\Livewire\Settings\EmailTemplate as EmailTemplateSettings;
use App\Livewire\Settings\StudentConfiguration;
use App\Livewire\User\Employee\Page as EmployeePage;
use App\Livewire\User\Page as UserPage;
use App\Livewire\User\View as UserView;
use App\Mail\AppointmentMail;
use App\Models\Configuration;
use App\Models\Designation;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\UserHasBranch;
use App\Services\PropertyAppointment\AppointmentMailData;
use App\Services\Student\ParentMailData;
use App\Services\Student\PreOrderReportMailData;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * Orders for a day close at 18:00 the evening before, and the employees who asked for
 * it are emailed that day's report (Excel attached) at the report time.
 */
beforeEach(function (): void {
    // Sunday 20 September 2026, late afternoon: Monday's orders are still open.
    $this->travelTo(Carbon::parse('2026-09-20 17:00:00'));

    $this->world = PosWorld::create(stock: 100, price: 5);
    StudentWorld::enableSchool($this->world);
    $this->student = StudentWorld::enrol($this->world);
    $this->token = StudentWorld::parentToken($this->student->guardians->first());

    StudentWorld::enablePreOrders($this->world, [(int) $this->world->product->main_category_id], [
        'pre_order_cutoff' => '18:00',
        'pre_order_cutoff_day_before' => true,
    ]);
    StudentWorld::topUp($this->world, $this->student, 500);
});

/** Give [$user] the canteen pre-order permission needed to switch the report on for others. */
function grantPreOrders(User $user): User
{
    $user->givePermissionTo(Permission::firstOrCreate(['name' => SendReportAction::PERMISSION, 'guard_name' => 'web']));

    return $user;
}

function orderDay($test, string $date, int $quantity = 2)
{
    app('auth')->forgetGuards();

    return $test->withToken($test->token)->putJson(
        $test->world->url("/api/v1/parent/students/{$test->student->id}/pre-orders/days/{$date}"),
        ['items' => [['product_id' => $test->world->product->id, 'quantity' => $quantity]]],
    );
}

it('closes a day\'s orders at the cut-off time the evening before', function (): void {
    orderDay($this, '2026-09-21')->assertOk();

    $this->travelTo(Carbon::parse('2026-09-20 18:00:00'));
    orderDay($this, '2026-09-21')
        ->assertStatus(422)
        ->assertJsonPath('message', 'Orders for tomorrow closed at 6:00 PM the day before.');
    orderDay($this, '2026-09-22')->assertOk();
});

it('tells the portal the rule and each day\'s deadline', function (): void {
    app('auth')->forgetGuards();
    $schedule = $this->withToken($this->token)->getJson($this->world->url("/api/v1/parent/students/{$this->student->id}/pre-orders"))->assertOk();

    $monday = collect($schedule->json('data.days'))->firstWhere('date', '2026-09-21');
    expect($schedule->json('data.cutoff_label'))->toBe('6:00 PM the day before')
        ->and($schedule->json('data.days.0.locked'))->toBeTrue()
        ->and($monday['locked'])->toBeFalse()
        ->and(Carbon::parse($monday['deadline'])->format('Y-m-d H:i'))->toBe('2026-09-20 18:00');
});

it('lists what to prepare for a day, per item and per student', function (): void {
    orderDay($this, '2026-09-21', 3)->assertOk();

    $summary = (new SummaryAction())->execute(Carbon::parse('2026-09-21'));

    expect($summary['students'])->toBe(1)
        ->and($summary['orders'][0]['paid'])->toBeTrue()
        ->and($summary['orders'][0]['student'])->toBe($this->student->name)
        ->and($summary['items'][0])->toMatchArray(['name' => $this->world->product->name, 'quantity' => 3])
        ->and($summary['total'])->toBe(round(3 * (float) $this->world->product->mrp, 2));
});

it('emails the day\'s report with the Excel attached to employees who switched it on, once the orders close', function (): void {
    Mail::fake();
    $this->world->user->update(['pre_order_report_email' => true, 'email' => 'kitchen@school.qa', 'is_active' => 1]);
    orderDay($this, '2026-09-21')->assertOk();

    $this->artisan('student:pre-order-report')
        ->expectsOutputToContain('not time yet: the report goes out at 18:00.')
        ->assertSuccessful();
    Mail::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-09-20 18:00:30'));
    $this->artisan('student:pre-order-report')
        ->expectsOutputToContain('orders for 2026-09-21 are not closed yet')
        ->assertSuccessful();
    Mail::assertNothingSent();

    $this->artisan('student:pre-order-close')->assertSuccessful();
    Mail::assertNothingSent();

    $this->artisan('student:pre-order-report')
        ->expectsOutputToContain('Reporting Monday, 21 September 2026')
        ->expectsOutputToContain('Paid pre-orders: 1 order(s), 1 student(s), 2 item(s)')
        ->expectsOutputToContain($this->world->product->name)
        ->expectsOutputToContain('✔ Pre-order report for Mon 21 Sep sent to kitchen@school.qa')
        ->expectsOutputToContain('kitchen@school.qa')
        ->assertSuccessful();
    $this->artisan('student:pre-order-report')
        ->expectsOutputToContain('the report for 2026-09-21 was already sent')
        ->assertSuccessful();

    $fileName = 'pre-orders-'.Str::slug($this->world->branch->name).'-2026-09-21.xlsx';
    Mail::assertSentCount(1);
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('kitchen@school.qa')
        && $mail->subjectLine === 'Pre-orders for '.$this->world->branch->name.' · Monday, 21 September 2026'
        && str_contains($mail->bodyHtml, $this->world->product->name)
        && array_keys($mail->files) === [$fileName]);
    expect(EmailLog::withoutGlobalScopes()->where('type', PreOrderReportMailData::TYPE)->count())->toBe(1)
        ->and(Configuration::withoutGlobalScopes()->where('key', PreOrderReportCommand::SENT_KEY)->value('value'))->toBe('2026-09-21');

    $mail = Mail::sent(AppointmentMail::class)->first();
    $file = tempnam(sys_get_temp_dir(), 'report').'.xlsx';
    file_put_contents($file, $mail->files[$fileName]);
    $workbook = PhpOffice\PhpSpreadsheet\IOFactory::load($file);
    unlink($file);

    expect($workbook->getSheetNames())->toBe(['Client Pre-Order', 'To Prepare'])
        ->and($workbook->getSheetByName('To Prepare')->getCell('B3')->getValue())->toBe($this->world->product->name)
        ->and($workbook->getSheetByName('To Prepare')->getCell('C3')->getValue())->toEqual(2);
});

it('waits for the report time set in settings', function (): void {
    Mail::fake();
    StudentWorld::enablePreOrders($this->world, [(int) $this->world->product->main_category_id], [
        'pre_order_cutoff' => '18:00', 'pre_order_cutoff_day_before' => true, 'pre_order_report_time' => '20:00',
    ]);
    $this->world->user->update(['pre_order_report_email' => true, 'email' => 'kitchen@school.qa', 'is_active' => 1]);
    orderDay($this, '2026-09-21')->assertOk();

    $this->travelTo(Carbon::parse('2026-09-20 18:00:30'));
    $this->artisan('student:pre-order-close')->assertSuccessful();
    $this->artisan('student:pre-order-report')->assertSuccessful();
    Mail::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-09-20 20:00:10'));
    $this->artisan('student:pre-order-report')->assertSuccessful();
    Mail::assertSentCount(1);
});

it('reports each employee only their own branches', function (): void {
    Mail::fake();
    $this->world->user->update(['pre_order_report_email' => true, 'email' => 'kitchen@school.qa', 'is_active' => 1]);
    $other = $this->world->addBranch('Doha Branch', 'DB');
    $manager = User::factory()->create([
        'tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'email' => 'doha@school.qa',
        'default_branch_id' => $other->id, 'is_active' => 1, 'pre_order_report_email' => true,
    ]);
    UserHasBranch::create(['user_id' => $manager->id, 'branch_id' => $other->id]);
    orderDay($this, '2026-09-21')->assertOk();

    $this->travelTo(Carbon::parse('2026-09-20 18:00:30'));
    $this->artisan('student:pre-order-close')->assertSuccessful();
    $this->artisan('student:pre-order-report')->assertSuccessful();

    Mail::assertSentCount(2);
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('kitchen@school.qa')
        && str_contains($mail->bodyHtml, $this->world->product->name));
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('doha@school.qa')
        && str_contains($mail->subjectLine, 'Doha Branch')
        && str_contains($mail->bodyHtml, 'No paid pre-orders for this day.')
        && ! str_contains($mail->bodyHtml, $this->world->product->name));
});

it('sends an employee on two branches one email per branch, each with only that branch\'s orders', function (): void {
    Mail::fake();
    $other = $this->world->addBranch('Lusail Branch', 'LB');
    $this->world->user->update(['pre_order_report_email' => true, 'email' => 'kitchen@school.qa', 'is_active' => 1]);
    UserHasBranch::firstOrCreate(['user_id' => $this->world->user->id, 'branch_id' => $this->world->branch->id]);
    UserHasBranch::create(['user_id' => $this->world->user->id, 'branch_id' => $other->id]);
    orderDay($this, '2026-09-21')->assertOk();

    $this->travelTo(Carbon::parse('2026-09-20 18:00:30'));
    $this->artisan('student:pre-order-close')->assertSuccessful();
    $this->artisan('student:pre-order-report')->assertSuccessful();

    Mail::assertSentCount(2);
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('kitchen@school.qa')
        && str_starts_with($mail->subjectLine, 'Pre-orders for '.$this->world->branch->name.' ·')
        && str_contains($mail->bodyHtml, $this->world->product->name));
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('kitchen@school.qa')
        && str_starts_with($mail->subjectLine, 'Pre-orders for Lusail Branch ·')
        && str_contains($mail->bodyHtml, 'No paid pre-orders for this day.'));
    expect(EmailLog::withoutGlobalScopes()->where('type', PreOrderReportMailData::TYPE)->count())->toBe(2);
});

it('sends nothing when no employee has switched the report on', function (): void {
    Mail::fake();
    orderDay($this, '2026-09-21')->assertOk();

    $this->travelTo(Carbon::parse('2026-09-20 18:05:00'));
    $this->artisan('student:pre-order-close')->assertSuccessful();
    $this->artisan('student:pre-order-report')
        ->expectsOutputToContain('Paid pre-orders: 1 order(s)')
        ->expectsOutputToContain('No recipients')
        ->expectsOutputToContain('✘ Not sent: No employee has "Pre-order report email" switched on in their profile.')
        ->assertSuccessful();

    Mail::assertNothingSent();
});

it('saves the cut-off day and the report time from settings', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'student settings.edit', 'guard_name' => 'web']));

    Livewire::actingAs($this->world->user)->test(StudentConfiguration::class)
        ->assertSet('pre_order_cutoff_day_before', '1')
        ->assertSet('pre_order_report_time', '')
        ->set('pre_order_report_time', '7pm')
        ->call('save')
        ->assertHasErrors('pre_order_report_time')
        ->set('pre_order_report_time', '19:15')
        ->set('pre_order_cutoff_day_before', '0')
        ->call('save')
        ->assertHasNoErrors();

    $settings = StudentSettings::current();
    expect($settings->preOrderCutoffDayBefore)->toBeFalse()
        ->and($settings->preOrderReportTime)->toBe('19:15')
        ->and($settings->preOrderReportSendAt(Carbon::parse('2026-09-21'))->format('Y-m-d H:i'))->toBe('2026-09-21 19:15');
});

it('lets an employee be put on the report from their profile, with an email address', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'employee.edit', 'guard_name' => 'web']));
    $designation = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Cook '.uniqid()]);
    grantPreOrders($this->world->user);
    $employee = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'email' => null, 'default_branch_id' => $this->world->branch->id, 'designation_id' => $designation->id]);

    Livewire::actingAs($this->world->user)->test(EmployeePage::class, ['table_id' => $employee->id])
        ->assertSee('Pre-order report email')
        ->set('users.pre_order_report_email', true)
        ->call('save')
        ->assertHasErrors('users.email')
        ->set('users.email', 'cook@school.qa')
        ->call('save')
        ->assertHasNoErrors();

    expect($employee->fresh()->pre_order_report_email)->toBeTrue();
});

it('switches the report on and off from the Notifications tab of the employee view, only with an email address', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'employee.edit', 'guard_name' => 'web']));
    grantPreOrders($this->world->user);
    $employee = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'email' => null, 'default_branch_id' => $this->world->branch->id]);

    $view = Livewire::actingAs($this->world->user)->test(UserView::class, ['table_id' => $employee->id])
        ->assertSee('Pre-order report email')
        ->call('togglePreOrderReportEmail')
        ->assertDispatched('error');
    expect($employee->fresh()->pre_order_report_email)->toBeFalse();

    $employee->update(['email' => 'cook@school.qa']);
    $view->call('refreshUser')
        ->call('togglePreOrderReportEmail')
        ->assertSee('Daily canteen pre-orders, with the Excel report, to cook@school.qa');
    expect($employee->fresh()->pre_order_report_email)->toBeTrue();

    $view->call('togglePreOrderReportEmail');
    expect($employee->fresh()->pre_order_report_email)->toBeFalse();
});

it('offers the report switch for employees and users alike, only to staff with the pre-order permission', function (): void {
    foreach (['employee.edit', 'user.edit'] as $permission) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $designation = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Cashier '.uniqid()]);
    $employee = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'email' => 'cashier@school.qa', 'default_branch_id' => $this->world->branch->id, 'designation_id' => $designation->id]);
    $user = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'user', 'email' => 'office@school.qa', 'mobile' => '55500000', 'default_branch_id' => $this->world->branch->id]);

    Livewire::actingAs($this->world->user)->test(UserView::class, ['table_id' => $employee->id])
        ->assertDontSee('Pre-order report email')
        ->call('togglePreOrderReportEmail')
        ->assertForbidden();
    Livewire::actingAs($this->world->user)->test(EmployeePage::class, ['table_id' => $employee->id])
        ->assertDontSee('Pre-order report email')
        ->set('users.pre_order_report_email', true)
        ->call('save')
        ->assertHasNoErrors();
    expect($employee->fresh()->pre_order_report_email)->toBeFalse();

    grantPreOrders($this->world->user);

    Livewire::actingAs($this->world->user)->test(UserView::class, ['table_id' => $user->id])
        ->assertSee('Pre-order report email')
        ->call('togglePreOrderReportEmail');
    expect($user->fresh()->pre_order_report_email)->toBeTrue();

    Livewire::actingAs($this->world->user)->test(UserPage::class, ['table_id' => $user->id])
        ->assertSee('Pre-order report email')
        ->assertSet('users.pre_order_report_email', true)
        ->set('users.pre_order_report_email', false)
        ->call('save')
        ->assertHasNoErrors();
    expect($user->fresh()->pre_order_report_email)->toBeFalse();
});

it('creates the missing starters of the school\'s own modules only, even while a Parent Portal template is open', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'email template.create', 'guard_name' => 'web']));
    (new CreateDefaultsAction())->execute(ParentMailData::MODULE);
    expect(EmailTemplate::where('module', PreOrderReportMailData::MODULE)->exists())->toBeFalse();

    Livewire::actingAs($this->world->user)->test(EmailTemplateSettings::class)
        ->assertSet('module', ParentMailData::MODULE)
        ->call('createDefaults')
        ->assertDispatched('success');

    expect(EmailTemplate::where('module', PreOrderReportMailData::MODULE)->where('type', PreOrderReportMailData::TYPE)->where('is_active', true)->exists())->toBeTrue()
        ->and(EmailTemplate::where('module', ParentMailData::MODULE)->count())->toBe(2)
        ->and(EmailTemplate::where('module', AppointmentMailData::MODULE)->exists())->toBeFalse();
});

it('saves the school\'s terms for parents from settings, cleaned, and gives them to the portal', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'student settings.edit', 'guard_name' => 'web']));

    Livewire::actingAs($this->world->user)->test(StudentConfiguration::class)
        ->assertSet('pre_order_terms', '')
        ->set('pre_order_terms', '<p><strong>3. Meal pre-orders</strong></p><ul><li>No pre-orders after the cut-off.</li></ul><script>alert(1)</script>')
        ->call('save')
        ->assertHasNoErrors();

    $terms = StudentSettings::current()->preOrderTerms;
    expect($terms)->toContain('<strong>3. Meal pre-orders</strong>')
        ->and($terms)->toContain('<li>No pre-orders after the cut-off.</li>')
        ->and($terms)->not->toContain('<script');

    $this->getJson($this->world->url('/api/v1/parent/school'))
        ->assertOk()
        ->assertJsonPath('data.terms', $terms);
});

it('gives the portal no terms when the school has not written any', function (): void {
    $this->getJson($this->world->url('/api/v1/parent/school'))
        ->assertOk()
        ->assertJsonPath('data.terms', null);
});

it('no longer sends the terms with a child\'s meal schedule', function (): void {
    $this->withToken($this->token)
        ->getJson($this->world->url("/api/v1/parent/students/{$this->student->id}/pre-orders"))
        ->assertOk()
        ->assertJsonMissingPath('data.terms');
});
