<?php

use App\Http\Controllers\AiImageController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\InventoryBarcodeUpdateController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryStockAdjustmentController;
use App\Http\Controllers\InventoryTransferController;
use App\Http\Controllers\QzTrayController;
use App\Http\Controllers\StockCheckController;
use App\Http\Middleware\EnsureBranchSelected;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::name('inventory::')->prefix('inventory')->group(function (): void {
        Route::get('', [InventoryController::class, 'index'])->name('index')->can('inventory.view');
        Route::get('search', [InventoryController::class, 'search'])->name('search')->can('inventory.product search')->middleware(EnsureBranchSelected::class);
        Route::get('stock-adjustment', [InventoryStockAdjustmentController::class, 'index'])->name('stock-adjustment')->can('inventory.stock adjustment');
        Route::get('employee-transfer', [InventoryController::class, 'employeeTransfer'])->name('employee-transfer')->can('inventory.transfer')->middleware(EnsureBranchSelected::class);
        Route::get('employee-holdings', [InventoryController::class, 'employeeHoldings'])->name('employee-holdings')->can('inventory.transfer')->middleware(EnsureBranchSelected::class);
        Route::post('stock-adjustment/items', [InventoryStockAdjustmentController::class, 'syncItems'])->name('stock-adjustment.items')->can('inventory.stock adjustment');
        Route::post('stock-adjustment/save', [InventoryStockAdjustmentController::class, 'save'])->name('stock-adjustment.save')->can('inventory.stock adjustment');
        Route::name('barcode-update::')->prefix('barcode-update')->controller(InventoryBarcodeUpdateController::class)->can('inventory.barcode update')->group(function (): void {
            Route::get('', 'index')->name('index');
            Route::get('items', 'items')->name('items');
            Route::post('items', 'syncItems')->name('items.sync');
            Route::post('generate', 'generate')->name('generate');
            Route::post('save', 'save')->name('save');
        });
        Route::name('product::')->prefix('product')->group(function (): void {
            Route::get('view/{id}', [InventoryController::class, 'view'])->name('view')->can('inventory.view');
            Route::get('list', [InventoryController::class, 'get'])->name('list');
            Route::get('getProduct', [InventoryController::class, 'getProduct'])->name('getProduct');
        });
        Route::name('transfer::')->prefix('transfer')->controller(InventoryTransferController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('inventory transfer.view');
            Route::get('create', 'page')->name('create')->can('inventory transfer.create');
            Route::get('request', 'requestPage')->name('request')->can('inventory transfer.create')->middleware(EnsureBranchSelected::class);
            Route::get('edit/{id}', 'page')->name('edit')->can('inventory transfer.edit');
            Route::get('view/{id}', 'view')->name('view')->can('inventory transfer.view');
            Route::get('print/{id}', 'print')->name('print');
            Route::get('list', 'get')->name('list');
        });
        // Barcode Routes
        Route::name('barcode::')->prefix('barcode')->group(function (): void {
            Route::get('print/{type?}/{id?}', [BarcodeController::class, 'print'])->name('print');
            Route::get('view/{id?}', [BarcodeController::class, 'print'])->name('view');
            Route::get('preview/{id?}', [BarcodeController::class, 'preview'])->name('preview');
            Route::get('configuration', [BarcodeController::class, 'configuration'])->name('configuration')->can('configuration.barcode');
            Route::get('configuration/{templateKey}', [BarcodeController::class, 'configurationEdit'])->name('configuration.edit')->can('configuration.barcode')->middleware(EnsureBranchSelected::class);
            Route::get('configuration/{templateKey}/data', [BarcodeController::class, 'configurationData'])->name('configuration.data')->can('configuration.barcode');
            Route::post('configuration/{templateKey}/save', [BarcodeController::class, 'saveConfigurationTemplate'])->name('configuration.save')->can('configuration.barcode');
            Route::post('configuration/{templateKey}/reset', [BarcodeController::class, 'resetConfigurationTemplate'])->name('configuration.reset')->can('configuration.barcode');
            Route::name('cart::')->prefix('cart')->group(function (): void {
                Route::get('', [BarcodeController::class, 'index'])->name('index')->can('inventory.barcode cart');
                Route::get('print', [BarcodeController::class, 'cartPrint'])->name('print');
            });
            // QZ Tray silent printing: the certificate it trusts, and signatures for its requests
            Route::name('qz::')->prefix('qz')->controller(QzTrayController::class)->group(function (): void {
                Route::get('certificate', 'certificate')->name('certificate');
                Route::post('sign', 'sign')->name('sign');
            });
        });
        // AI Image Generation routes
        Route::get('ai-image', [AiImageController::class, 'index'])->name('ai-image')->can('inventory.view');
        Route::post('ai-image/generate', [AiImageController::class, 'generate'])->name('ai-image.generate')->can('inventory.view');
        // Stock Check routes
        Route::name('stock-check::')->prefix('stock-check')->group(function (): void {
            Route::get('', [StockCheckController::class, 'index'])->name('index');
            Route::get('list', [StockCheckController::class, 'get'])->name('list');
            Route::post('create', [StockCheckController::class, 'store'])->name('create');
            Route::get('{id}', [StockCheckController::class, 'show'])->name('show');
            Route::get('{id}/detail', [StockCheckController::class, 'detail'])->name('detail');
            Route::put('{id}', [StockCheckController::class, 'update'])->name('update');
            Route::put('{id}/metadata', [StockCheckController::class, 'updateMetadata'])->name('update-metadata');
            Route::put('{id}/status', [StockCheckController::class, 'updateStatus'])->name('update-status');
            Route::delete('{id}', [StockCheckController::class, 'delete'])->name('delete');
            Route::post('{id}/scan-barcode', [StockCheckController::class, 'scanBarcode'])->name('scan-barcode');
            Route::get('{id}/items', [StockCheckController::class, 'getItems'])->name('items');
            Route::put('{id}/items/{itemId}/product', [StockCheckController::class, 'updateItemProduct'])->whereNumber(['id', 'itemId'])->name('item-product');
            Route::post('{id}/items/{itemId}/refresh', [StockCheckController::class, 'refreshItem'])->whereNumber(['id', 'itemId'])->name('item-refresh')->can('inventory.stock check');
            Route::get('{id}/export', [StockCheckController::class, 'export'])->name('export');
            Route::post('{id}/import', [StockCheckController::class, 'import'])->name('import');
        });
    });
});
