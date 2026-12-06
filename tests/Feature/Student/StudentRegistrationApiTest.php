<?php

use App\Mail\AppointmentMail;
use App\Models\Branch;
use App\Models\Configuration;
use App\Models\Guardian;
use App\Models\StudentDetail;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;
use Tests\Support\StudentWorld;

/**
 * The app's Registrations inbox: families from the public registration form,
 * approved (children active, new parent invited) or rejected from the till.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    StudentWorld::enableSchool($this->world);
    $this->world->branch->update(['exclude_from_showcase' => true]);
    $this->doha = Branch::create(['tenant_id' => $this->world->tenant->id, 'name' => 'AIA - Doha', 'code' => 'AIAD']);
    Configuration::updateOrCreate(
        ['tenant_id' => $this->world->tenant->id, 'key' => StudentSettings::KEY],
        ['value' => json_encode(['registration_enabled' => true, 'registration_auto_approve' => false])],
    );
    $this->storeUrl = $this->world->url(route('api.v1.parent.registration.store', [], false));
});

function registerFamily(array $overrides = []): Guardian
{
    test()->postJson(test()->storeUrl, array_replace_recursive([
        'school' => test()->doha->id,
        'parent' => ['name' => 'Mohammed Rahman', 'qid' => '28463401234', 'phone' => '55123344', 'email' => 'mohammed@example.com'],
        'students' => [
            ['name' => 'Aisha Rahman', 'qid' => '31563401287', 'class' => '5', 'div' => 'B', 'reg' => 'REG-0187'],
        ],
    ], $overrides))->assertCreated();

    return Guardian::where('mobile', $overrides['parent']['phone'] ?? '55123344')->sole();
}

function grantRegistrationPermissions(PosWorld $world, string ...$names): void
{
    foreach ($names as $name) {
        $world->user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
    }
}

it('needs the registration permissions', function (): void {
    $parent = registerFamily();
    Sanctum::actingAs($this->world->user);

    $this->getJson($this->world->url('/api/v1/students/registrations'))->assertForbidden();

    grantRegistrationPermissions($this->world, 'student registration.view');
    $this->getJson($this->world->url('/api/v1/students/registrations'))->assertOk();
    $this->postJson($this->world->url("/api/v1/students/registrations/{$parent->id}/approve"))->assertForbidden();
    $this->postJson($this->world->url("/api/v1/students/registrations/{$parent->id}/reject"))->assertForbidden();

    expect(StudentDetail::where('status', StudentDetail::PENDING)->count())->toBe(1);
});

it('lists waiting families with their children, counts and schools', function (): void {
    registerFamily();
    registerFamily(['parent' => ['name' => 'Fatima Noor', 'phone' => '55999000', 'email' => 'fatima@example.com', 'qid' => '28463409999'], 'students' => [['name' => 'Omar Noor', 'reg' => 'REG-0999', 'qid' => '31563409999']]]);
    Sanctum::actingAs($this->world->user);
    grantRegistrationPermissions($this->world, 'student registration.view');

    $this->getJson($this->world->url('/api/v1/students/registrations'))
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.stats', ['families' => 2, 'students' => 2, 'existing' => 0])
        ->assertJsonPath('data.schools', [['id' => $this->doha->id, 'name' => 'AIA - Doha', 'count' => 2]]);

    $this->getJson($this->world->url('/api/v1/students/registrations?search=Aisha'))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.rows.0.name', 'Mohammed Rahman')
        ->assertJsonPath('data.rows.0.is_new_parent', true)
        ->assertJsonPath('data.rows.0.students.0.name', 'Aisha Rahman')
        ->assertJsonPath('data.rows.0.students.0.admission_no', 'REG-0187')
        ->assertJsonPath('data.rows.0.students.0.school', 'AIA - Doha');

    $this->getJson($this->world->url('/api/v1/students/registrations?parent_type=existing'))
        ->assertOk()
        ->assertJsonPath('data.total', 0);
});

it('approves a family and invites the new parent', function (): void {
    Mail::fake();
    $parent = registerFamily();
    Sanctum::actingAs($this->world->user);
    grantRegistrationPermissions($this->world, 'student registration.approve');

    $this->postJson($this->world->url("/api/v1/students/registrations/{$parent->id}/approve"))
        ->assertOk()
        ->assertJsonPath('data.guardian_id', $parent->id)
        ->assertJsonPath('data.delivered', true)
        ->assertJsonPath('data.message', fn (string $message) => str_starts_with($message, 'Student added.'));

    expect(StudentDetail::where('status', 'active')->count())->toBe(1)
        ->and($parent->fresh()->status)->toBe(Guardian::ACTIVE);
    Mail::assertSent(AppointmentMail::class, fn ($mail) => $mail->hasTo('mohammed@example.com'));

    // Already handled: nothing left to approve.
    $this->postJson($this->world->url("/api/v1/students/registrations/{$parent->id}/approve"))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This registration has already been handled.');
});

it('rejects a family and removes what the form created', function (): void {
    $parent = registerFamily();
    Sanctum::actingAs($this->world->user);
    grantRegistrationPermissions($this->world, 'student registration.approve');

    $this->postJson($this->world->url("/api/v1/students/registrations/{$parent->id}/reject"))
        ->assertOk()
        ->assertJsonPath('message', 'Registration rejected');

    expect(StudentDetail::where('admission_no', 'REG-0187')->exists())->toBeFalse()
        ->and(Guardian::whereKey($parent->id)->exists())->toBeFalse();
});

it('is a 404 for a parent that does not exist', function (): void {
    Sanctum::actingAs($this->world->user);
    grantRegistrationPermissions($this->world, 'student registration.approve');

    $this->postJson($this->world->url('/api/v1/students/registrations/999999/approve'))->assertNotFound();
    $this->postJson($this->world->url('/api/v1/students/registrations/999999/reject'))->assertNotFound();
});
