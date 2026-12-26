<?php

use App\Actions\Sale\CreateAction as SaleCreateAction;
use App\Actions\Student\GetBalanceAction;
use App\Actions\Student\Guardian\SetStatusAction;
use App\Actions\Student\ListTopupsAction;
use App\Exports\GuardianExport;
use App\Exports\StudentExport;
use App\Imports\StudentImport;
use App\Livewire\Settings\QPayPayments;
use App\Livewire\Settings\StudentConfiguration;
use App\Livewire\Student\CardTab;
use App\Livewire\Student\GuardianTable;
use App\Livewire\Student\Page;
use App\Livewire\Student\Purchases;
use App\Livewire\Student\Statement;
use App\Livewire\Student\Table;
use App\Livewire\Student\TopupModal;
use App\Livewire\Student\Topups;
use App\Livewire\Student\View;
use App\Mail\AppointmentMail;
use App\Models\Account;
use App\Models\Guardian;
use App\Models\JournalEntry;
use App\Models\StudentDetail;
use App\Support\Payment\QPaySettings;
use App\Support\Student\StudentSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

beforeEach(function (): void {
    $this->world = PosWorld::create();
    StudentWorld::enableSchool($this->world);

    foreach (config('permissions') as $group => $actions) {
        if (! str_starts_with($group, 'student')) {
            continue;
        }
        foreach ($actions as $action) {
            $this->world->user->givePermissionTo(Permission::firstOrCreate([
                'name' => "{$group}.{$action}", 'guard_name' => 'web',
            ]));
        }
    }

    $this->actingAs($this->world->user);
    $this->student = StudentWorld::enrol($this->world);
});

it('lists students with class, parent, card and balance', function (): void {
    StudentWorld::topUp($this->world, $this->student, 42.5);

    Livewire::test(Table::class)
        ->assertOk()
        ->assertSee('Sara Ahmed')
        ->assertSee('Grade 5 - B')
        ->assertSee('Ahmed Saleh')
        ->assertSee('42.50')
        ->set('search', '04a21b9c')
        ->assertSee('Sara Ahmed')
        ->set('search', 'nobody-matches')
        ->assertDontSee('Sara Ahmed');
});

it('says how many students the default active filter hides and shows them on request', function (): void {
    StudentDetail::where('account_id', $this->student->id)->update(['status' => 'inactive']);

    Livewire::test(Table::class)
        ->assertSet('status', 'active')
        ->assertDontSee('Sara Ahmed')
        ->assertSee('1 student is hidden by them')
        ->call('clearFilters')
        ->assertSet('status', '')
        ->assertSee('Sara Ahmed');
});

it('deletes a topped-up student and their ledger entries only with the transactions ability', function (): void {
    StudentWorld::topUp($this->world, $this->student, 10);
    $this->world->user->revokePermissionTo('student.delete with transactions');

    Livewire::test(Table::class)->set('selected', [$this->student->id])->call('delete')->assertDispatched('error');
    expect(Account::find($this->student->id))->not->toBeNull();

    $this->world->user->givePermissionTo('student.delete with transactions');

    Livewire::test(Table::class)->set('selected', [$this->student->id])->call('delete')->assertDispatched('success');
    expect(Account::find($this->student->id))->toBeNull()
        ->and(JournalEntry::where('account_id', $this->student->id)->exists())->toBeFalse();
});

it('creates a student with parents from the form', function (): void {
    Livewire::test(Page::class)
        ->set('student.name', 'Yusuf Khan')
        ->set('student.admission_no', 'ADM-7788')
        ->set('student.grade', 'Grade 2')
        ->set('guardians.0.name', 'Imran Khan')
        ->set('guardians.0.mobile', '77001122')
        ->call('addGuardian')
        ->set('guardians.1.name', 'Ayesha Khan')
        ->set('guardians.1.mobile', '77003344')
        ->set('guardians.1.relation', 'mother')
        ->call('save')
        ->assertRedirect();

    $account = Account::student()->where('name', 'Yusuf Khan')->sole();
    expect($account->studentDetail->admission_no)->toBe('ADM-7788')
        ->and($account->guardians()->count())->toBe(2);
});

