<?php

use App\Actions\Student\Card\NewCardReportAction;
use App\Actions\Student\Card\SendNewCardReportAction;
use App\Console\Commands\Student\NewCardReportCommand;
use App\Exports\NewCardReportExport;
use App\Livewire\User\Employee\Page as EmployeePage;
use App\Livewire\User\View as UserView;
use App\Mail\AppointmentMail;
use App\Models\Configuration;
use App\Models\Designation;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\UserHasBranch;
use App\Services\Student\NewCardReportMailData;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * Every day at the daily report time, yesterday's registrations that still need a card
 * ("New Card - To be Issued") are emailed to whoever switched it on, one email per branch.
 */
beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-09-20 10:00:00'));

    $this->world = PosWorld::create(stock: 100, price: 5);
    StudentWorld::enableSchool($this->world);
    StudentWorld::enablePreOrders($this->world, [(int) $this->world->product->main_category_id], [
        'pre_order_cutoff' => '18:00',
        'pre_order_report_time' => '19:00',
    ]);
    $this->lusail = $this->world->addBranch('Lusail Branch', 'LB');
});

function registerStudent($test, string $name, ?int $branchId, array $overrides = [])
{
    return StudentWorld::enrol($test->world, array_merge([
        'name' => $name,
        'branch_id' => $branchId,
        'status' => 'pending',
        'card_uid' => null,
        'grade' => '4',
        'section' => 'B',
        'guardians' => [['name' => 'Khalid Al Hassan', 'mobile' => '0551234', 'email' => 'khalid@parent.qa', 'relation' => 'father']],
    ], $overrides));
}

function cardReportRecipient($test, string $email, array $branchIds): User
{
    $user = User::factory()->create([
        'tenant_id' => $test->world->tenant->id, 'type' => 'employee', 'email' => $email,
        'default_branch_id' => $branchIds[0], 'is_active' => 1, 'new_card_report_email' => true,
    ]);
    foreach ($branchIds as $branchId) {
        UserHasBranch::create(['user_id' => $user->id, 'branch_id' => $branchId]);
    }

    return $user;
}

it('lists the day\'s registrations without a card, pending ones included, with the parent\'s details', function (): void {
    registerStudent($this, 'Omar Al Hassan', $this->world->branch->id, ['admission_no' => '0042']);
    registerStudent($this, 'Approved Child', $this->world->branch->id, ['status' => 'active']);
    registerStudent($this, 'Has Card', $this->world->branch->id, ['card_uid' => '04:aa:bb:cc']);
    registerStudent($this, 'Lusail Child', $this->lusail->id);
    $this->travelTo(Carbon::parse('2026-09-21 09:00:00'));
    registerStudent($this, 'Next Day', $this->world->branch->id);

    $report = (new NewCardReportAction())->execute(Carbon::parse('2026-09-20'), [$this->world->branch->id]);

    expect(collect($report['rows'])->pluck('student_first_name')->all())->toBe(['Omar', 'Approved'])
        ->and($report['branchName'])->toBe($this->world->branch->name)
        ->and($report['rows'][0])->toMatchArray([
            'student_first_name' => 'Omar', 'student_last_name' => 'Al Hassan', 'admission_no' => '0042',
            'grade' => '4', 'section' => 'B', 'parent_first_name' => 'Khalid', 'parent_last_name' => 'Al Hassan',
            'parent_email' => 'khalid@parent.qa', 'parent_mobile' => '0551234',
        ]);
});

it('builds the Excel sheet with the branch and day in the title band, and text reg numbers', function (): void {
    registerStudent($this, 'Omar Al Hassan', $this->world->branch->id, ['admission_no' => '0042']);
    $report = (new NewCardReportAction())->execute(Carbon::parse('2026-09-20'), [$this->world->branch->id]);

    $file = tempnam(sys_get_temp_dir(), 'cards').'.xlsx';
    file_put_contents($file, Excel::raw(new NewCardReportExport($report), ExcelFormat::XLSX));
    $sheet = PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
    unlink($file);

    expect($sheet->getCell('A1')->getValue())->toBe('New Card - To be Issued  |  '.$this->world->branch->name.'  |  20-09-2026')
        ->and($sheet->getStyle('A1')->getAlignment()->getHorizontal())->toBe('center')
        ->and($sheet->getMergeCells())->toHaveKey('A1:I1')
        ->and($sheet->getCell('A2')->getValue())->toBe('Student First Name')
        ->and($sheet->getCell('I2')->getValue())->toBe('Parent Mobile')
        ->and($sheet->getCell('A3')->getValue())->toBe('Omar')
        ->and($sheet->getCell('C3')->getValue())->toBe('0042')
        ->and($sheet->getCell('I3')->getValue())->toBe('0551234')
        ->and($sheet->getCell('A4')->getValue())->toBe('Total: 1 card to issue');
});

