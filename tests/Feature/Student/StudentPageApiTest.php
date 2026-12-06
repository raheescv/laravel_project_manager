<?php

use App\Actions\Student\GetBalanceAction;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\StudentDetail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * The app's Students page: list students with their card balance, open one
 * (card, guardians, statement), and record a top-up or deduction at the counter
 * through the same ledger posting as the web "Record top-up".
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    StudentWorld::enableSchool($this->world);
    $this->student = StudentWorld::enrol($this->world);
    StudentWorld::topUp($this->world, $this->student, 30);
    Sanctum::actingAs($this->world->user);
});

function grantStudentPermissions(PosWorld $world, string ...$names): void
{
    foreach ($names as $name) {
        $world->user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
}

function topupPayload(PosWorld $world, array $overrides = []): array
{
    return array_merge([
        'direction' => 'add',
        'amount' => 25,
        'paymentMethodId' => $world->cashAccountId,
        'reason' => 'Cash at the office',
        'branch_id' => $world->branch->id,
    ], $overrides);
}

it('needs student.view to list or open students', function (): void {
    $this->getJson($this->world->url('/api/v1/students/list'))->assertForbidden();
    $this->getJson($this->world->url("/api/v1/students/{$this->student->id}"))->assertForbidden();
    $this->getJson($this->world->url("/api/v1/students/{$this->student->id}/statement"))->assertForbidden();
});

it('lists students paginated with balance and the filter values', function (): void {
    grantStudentPermissions($this->world, 'student.view');
    StudentWorld::enrol($this->world, ['name' => 'Omar Ali', 'grade' => 'Grade 6', 'section' => 'A', 'card_uid' => null, 'guardians' => []]);
    StudentWorld::enrol($this->world, ['name' => 'Left School', 'status' => 'inactive', 'card_uid' => null, 'guardians' => []]);

    $this->getJson($this->world->url('/api/v1/students/list?status=active&per_page=1'))
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.last_page', 2)
        ->assertJsonPath('data.rows.0.name', 'Omar Ali')
        ->assertJsonPath('data.rows.0.balance', 0)
        ->assertJsonPath('data.grades', ['Grade 5', 'Grade 6']);

    $this->getJson($this->world->url('/api/v1/students/list?card_status=active'))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.rows.0.account_id', $this->student->id)
        ->assertJsonPath('data.rows.0.balance', 30)
        ->assertJsonPath('data.rows.0.card_uid', '04A21B9C');

    $this->getJson($this->world->url('/api/v1/students/list?search=Left'))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.rows.0.status', 'inactive');
});

it('opens a student with card summary, guardians and top-up methods', function (): void {
    grantStudentPermissions($this->world, 'student.view');

    $this->getJson($this->world->url("/api/v1/students/{$this->student->id}"))
        ->assertOk()
        ->assertJsonPath('data.name', 'Sara Ahmed')
        ->assertJsonPath('data.balance', 30)
        ->assertJsonPath('data.guardians.0.name', 'Ahmed Saleh')
        ->assertJsonPath('data.guardians.0.relation', 'father')
        ->assertJsonPath('data.topup_methods', [['id' => $this->world->cashAccountId, 'name' => 'Cash']]);
});

it('is a 404 for an account that is not a student', function (): void {
    grantStudentPermissions($this->world, 'student.view');

    $this->getJson($this->world->url("/api/v1/students/{$this->world->cashAccountId}"))->assertNotFound();
    $this->getJson($this->world->url("/api/v1/students/{$this->world->cashAccountId}/statement"))->assertNotFound();
});

it('returns the card statement with running balance', function (): void {
    grantStudentPermissions($this->world, 'student.view');

    $this->getJson($this->world->url("/api/v1/students/{$this->student->id}/statement"))
        ->assertOk()
        ->assertJsonPath('data.opening', 0)
        ->assertJsonPath('data.closing', 30)
        ->assertJsonPath('data.rows.0.type', 'Top-up')
        ->assertJsonPath('data.rows.0.credit', 30)
        ->assertJsonPath('data.rows.0.balance', 30);
});

it('records a top-up from the app on the requested branch', function (): void {
    grantStudentPermissions($this->world, 'student.view', 'student topup.create');

    $this->postJson($this->world->url("/api/v1/students/{$this->student->id}/topup"), topupPayload($this->world))
        ->assertOk()
        ->assertJsonPath('message', 'Top-up recorded')
        ->assertJsonPath('data.balance', 55);

    $entry = JournalEntry::where('account_id', $this->student->id)->where('model', 'StudentManualEntry')->sole();
    expect((float) $entry->credit)->toBe(25.0)
        ->and($entry->remarks)->toBe('Card top-up: Cash at the office')
        ->and((int) $entry->journal->branch_id)->toBe($this->world->branch->id);
});

it('refuses the same top-up twice in a row', function (): void {
    grantStudentPermissions($this->world, 'student topup.create');

    $this->postJson($this->world->url("/api/v1/students/{$this->student->id}/topup"), topupPayload($this->world))->assertOk();
    $this->postJson($this->world->url("/api/v1/students/{$this->student->id}/topup"), topupPayload($this->world))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    expect((new GetBalanceAction())->execute($this->student->id))->toBe(55.0);
});

it('gates top-up and deduction on their own permissions', function (): void {
    $url = $this->world->url("/api/v1/students/{$this->student->id}/topup");

    $this->postJson($url, topupPayload($this->world))->assertForbidden();

    grantStudentPermissions($this->world, 'student topup.create');
    $this->postJson($url, topupPayload($this->world, ['direction' => 'deduct', 'amount' => 5]))->assertForbidden();

    grantStudentPermissions($this->world, 'student topup.refund');
    $this->postJson($url, topupPayload($this->world, ['direction' => 'deduct', 'amount' => 5]))
        ->assertOk()
        ->assertJsonPath('data.balance', 25);
});

it('will not deduct more than the card holds or take an unconfigured method', function (array $overrides, string $message): void {
    grantStudentPermissions($this->world, 'student topup.create', 'student topup.refund');

    $response = $this->postJson($this->world->url("/api/v1/students/{$this->student->id}/topup"), topupPayload($this->world, $overrides))
        ->assertUnprocessable();

    expect($response->json('message'))->toContain($message)
        ->and((new GetBalanceAction())->execute($this->student->id))->toBe(30.0);
})->with([
    'over balance' => [['direction' => 'deduct', 'amount' => 40], 'cannot be taken off'],
    'wallet as method' => [fn () => ['paymentMethodId' => Account::idBySlug('student_card')], 'configured payment methods'],
]);

it('validates the top-up payload', function (): void {
    grantStudentPermissions($this->world, 'student topup.create');

    $this->postJson($this->world->url("/api/v1/students/{$this->student->id}/topup"), topupPayload($this->world, ['amount' => 0, 'reason' => '']))
        ->assertUnprocessable();

    expect(StudentDetail::where('account_id', $this->student->id)->exists())->toBeTrue()
        ->and((new GetBalanceAction())->execute($this->student->id))->toBe(30.0);
});

function studentPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Lina Hassan',
        'admissionNo' => 'ADM-7781',
        'gender' => 'female',
        'dob' => '2016-04-12',
        'grade' => 'Grade 3',
        'section' => 'A',
        'status' => 'active',
        'mobile' => '',
        'email' => '',
        'idNo' => '',
        'guardians' => [
            ['name' => 'Hassan Ali', 'mobile' => '55998877', 'relation' => 'father', 'isPrimary' => true],
            ['name' => 'Mariam Saleh', 'mobile' => '55887766', 'relation' => 'mother', 'isPrimary' => false],
        ],
    ], $overrides);
}