it('puts a student in a school picked from the branches, shown by its location', function (): void {
    $lusail = $this->world->addBranch('AIA-LUSAIL', 'AIAL');
    $lusail->update(['location' => 'Lusail']);

    Livewire::test(Page::class)
        ->assertSee('Lusail')
        ->set('student.name', 'Yusuf Khan')
        ->set('student.admission_no', 'ADM-7788')
        ->set('student.branch_id', (string) $lusail->id)
        ->set('guardians.0.name', 'Imran Khan')
        ->set('guardians.0.mobile', '77001122')
        ->call('save')
        ->assertRedirect();

    $detail = Account::student()->where('name', 'Yusuf Khan')->sole()->studentDetail;
    expect($detail->branch_id)->toBe($lusail->id)
        ->and($detail->school)->toBe('Lusail');

    // Editing shows the branch picked and keeps it.
    Livewire::test(Page::class, ['id' => $detail->account_id])
        ->assertSet('student.branch_id', (string) $lusail->id)
        ->set('student.grade', 'Grade 6')
        ->call('save')
        ->assertRedirect();
    expect($detail->fresh()->branch_id)->toBe($lusail->id);
});

it('renders the student view and every tab', function (): void {
    Livewire::test(View::class, ['account_id' => $this->student->id])
        ->assertOk()
        ->assertSee('Sara Ahmed')
        ->call('selectTab', 'card')
        ->call('selectTab', 'statement')
        ->call('selectTab', 'purchases')
        ->call('selectTab', 'topups')
        ->assertOk();

    Livewire::test(CardTab::class, ['account_id' => $this->student->id])->assertOk()->assertSee('04A21B9C');
    Livewire::test(Statement::class, ['account_id' => $this->student->id])->assertOk();
    Livewire::test(Purchases::class, ['account_id' => $this->student->id])->assertOk()->assertSee('No purchases in this period');
    Livewire::test(Topups::class, ['account_id' => $this->student->id])->assertOk()->assertSee('Nothing on the card yet');
    Livewire::test(TopupModal::class, ['account_id' => $this->student->id])->assertOk()->assertSee('Add to card');

    $this->get($this->world->url("/student/view/{$this->student->id}"))->assertOk();
    $this->get($this->world->url('/student'))->assertOk();
    $this->get($this->world->url('/student/create'))->assertOk();
});

it('shows the card balance and last top-up on the student view', function (): void {
    StudentWorld::topUp($this->world, $this->student, 42.5);

    Livewire::test(View::class, ['account_id' => $this->student->id])
        ->assertSee('Last top-up')
        ->assertSee('42.50')
        ->assertSee('Grade 5 - B');
});

it('moves the statement period with the quick buttons and clears the button when dates are typed', function (): void {
    StudentWorld::topUp($this->world, $this->student, 30);

    Livewire::test(Statement::class, ['account_id' => $this->student->id])
        ->assertSet('preset', 'month')
        ->assertSet('from_date', now()->startOfMonth()->toDateString())
        ->assertSee('30.00')
        ->call('applyPreset', 'last_month')
        ->assertSet('from_date', now()->subMonthNoOverflow()->startOfMonth()->toDateString())
        ->assertSet('to_date', now()->subMonthNoOverflow()->endOfMonth()->toDateString())
        ->assertSee('No card activity in this period')
        ->set('to_date', now()->toDateString())
        ->assertSet('preset', null);
});

