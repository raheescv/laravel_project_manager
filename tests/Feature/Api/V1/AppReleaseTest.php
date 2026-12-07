<?php

use App\Models\Configuration;
use App\Models\Tenant;
use App\Services\AppReleaseService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * Releases are APK files copied (scp) into one dedicated folder on the server
 * (the app_releases disk). The newest version is served from a fixed link, and
 * the app asks for it to offer an update.
 */
beforeEach(function (): void {
    Storage::fake(AppReleaseService::DISK);
    cache()->flush();
    $this->tenant = Tenant::factory()->create();
});

function tenantUrl(Tenant $tenant, string $path): string
{
    return 'http://'.$tenant->subdomain.'.localhost'.$path;
}

function publishApk(string $fileName, string $contents = 'apk-bytes'): void
{
    Storage::disk(AppReleaseService::DISK)->put($fileName, $contents);
}

it('reports the highest version, not the newest file name alphabetically', function (): void {
    publishApk('orga-1.9.0.apk');
    publishApk('orga-1.10.0.apk', 'newest');
    publishApk('orga-1.10.0-sunmi.apk');
    publishApk('orga-1.10.0-sunmi.apk.idsig');
    publishApk('notes.txt');

    $response = $this->getJson(tenantUrl($this->tenant, '/api/v1/app/latest-version'));

    $response->assertSuccessful()
        ->assertJsonPath('data.version', '1.10.0')
        ->assertJsonPath('data.variant', null)
        ->assertJsonPath('data.file_name', 'orga-1.10.0.apk')
        ->assertJsonPath('data.size', strlen('newest'))
        ->assertJsonPath('data.sha256', hash('sha256', 'newest'));
    expect($response->json('data.download_url'))->toEndWith('/app/download');
});

it('keeps a device variant apart from the default build', function (): void {
    publishApk('orga-1.5.0.apk');
    publishApk('orga-1.4.0-sunmi.apk');

    $this->getJson(tenantUrl($this->tenant, '/api/v1/app/latest-version?variant=sunmi'))
        ->assertSuccessful()
        ->assertJsonPath('data.version', '1.4.0')
        ->assertJsonPath('data.variant', 'sunmi');
});

it('returns no release when nothing has been published', function (): void {
    $this->getJson(tenantUrl($this->tenant, '/api/v1/app/latest-version'))
        ->assertSuccessful()
        ->assertJsonPath('data', null);
});

it('downloads the newest apk with the android package type', function (): void {
    publishApk('orga-1.3.0.apk', 'old');
    publishApk('orga-1.4.0.apk', 'current');

    $response = $this->get(tenantUrl($this->tenant, '/app/download'));

    $response->assertSuccessful()
        ->assertHeader('Content-Type', AppReleaseService::MIME_TYPE)
        ->assertDownload('orga-1.4.0.apk');
    expect($response->streamedContent())->toBe('current');
});

it('serves the same release folder to every tenant on the server', function (): void {
    $other = Tenant::factory()->create();
    publishApk('qloud-2.0.0.apk', 'shared');

    expect($this->get(tenantUrl($this->tenant, '/app/download'))->streamedContent())->toBe('shared')
        ->and($this->get(tenantUrl($other, '/app/download'))->streamedContent())->toBe('shared');
});

it('downloads a device variant from its own link', function (): void {
    publishApk('orga-1.4.0.apk');
    publishApk('orga-1.4.0-sunmi.apk', 'sunmi-build');

    $response = $this->get(tenantUrl($this->tenant, '/app/download/sunmi'));

    $response->assertDownload('orga-1.4.0-sunmi.apk');
    expect($response->streamedContent())->toBe('sunmi-build');
});

it('answers 404 when no apk has been published', function (): void {
    $this->get(tenantUrl($this->tenant, '/app/download'))->assertNotFound();
});

/** A signed-in user on the Mobile App page, with or without its permission. */
function mobileAppPageUser(bool $allowed): PosWorld
{
    $world = PosWorld::create();
    if ($allowed) {
        $world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'mobile app.download', 'guard_name' => 'web']));
    }
    test()->actingAs($world->user);
    session(['branch_id' => $world->branch->id]);

    return $world;
}

it('shows the newest version, its QR code and the install steps on the Mobile App page', function (): void {
    publishApk('demo-1.4.0.apk');
    publishApk('demo-1.4.1.apk');
    $world = mobileAppPageUser(true);

    $this->get($world->url(route('mobile_app::index', absolute: false)))
        ->assertOk()
        ->assertSee('Version 1.4.1')
        ->assertDontSee('Version 1.4.0')
        ->assertSee('/app/download')
        ->assertSee('<svg', false)
        ->assertSee('Install on an Android phone')
        ->assertSee('Do not uninstall the old app first');
});

it('lists the Sunmi build separately when one is published', function (): void {
    publishApk('demo-1.4.1.apk');
    publishApk('demo-1.4.0-sunmi.apk');
    $world = mobileAppPageUser(true);

    $this->get($world->url(route('mobile_app::index', absolute: false)))
        ->assertOk()
        ->assertSee('Sunmi device')
        ->assertSee('/app/download/sunmi');
});

it('tells the user when nothing has been published yet', function (): void {
    $world = mobileAppPageUser(true);

    $this->get($world->url(route('mobile_app::index', absolute: false)))
        ->assertOk()
        ->assertSee('No app version has been published yet');
});

it('hides the Mobile App page from users without the permission', function (): void {
    $world = mobileAppPageUser(false);

    $this->get($world->url(route('mobile_app::index', absolute: false)))->assertForbidden();
});

it('treats a release folder that does not exist yet as nothing published', function (): void {
    $folder = storage_path('framework/testing/no-such-release-folder-'.uniqid());
    config(['filesystems.disks.'.AppReleaseService::DISK.'.root' => $folder]);
    Storage::forgetDisk(AppReleaseService::DISK);

    try {
        expect(app(AppReleaseService::class)->latest())->toBeNull();
    } finally {
        File::deleteDirectory($folder);
    }
});

it('opens the Mobile App page for a system that includes the module', function (): void {
    $world = mobileAppPageUser(true);
    Configuration::updateOrCreate(['tenant_id' => $world->tenant->id, 'key' => 'active_module'], ['value' => 'POS Module']);

    $this->get($world->url(route('mobile_app::index', absolute: false)))->assertOk();
    $this->get($world->url(route('dashboard', absolute: false)))->assertSee(route('mobile_app::index', absolute: false));
});

it('hides the Mobile App page and menu item for a system without the module', function (): void {
    $world = mobileAppPageUser(true);
    Configuration::updateOrCreate(['tenant_id' => $world->tenant->id, 'key' => 'active_module'], ['value' => 'Property Management Module']);

    $this->get($world->url(route('mobile_app::index', absolute: false)))->assertNotFound();
    $this->get($world->url(route('dashboard', absolute: false)))->assertDontSee(route('mobile_app::index', absolute: false));
});