it('emails yesterday\'s list at the daily report time, one email per assigned branch, once', function (): void {
    Mail::fake();
    registerStudent($this, 'Omar Al Hassan', $this->world->branch->id);
    cardReportRecipient($this, 'office@school.qa', [$this->world->branch->id, $this->lusail->id]);
    cardReportRecipient($this, 'lusail@school.qa', [$this->lusail->id]);

    $this->travelTo(Carbon::parse('2026-09-21 18:59:00'));
    $this->artisan('student:new-card-report')
        ->expectsOutputToContain('not time yet: the report goes out at 19:00.')
        ->assertSuccessful();
    Mail::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-09-21 19:00:20'));
    $this->artisan('student:new-card-report')
        ->expectsOutputToContain('New cards to issue: 1 student(s)')
        ->expectsOutputToContain('Omar')
        ->expectsOutputToContain('✔ New card report for Sun 20 Sep sent to')
        ->expectsOutputToContain('lusail@school.qa')
        ->assertSuccessful();
    $this->artisan('student:new-card-report')
        ->expectsOutputToContain('the list for 2026-09-20 was already sent')
        ->assertSuccessful();

    Mail::assertSentCount(3);
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('office@school.qa')
        && $mail->subjectLine === 'New cards to issue for '.$this->world->branch->name.' · Sunday, 20 September 2026'
        && str_contains($mail->bodyHtml, 'Omar Al Hassan')
        && array_keys($mail->files) === ['new-cards-'.Illuminate\Support\Str::slug($this->world->branch->name).'-2026-09-20.xlsx']);
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('office@school.qa')
        && str_starts_with($mail->subjectLine, 'New cards to issue for Lusail Branch ·')
        && str_contains($mail->bodyHtml, 'No new students registered on this day.'));
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('lusail@school.qa')
        && ! str_contains($mail->bodyHtml, 'Omar'));
    expect(EmailLog::withoutGlobalScopes()->where('type', NewCardReportMailData::TYPE)->count())->toBe(3)
        ->and(Configuration::withoutGlobalScopes()->where('key', NewCardReportCommand::SENT_KEY)->value('value'))->toBe('2026-09-20');
});

it('sends on a day off too, and nothing when no one switched it on', function (): void {
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-09-26 19:00:20'));
    $this->artisan('student:new-card-report')
        ->expectsOutputToContain('New cards to issue: 0 student(s)')
        ->expectsOutputToContain('No recipients')
        ->assertSuccessful();
    Mail::assertNothingSent();

    cardReportRecipient($this, 'office@school.qa', [$this->world->branch->id]);
    Configuration::withoutGlobalScopes()->where('key', NewCardReportCommand::SENT_KEY)->delete();
    $this->artisan('student:new-card-report')->assertSuccessful();
    Mail::assertSentCount(1);
    expect(StudentSettings::current()->isSchoolDay(Carbon::parse('2026-09-26')))->toBeFalse();
});

it('offers the switch only to staff who issue cards, and needs an email address', function (): void {
    foreach (['employee.edit', 'user.edit'] as $permission) {
        $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
    }
    $designation = Designation::create(['tenant_id' => $this->world->tenant->id, 'name' => 'Office '.uniqid()]);
    $employee = User::factory()->create(['tenant_id' => $this->world->tenant->id, 'type' => 'employee', 'email' => null, 'default_branch_id' => $this->world->branch->id, 'designation_id' => $designation->id]);

    Livewire::actingAs($this->world->user)->test(UserView::class, ['table_id' => $employee->id])
        ->assertDontSee('New card report email')
        ->call('toggleNewCardReportEmail')
        ->assertForbidden();

    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => SendNewCardReportAction::PERMISSION, 'guard_name' => 'web']));

    $view = Livewire::actingAs($this->world->user)->test(UserView::class, ['table_id' => $employee->id])
        ->assertSee('New card report email')
        ->call('toggleNewCardReportEmail')
        ->assertDispatched('error');
    expect($employee->fresh()->new_card_report_email)->toBeFalse();

    $employee->update(['email' => 'office@school.qa']);
    $view->call('refreshUser')->call('toggleNewCardReportEmail');
    expect($employee->fresh()->new_card_report_email)->toBeTrue();

    Livewire::actingAs($this->world->user)->test(EmployeePage::class, ['table_id' => $employee->id])
        ->assertSee('New card report email')
        ->set('users.new_card_report_email', false)
        ->call('save')
        ->assertHasNoErrors();
    expect($employee->fresh()->new_card_report_email)->toBeFalse();
});