it('sorts the statement, purchases and top-ups tables by any column', function (): void {
    StudentWorld::topUp($this->world, $this->student, 30);
    StudentWorld::topUp($this->world, $this->student, 120);

    // The ledger opens oldest first; a click on an amount column re-reads it biggest first.
    Livewire::test(Statement::class, ['account_id' => $this->student->id])
        ->assertSet('sortField', 'date')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeInOrder(['30.00', '120.00'])
        ->call('sortBy', 'credit')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['120.00', '30.00'])
        ->call('sortBy', 'credit')
        ->assertSet('sortDirection', 'asc')
        ->assertSeeInOrder(['30.00', '120.00'])
        // Anything outside the whitelist leaves the order alone.
        ->call('sortBy', 'remarks')
        ->assertSet('sortField', 'credit');

    Livewire::test(Topups::class, ['account_id' => $this->student->id])
        ->assertSet('sortField', 'date')
        ->call('sortBy', 'amount')
        ->assertSet('sortDirection', 'desc')
        ->assertSeeInOrder(['120.00', '30.00'])
        ->call('sortBy', 'amount')
        ->assertSeeInOrder(['30.00', '120.00'])
        ->call('sortBy', 'journal_id')
        ->assertSet('sortField', 'amount');

    (new SaleCreateAction())->execute(StudentWorld::salePayload($this->world, $this->student->id, 20, card: 20), $this->world->user->id);
    (new SaleCreateAction())->execute(StudentWorld::salePayload($this->world, $this->student->id, 85, card: 85), $this->world->user->id);

    // Every sortable column has to survive the query, the branch one being a subquery.
    $purchases = Livewire::test(Purchases::class, ['account_id' => $this->student->id])
        ->assertSet('sortField', 'date')
        ->call('sortBy', 'grand_total')
        ->assertSeeInOrder(['85.00', '20.00'])
        ->call('sortBy', 'grand_total')
        ->assertSeeInOrder(['20.00', '85.00']);

    foreach (['branch', 'items', 'invoice_no', 'status', 'date'] as $column) {
        $purchases->call('sortBy', $column)->assertOk()->assertSet('sortField', $column);
    }
});

it('blocks, unblocks and replaces a card from the card tab', function (): void {
    Livewire::test(CardTab::class, ['account_id' => $this->student->id])
        ->set('block_reason', 'Lost')
        ->call('block')
        ->assertDispatched('success');
    expect(StudentDetail::where('account_id', $this->student->id)->value('card_status'))->toBe('blocked');

    Livewire::test(CardTab::class, ['account_id' => $this->student->id])
        ->set('card_uid', 'de:ad:be:ef')
        ->call('assign')
        ->assertDispatched('success');

    $detail = StudentDetail::where('account_id', $this->student->id)->first();
    expect($detail->card_uid)->toBe('DEADBEEF')->and($detail->card_status)->toBe('active');
});

it('invites a parent from the student view and shows the link', function (): void {
    Mail::fake();
    $guardian = $this->student->guardians->first();
    $guardian->forceFill(['email' => 'parent@example.com'])->save();

    Livewire::test(View::class, ['account_id' => $this->student->id])
        ->call('invite', $guardian->id)
        ->assertDispatched('success')
        ->assertSet('invite_guardian_id', $guardian->id)
        ->assertSee('/#/set-password/');

    expect(Guardian::find($guardian->id)->invite_token_hash)->not->toBeNull();
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('parent@example.com'));
});

it('warns staff and still shows the link when the parent has no email', function (): void {
    Mail::fake();
    $guardian = $this->student->guardians->first();

    Livewire::test(View::class, ['account_id' => $this->student->id])
        ->call('invite', $guardian->id)
        ->assertDispatched('warning')
        ->assertSee('/#/set-password/');

    Mail::assertNothingSent();
});

it('lists parents with their linked students and filters by search and status', function (): void {
    Livewire::test(GuardianTable::class)
        ->assertOk()
        ->assertSee('Ahmed Saleh')
        ->assertSee('Sara Ahmed')
        ->set('search', 'Sara Ahmed')
        ->assertSee('Ahmed Saleh')
        ->set('search', 'nobody-matches')
        ->assertDontSee('Ahmed Saleh')
        ->set('search', '')
        ->set('status', 'disabled')
        ->assertDontSee('Ahmed Saleh')
        ->assertSee('parent is hidden by them')
        ->call('clearFilters')
        ->assertSet('status', '')
        ->assertSee('Ahmed Saleh');

    $this->get($this->world->url('/student/guardians'))->assertOk();
});

