<?php

use App\Http\Controllers\KitchenProductionController;
use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Route;

// Kitchen Production: daily batches of food made in the kitchen, added to the branch stock.
Route::middleware(['auth', EnsureModuleEnabled::class.':'.ModuleAccess::KITCHEN_PRODUCTION])->group(function (): void {
    Route::name('kitchen-production::')->prefix('kitchen-production')->controller(KitchenProductionController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('kitchen production.view');
        Route::get('create', 'page')->name('create')->can('kitchen production.create')->middleware(EnsureBranchSelected::class);
        Route::get('edit/{id}', 'page')->whereNumber('id')->name('edit')->can('kitchen production.edit')->middleware(EnsureBranchSelected::class);
        Route::get('view/{id}', 'view')->whereNumber('id')->name('view')->can('kitchen production.view');
        Route::get('print/{id}', 'print')->whereNumber('id')->name('print')->can('kitchen production.print');
        Route::get('products', 'products')->name('products')->can('kitchen production.view');
        Route::post('', 'store')->name('store')->can('kitchen production.create');
        Route::put('{id}', 'update')->whereNumber('id')->name('update')->can('kitchen production.edit');
    });
});
