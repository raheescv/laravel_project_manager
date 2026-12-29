<?php

use App\Http\Controllers\Api\V1\PartnerUnitController;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\IdentifyTenant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Partner API (v1)
|--------------------------------------------------------------------------
|
| Read-only unit details for outside websites. GET routes only. Tokens are
| managed in Settings → API Clients; each opens only its chosen property groups
| and is refused on every other API (see AppServiceProvider).
|
*/

Route::prefix('v1/partner')
    ->name('api.v1.partner.')
    ->middleware([IdentifyTenant::class.':required', 'throttle:partner-api', AuthenticateApiClient::class])
    ->controller(PartnerUnitController::class)
    ->group(function (): void {
        Route::get('units', 'index')->name('units.index');
        Route::get('units/{id}', 'show')->whereNumber('id')->name('units.show');
    });