it('counts parents for the tiles and filters them by the status chips', function (): void {
    Guardian::create(['name' => 'Off Parent', 'mobile' => '70001111', 'status' => 'disabled']);
    Guardian::create(['name' => 'Waiting Parent', 'mobile' => '70002222', 'status' => 'active']);
    Guardian::create(['name' => 'Ready Parent', 'mobile' => '70003333', 'status' => 'active', 'password' => 'secret-password']);
    Guardian::create(['name' => 'Form Parent', 'mobile' => '70004444', 'status' => Guardian::PENDING]);

    $counted = Guardian::where('status', '!=', Guardian::PENDING);

    Livewire::test(GuardianTable::class)
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === (clone $counted)->count()
            && $stats['disabled'] === 1
            && $stats['waiting'] === (clone $counted)->where('status', 'active')->whereNull('password')->count())
        ->assertDontSee('Form Parent')
        ->set('status', 'disabled')
        ->assertSee('Off Parent')
        ->assertDontSee('Ready Parent');
});

it('invites a parent from the guardians list and shows the link', function (): void {
    Mail::fake();
    $guardian = $this->student->guardians->first();
    $guardian->forceFill(['email' => 'parent@example.com'])->save();

    Livewire::test(GuardianTable::class)
        ->call('invite', $guardian->id)
        ->assertDispatched('success')
        ->assertSet('invite_guardian_id', $guardian->id)
        ->assertSee('/#/set-password/');

    expect(Guardian::find($guardian->id)->invite_token_hash)->not->toBeNull();
    Mail::assertSent(AppointmentMail::class, fn (AppointmentMail $mail) => $mail->hasTo('parent@example.com'));
});

it('disables a parent login from the guardians list, signing them out, and enables it again', function (): void {
    $guardian = $this->student->guardians->first();
    $guardian->forceFill(['password' => 'secret-password', 'invite_token_hash' => hash('sha256', 'old-link'), 'invite_expires_at' => now()->addDay()])->save();
    StudentWorld::parentToken($guardian);

    Livewire::test(GuardianTable::class)
        ->set('status', '')
        ->assertSee('Disable')
        ->call('disable', $guardian->id)
        ->assertDispatched('success')
        ->assertSee('Enable');

    $guardian->refresh();
    expect($guardian->status)->toBe(Guardian::DISABLED)
        ->and($guardian->tokens()->count())->toBe(0)
        ->and($guardian->invite_token_hash)->toBeNull()
        ->and($guardian->updated_by)->toBe($this->world->user->id);

    Livewire::test(GuardianTable::class)
        ->call('invite', $guardian->id)
        ->assertDispatched('error');

    Livewire::test(GuardianTable::class)
        ->call('enable', $guardian->id)
        ->assertDispatched('success');

    expect($guardian->refresh()->status)->toBe(Guardian::ACTIVE)
        ->and($guardian->password)->not->toBeNull();
});

it('locks a disabled parent out of the portal API', function (): void {
    $guardian = $this->student->guardians->first();
    $guardian->forceFill(['password' => 'secret-password'])->save();
    $login = fn () => $this->withoutToken()->postJson($this->world->url('/api/v1/parent/login'), ['login' => $guardian->mobile, 'password' => 'secret-password']);

    $token = $login()->assertOk()->json('data.token');

    (new SetStatusAction())->execute($guardian->id, Guardian::DISABLED, $this->world->user->id);
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson($this->world->url('/api/v1/parent/students'))->assertUnauthorized();
    $login()->assertStatus(422);
});

it('leaves registrations waiting for approval to the registrations screen', function (): void {
    $pending = Guardian::create(['name' => 'Form Parent', 'mobile' => '70004444', 'status' => Guardian::PENDING]);

    Livewire::test(GuardianTable::class)
        ->call('disable', $pending->id)
        ->assertDispatched('error');

    expect($pending->refresh()->status)->toBe(Guardian::PENDING);
});

