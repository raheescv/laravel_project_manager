<?php

use App\Models\Configuration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\PosWorld;

/**
 * The mobile receipt header logo: GET /settings/sale says whether to print it
 * (and a version to cache on), GET /settings/logo streams the image bytes.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    Storage::fake('public');
});

it('streams the uploaded company logo as image bytes', function (): void {
    $stored = UploadedFile::fake()->image('logo.png', 40, 20)->store('company_image', 'public');
    $logoUrl = "https://tenant.example.com/storage/{$stored}";
    Configuration::updateOrCreate(['key' => 'logo'], ['value' => $logoUrl]);
    Configuration::updateOrCreate(['key' => 'enable_logo_in_print'], ['value' => 'yes']);

    Sanctum::actingAs($this->world->user);

    $this->getJson($this->world->url('/api/v1/settings/sale'))
        ->assertSuccessful()
        ->assertJsonPath('data.print.show_logo', true)
        ->assertJsonPath('data.print.logo_version', $logoUrl);

    $response = $this->get($this->world->url('/api/v1/settings/logo'), ['Accept' => 'application/pdf']);

    $response->assertSuccessful()->assertHeader('Content-Type', 'image/png');
    expect(substr(file_get_contents($response->baseResponse->getFile()->getPathname()), 0, 4))->toBe("\x89PNG");
});
