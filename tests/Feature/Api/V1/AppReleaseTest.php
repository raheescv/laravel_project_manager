<?php

use App\Models\Tenant;
use App\Services\AppReleaseService;
use Illuminate\Support\Facades\Storage;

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