it('refuses to disable a parent without the permission', function (): void {
    $guardian = $this->student->guardians->first();
    $this->world->user->revokePermissionTo('student guardian.disable');

    Livewire::test(GuardianTable::class)
        ->assertDontSee('fa-ban')
        ->call('disable', $guardian->id)
        ->assertForbidden();

    expect($guardian->refresh()->status)->toBe(Guardian::ACTIVE);
});

it('records an office top-up and a deduction on the card', function (): void {
    $balance = fn () => (new GetBalanceAction())->execute($this->student->id);

    Livewire::test(TopupModal::class, ['account_id' => $this->student->id])
        ->set('amount', '75')
        ->set('payment_account_id', (string) $this->world->cashAccountId)
        ->set('reason', 'Cash from parent at the office')
        ->call('record')
        ->assertDispatched('success')
        // The modal closes on this event, and the form is ready for the next entry.
        ->assertDispatched('student-topup-saved')
        ->assertSet('amount', '')
        ->assertSet('direction', 'add');

    expect($balance())->toBe(75.0)
        // The money is in the till account, and the card's statement says why.
        ->and(JournalEntry::where('account_id', $this->world->cashAccountId)->where('source', 'student_topup')->sum('debit'))->toEqual(75)
        ->and(JournalEntry::where('account_id', $this->student->id)->value('remarks'))->toContain('Cash from parent at the office');

    Livewire::test(TopupModal::class, ['account_id' => $this->student->id])
        ->set('direction', 'deduct')
        ->set('amount', '25')
        ->set('payment_account_id', (string) $this->world->cashAccountId)
        ->set('reason', 'Balance paid back, student left')
        ->call('record')
        ->assertDispatched('success');

    expect($balance())->toBe(50.0);

    $rows = (new ListTopupsAction())->execute($this->student->id);
    expect($rows)->toHaveCount(2)
        ->and($rows[0]['channel'])->toBe('Office')
        ->and($rows[0]['amount'])->toBe(-25.0)
        ->and($rows[0]['by'])->toBe($this->world->user->name);
});

it('will not deduct more than the card holds, or accept a blank reason', function (): void {
    Livewire::test(TopupModal::class, ['account_id' => $this->student->id])
        ->set('direction', 'deduct')
        ->set('amount', '10')
        ->set('payment_account_id', (string) $this->world->cashAccountId)
        ->set('reason', 'Refund')
        ->call('record')
        ->assertDispatched('error');

    Livewire::test(TopupModal::class, ['account_id' => $this->student->id])
        ->set('amount', '10')
        ->set('payment_account_id', (string) $this->world->cashAccountId)
        ->set('reason', '  ')
        ->call('record')
        ->assertDispatched('error');

    expect((new GetBalanceAction())->execute($this->student->id))->toBe(0.0);
});