it('gates add, edit and delete on their own permissions', function (): void {
    $this->postJson($this->world->url('/api/v1/students'), studentPayload())->assertForbidden();
    $this->putJson($this->world->url("/api/v1/students/{$this->student->id}"), studentPayload())->assertForbidden();
    $this->deleteJson($this->world->url("/api/v1/students/{$this->student->id}"))->assertForbidden();

    expect(StudentDetail::where('admission_no', 'ADM-7781')->exists())->toBeFalse()
        ->and(Account::student()->whereKey($this->student->id)->exists())->toBeTrue();
});

it('adds a student with parents on the app branch', function (): void {
    grantStudentPermissions($this->world, 'student.create');

    $response = $this->postJson($this->world->url('/api/v1/students'), studentPayload(['branch_id' => $this->world->branch->id]))
        ->assertCreated()
        ->assertJsonPath('message', 'Successfully Created Student')
        ->assertJsonPath('data.name', 'Lina Hassan')
        ->assertJsonPath('data.admission_no', 'ADM-7781')
        ->assertJsonPath('data.gender', 'female')
        ->assertJsonPath('data.dob', '2016-04-12')
        ->assertJsonPath('data.balance', 0)
        ->assertJsonCount(2, 'data.guardians');

    $detail = StudentDetail::where('account_id', $response->json('data.account_id'))->sole();
    expect($detail->branch_id)->toBe($this->world->branch->id)
        ->and($detail->card_uid)->toBeNull();
});

