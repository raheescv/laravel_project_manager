<?php

use App\Livewire\Settings\SmtpConfiguration;
use App\Models\Configuration;
use App\Models\Tenant;
use App\Services\TenantService;
use App\Support\Mail\SmtpSettings;
use App\Support\Mail\TenantMailManager;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\Support\PosWorld;

/**
 * Settings → System → Email (SMTP). Each tenant can send its emails through its
 * own mail server; the password must never be readable or rendered back, and no
 * tenant may ever send through another tenant's server.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();

    $this->world->user->givePermissionTo(Permission::firstOrCreate([
        'name' => 'configuration.settings',
        'guard_name' => 'web',
    ]));

    $this->actingAs($this->world->user);
});

function saveTenantSmtp(int $tenantId, string $host, string $from = 'info@example.com'): void
{
    Configuration::withoutTenant()->create([
        'tenant_id' => $tenantId,
        'key' => SmtpSettings::KEY,
        'value' => json_encode(['enabled' => true, 'host' => $host, 'port' => 587, 'encryption' => 'tls', 'username' => $from, 'from_address' => $from, 'from_name' => 'Shop']),
    ]);
}

function defaultMailerHost(): ?string
{
    $transport = app('mail.manager')->mailer()->getSymfonyTransport();

    return $transport instanceof EsmtpTransport ? $transport->getStream()->getHost() : null;
}

it('stores the password encrypted and never renders it back', function (): void {
    Livewire::test(SmtpConfiguration::class)
        ->assertOk()
        ->assertSee('Outgoing mail server')
        ->set('enabled', true)
        ->set('host', 'smtp.office365.com')
        ->set('port', '587')
        ->set('encryption', 'tls')
        ->set('username', 'info@shop.com')
        ->set('password', 'Sup3rSecretPass')
        ->set('from_address', 'info@shop.com')
        ->set('from_name', 'Shop')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('success')
        ->assertSet('password', '')
        ->assertSet('saved_password_hint', '…ss')
        ->assertDontSee('Sup3rSecretPass');

    $settings = SmtpSettings::current();

    expect(Configuration::where('key', SmtpSettings::PASSWORD_KEY)->value('value'))->not->toContain('Sup3rSecretPass')
        ->and($settings->password)->toBe('Sup3rSecretPass')
        ->and($settings->host)->toBe('smtp.office365.com')
        ->and($settings->isReady())->toBeTrue();
});

it('keeps the saved password when the field is left blank', function (): void {
    Configuration::create(['key' => SmtpSettings::PASSWORD_KEY, 'value' => SmtpSettings::encryptSecret('keepMe123')]);

    Livewire::test(SmtpConfiguration::class)
        ->assertSet('saved_password_hint', '…23')
        ->set('enabled', true)
        ->set('host', 'mail.shop.com')
        ->set('from_address', 'info@shop.com')
        ->call('save')
        ->assertHasNoErrors();

    expect(SmtpSettings::current()->password)->toBe('keepMe123');
});

it('will not switch on without a server and From address', function (): void {
    Livewire::test(SmtpConfiguration::class)
        ->set('enabled', true)
        ->call('save')
        ->assertHasErrors(['host' => 'required_if', 'from_address' => 'required_if']);

    expect(Configuration::where('key', SmtpSettings::KEY)->exists())->toBeFalse();
});

it('refuses users without the settings permission', function (): void {
    $this->world->user->revokePermissionTo('configuration.settings');

    Livewire::test(SmtpConfiguration::class)
        ->set('host', 'mail.shop.com')
        ->call('save')
        ->assertForbidden();
});

it('sends through the tenant server only while it is switched on', function (): void {
    expect(app('mail.manager'))->toBeInstanceOf(TenantMailManager::class)
        ->and(defaultMailerHost())->toBeNull();

    saveTenantSmtp($this->world->tenant->id, 'smtp.tenant-one.test', 'hello@tenant-one.test');

    expect(defaultMailerHost())->toBe('smtp.tenant-one.test');

    Configuration::where('key', SmtpSettings::KEY)->update(['value' => json_encode(['enabled' => false, 'host' => 'smtp.tenant-one.test', 'from_address' => 'hello@tenant-one.test'])]);

    expect(defaultMailerHost())->toBeNull();
});

it('never sends through another tenant server', function (): void {
    $other = Tenant::factory()->create();
    saveTenantSmtp($other->id, 'smtp.other-tenant.test');

    expect(defaultMailerHost())->toBeNull();

    saveTenantSmtp($this->world->tenant->id, 'smtp.mine.test');
    expect(defaultMailerHost())->toBe('smtp.mine.test');

    app(TenantService::class)->setCurrentTenant($other);
    expect(defaultMailerHost())->toBe('smtp.other-tenant.test');
});

it('reports a test email that cannot be delivered', function (): void {
    Livewire::test(SmtpConfiguration::class)
        ->set('host', '127.0.0.1')
        ->set('port', '1')
        ->set('encryption', 'none')
        ->set('from_address', 'info@shop.com')
        ->set('test_to', 'me@shop.com')
        ->call('sendTest')
        ->assertHasNoErrors()
        ->assertDispatched('error');
});