it('stores, replaces and removes the parent portal logo', function (): void {
    Storage::fake('public');

    $component = Livewire::test(StudentConfiguration::class)
        ->set('portal_logo_file', UploadedFile::fake()->image('caterer.png', 400, 120))
        ->call('save')
        ->assertHasNoErrors();

    $first = StudentSettings::current()->portalLogo;
    expect($first)->toStartWith('parent_portal/')
        ->and($component->get('portal_logo'))->toBe($first)
        ->and(StudentSettings::current()->portalLogoUrl())->toEndWith('/storage/'.$first);
    Storage::disk('public')->assertExists($first);

    $component->set('portal_logo_file', UploadedFile::fake()->image('caterer-2.png', 400, 120))->call('save')->assertHasNoErrors();
    $second = StudentSettings::current()->portalLogo;
    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $component->call('removePortalLogo')->call('save')->assertHasNoErrors();
    expect(StudentSettings::current()->portalLogo)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

it('keeps the parent portal logo when other settings are saved', function (): void {
    Storage::fake('public');

    Livewire::test(StudentConfiguration::class)
        ->set('portal_logo_file', UploadedFile::fake()->image('caterer.png', 400, 120))
        ->call('save');
    $logo = StudentSettings::current()->portalLogo;

    Livewire::test(StudentConfiguration::class)
        ->set('overdraft_limit', 15)
        ->call('save')
        ->assertHasNoErrors();

    expect(StudentSettings::current()->portalLogo)->toBe($logo);
    Storage::disk('public')->assertExists($logo);
});

it('stores, replaces and removes the registration background photo', function (): void {
    Storage::fake('public');

    $component = Livewire::test(StudentConfiguration::class)
        ->set('registration_photo_file', UploadedFile::fake()->image('cafe.jpg', 1920, 1080))
        ->call('save')
        ->assertHasNoErrors();

    $first = StudentSettings::current()->registrationPhoto;
    expect($first)->toStartWith('parent_portal/')
        ->and($component->get('registration_photo'))->toBe($first)
        ->and(StudentSettings::current()->registrationPhotoUrl())->toEndWith('/storage/'.$first)
        ->and(StudentSettings::current()->portalLogo)->toBeNull();
    Storage::disk('public')->assertExists($first);

    $component->set('registration_photo_file', UploadedFile::fake()->image('cafe-2.jpg', 1920, 1080))->call('save')->assertHasNoErrors();
    $second = StudentSettings::current()->registrationPhoto;
    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $component->call('removeRegistrationPhoto')->call('save')->assertHasNoErrors();
    expect(StudentSettings::current()->registrationPhoto)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

it('keeps the logo when only the registration background changes', function (): void {
    Storage::fake('public');

    $component = Livewire::test(StudentConfiguration::class)
        ->set('portal_logo_file', UploadedFile::fake()->image('caterer.png', 400, 120))
        ->call('save');
    $logo = StudentSettings::current()->portalLogo;

    $component->set('registration_photo_file', UploadedFile::fake()->image('cafe.jpg', 1920, 1080))->call('save')->assertHasNoErrors();

    expect(StudentSettings::current()->portalLogo)->toBe($logo)
        ->and(StudentSettings::current()->registrationPhoto)->not->toBeNull();
    Storage::disk('public')->assertExists($logo);
});

it('rejects a registration background that is not an image or is too large', function (): void {
    Storage::fake('public');

    Livewire::test(StudentConfiguration::class)
        ->set('registration_photo_file', UploadedFile::fake()->create('cafe.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['registration_photo_file']);

    Livewire::test(StudentConfiguration::class)
        ->set('registration_photo_file', UploadedFile::fake()->image('huge.jpg')->size(5000))
        ->call('save')
        ->assertHasErrors(['registration_photo_file' => 'max']);

    expect(StudentSettings::current()->registrationPhoto)->toBeNull();
});

it('rejects a parent portal logo that is not an image', function (): void {
    Storage::fake('public');

    Livewire::test(StudentConfiguration::class)
        ->set('portal_logo_file', UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['portal_logo_file']);

    expect(StudentSettings::current()->portalLogo)->toBeNull();
});

it('saves the student card and QPay settings', function (): void {
    Livewire::test(StudentConfiguration::class)
        ->set('overdraft_limit', 25)
        ->set('topup_min', 20)
        ->set('topup_max', 500)
        ->set('portal_url', 'https://parents.school.test')
        ->call('save')
        ->assertDispatched('success')
        ->assertDispatched('student-status', statuses: [
            'card' => ['text' => 'Top-up 20–500', 'tone' => 'info'],
            'portal' => ['text' => 'Registration closed', 'tone' => 'off'],
            'canteen' => ['text' => 'Off', 'tone' => 'off'],
        ]);

    expect(StudentSettings::current()->overdraftLimit)->toBe(25.0)
        ->and(StudentSettings::current()->portalLink('set-password/abc'))->toBe('https://parents.school.test/#/set-password/abc');

    $bank = $this->world->addPaymentMethod('QPay Bank');
    Livewire::test(QPayPayments::class)
        ->set('enabled', true)
        ->set('bank_id', 'QIB')
        ->set('merchant_id', 'M123')
        ->set('secret_key', 'super-secret')
        ->set('payment_account_id', (string) $bank)
        ->set('user_id', (string) $this->world->user->id)
        ->call('save')
        ->assertDispatched('success')
        ->assertDispatched('student-status', statuses: ['qpay' => ['text' => 'On · Staging', 'tone' => 'test']])
        ->assertDontSee('super-secret');

    $settings = QPaySettings::current();
    expect($settings->isReady())->toBeTrue()
        ->and($settings->secretKey)->toBe('super-secret')
        ->and(\App\Models\Configuration::where('key', QPaySettings::SECRET_KEY)->value('value'))->not->toContain('super-secret');
});

it('shows the student card settings as one tabbed panel with a status per pane', function (): void {
    $this->view('settings.student-cards')
        ->assertSeeInOrder(['Card', 'Parent Portal', 'Canteen', 'Debit · QPay', 'Credit · MPGS'], false)
        ->assertSee('Top-up', false)
        ->assertSee("x-show=\"pane === 'portal'\"", false)
        ->assertSee("x-show=\"pane === 'qpay'\"", false)
        ->assertSee("x-show=\"pane === 'mpgs'\"", false);
});

it('imports students with both parents and updates by admission number', function (): void {
    $rows = collect([
        collect(['admission_no' => 'ADM-9001', 'name' => 'Lina Omar', 'grade' => 'Grade 3', 'section' => 'A', 'status' => 'active',
            'parent_name' => 'Omar Said', 'parent_mobile' => '33112233', 'parent_email' => 'omar@example.com', 'parent_relation' => 'father',
            'second_parent_name' => 'Huda Ali', 'second_parent_mobile' => '33445566', 'second_parent_relation' => 'mother']),
        collect(['admission_no' => $this->student->studentDetail->admission_no, 'name' => 'Sara Ahmed', 'grade' => 'Grade 6', 'status' => 'active']),
        collect(['admission_no' => '', 'name' => 'No Admission']),
    ]);

    $import = new StudentImport($this->world->user->id, 3, 'update');
    $import->collection($rows);

    $lina = Account::student()->where('name', 'Lina Omar')->sole();
    expect($import->created)->toBe(1)
        ->and($import->updated)->toBe(1)
        ->and($import->errors)->toHaveCount(1)
        ->and($lina->guardians()->count())->toBe(2)
        ->and($lina->guardians()->wherePivot('is_primary', true)->value('guardians.name'))->toBe('Omar Said')
        ->and(StudentDetail::where('account_id', $this->student->id)->value('grade'))->toBe('Grade 6')
        // An update with no parent columns leaves the parents alone.
        ->and($this->student->guardians()->count())->toBe(1);
});

it('exports students with the import template columns', function (): void {
    // The file name carries a timestamp; freeze the clock so it cannot tick between the call and the assertion.
    $this->freezeTime();
    Excel::fake();

    Livewire::test(Table::class)->call('export');

    Excel::assertDownloaded('students_'.now()->timestamp.'.xlsx', fn (StudentExport $export) => $export->filters['status'] === 'active');
});

it('exports parents with the on-screen filters and their students', function (): void {
    $this->freezeTime();
    Excel::fake();

    Livewire::test(GuardianTable::class)
        ->set('search', 'Sara')
        ->call('export');

    Excel::assertDownloaded('parents_'.now()->timestamp.'.xlsx', fn (GuardianExport $export) => $export->filters === ['search' => 'Sara', 'status' => 'active']);

    $export = new GuardianExport(['search' => 'Sara Ahmed', 'status' => '']);
    $guardian = $export->query()->get()->firstWhere('name', 'Ahmed Saleh');
    $row = $export->map($guardian);

    expect($row[0])->toBe('Ahmed Saleh')
        ->and($row[8])->toBe(1)
        ->and($row[9])->toContain('Sara Ahmed')
        ->and($row[10])->toBe($this->student->studentDetail->admission_no)
        ->and(new GuardianExport(['search' => 'nobody-matches'])->query()->count())->toBe(0);
});

it('refuses the parents export without the export ability', function (): void {
    $this->world->user->revokePermissionTo('student guardian.export');

    Livewire::test(GuardianTable::class)
        ->assertDontSee('Export to Excel')
        ->call('export')
        ->assertForbidden();
});