it('refuses a second student with the same admission number', function (): void {
    grantStudentPermissions($this->world, 'student.create');
    $taken = StudentDetail::where('account_id', $this->student->id)->value('admission_no');

    $this->postJson($this->world->url('/api/v1/students'), studentPayload(['admissionNo' => $taken]))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    expect(Account::student()->where('name', 'Lina Hassan')->exists())->toBeFalse();
});

it('validates the student form', function (array $overrides): void {
    grantStudentPermissions($this->world, 'student.create');

    $this->postJson($this->world->url('/api/v1/students'), studentPayload($overrides))->assertUnprocessable();
})->with([
    'no name' => [['name' => '']],
    'no admission no' => [['admissionNo' => '']],
    'unknown gender' => [['gender' => 'other']],
    'parent with no mobile' => [['guardians' => [['name' => 'Hassan', 'mobile' => '', 'relation' => 'father']]]],
]);

it('edits a student and keeps their card and balance', function (): void {
    grantStudentPermissions($this->world, 'student.edit');

    $this->putJson($this->world->url("/api/v1/students/{$this->student->id}"), studentPayload([
        'name' => 'Sara A. Ahmed',
        'admissionNo' => StudentDetail::where('account_id', $this->student->id)->value('admission_no'),
        'status' => 'inactive',
        'guardians' => [['name' => 'Ahmed Saleh', 'mobile' => '55123456', 'relation' => 'father', 'isPrimary' => true]],
    ]))
        ->assertOk()
        ->assertJsonPath('data.name', 'Sara A. Ahmed')
        ->assertJsonPath('data.status', 'inactive')
        ->assertJsonPath('data.card_uid', '04A21B9C')
        ->assertJsonPath('data.balance', 30)
        ->assertJsonCount(1, 'data.guardians');
});

it('an edit that leaves out status and contact keeps them, and a new student is active', function (): void {
    grantStudentPermissions($this->world, 'student.create', 'student.edit');
    StudentDetail::where('account_id', $this->student->id)->update(['status' => 'graduated']);
    $this->student->update(['mobile' => '55443322', 'id_no' => '29563400111', 'description' => 'Allergic to nuts']);

    $payload = array_diff_key(studentPayload([
        'name' => 'Sara A. Ahmed',
        'admissionNo' => StudentDetail::where('account_id', $this->student->id)->value('admission_no'),
    ]), array_flip(['status', 'mobile', 'email', 'idNo', 'description']));

    $this->putJson($this->world->url("/api/v1/students/{$this->student->id}"), $payload)
        ->assertOk()
        ->assertJsonPath('data.status', 'graduated')
        ->assertJsonPath('data.mobile', '55443322')
        ->assertJsonPath('data.id_no', '29563400111')
        ->assertJsonPath('data.description', 'Allergic to nuts');

    $this->postJson($this->world->url('/api/v1/students'), array_merge($payload, ['admissionNo' => 'ADM-9001']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'active');
});

it('is a 404 when editing or deleting an account that is not a student', function (): void {
    grantStudentPermissions($this->world, 'student.edit', 'student.delete');

    $this->putJson($this->world->url("/api/v1/students/{$this->world->cashAccountId}"), studentPayload())->assertNotFound();
    $this->deleteJson($this->world->url("/api/v1/students/{$this->world->cashAccountId}"))->assertNotFound();
});

it('deletes a student enrolled by mistake but not one with card transactions', function (): void {
    grantStudentPermissions($this->world, 'student.delete');
    $mistake = StudentWorld::enrol($this->world, ['name' => 'Wrong Entry', 'card_uid' => null, 'guardians' => []]);

    $this->deleteJson($this->world->url("/api/v1/students/{$mistake->id}"))
        ->assertOk()
        ->assertJsonPath('data.account_id', $mistake->id);
    expect(Account::student()->whereKey($mistake->id)->exists())->toBeFalse();

    // Sara has a top-up on her card: refused without "delete with transactions".
    $this->deleteJson($this->world->url("/api/v1/students/{$this->student->id}"))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);
    expect(Account::student()->whereKey($this->student->id)->exists())->toBeTrue();

    grantStudentPermissions($this->world, 'student.delete with transactions');
    $this->deleteJson($this->world->url("/api/v1/students/{$this->student->id}"))->assertOk();
    expect(Account::student()->whereKey($this->student->id)->exists())->toBeFalse();
});
