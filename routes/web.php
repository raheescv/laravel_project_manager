<?php

use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeDutyRosterController;
use App\Http\Controllers\FamilyTreeController;
use App\Http\Controllers\GrnController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImageGenComfyController;
use App\Http\Controllers\LocalPurchaseOrderController;
use App\Http\Controllers\LpoPurchaseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhysicalVisitorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicScanController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\PurchaseVendorController;
use App\Http\Controllers\SupplyRequestController;
use App\Http\Controllers\UserAttendanceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VisitorAnalyticsController;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RequireSuperAdmin;
use App\Livewire\RentOut\Comparison\Dashboard as RentOutComparisonDashboard;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

Route::get('/home', [PublicScanController::class, 'home'])->name('public_home');
// Public barcode lookup: never answer without a tenant, or it searches every tenant's products.
Route::get('/scan', [PublicScanController::class, 'index'])->name('scan.index')->middleware(IdentifyTenant::class.':required');
Route::post('/scan/search', [PublicScanController::class, 'search'])->name('scan.search')->middleware(IdentifyTenant::class.':required');
// Public APK download (staff phones have no login yet): the newest file in the release folder.
Route::get('/app/download/{variant?}', [AppDownloadController::class, 'download'])->name('app.download')->where('variant', '[A-Za-z0-9]+');
Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', [HomeController::class, 'index'])->name('dashboard');
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::name('dashboard::')->prefix('dashboard')->controller(DashboardController::class)->group(function (): void {
        Route::get('widgets/{key}', 'widget')->name('widget')->where('key', '[a-z0-9-]+');
        Route::put('widgets/{key}/option', 'saveOption')->name('option.save')->where('key', '[a-z0-9-]+');
        Route::put('layout', 'saveLayout')->name('layout.save')->can('dashboard.customize');
    });
    Route::name('mobile_app::')->prefix('mobile-app')->middleware(EnsureModuleEnabled::class.':'.ModuleAccess::MOBILE_APP)->controller(AppDownloadController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('mobile app.download');
    });
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::name('users::')->prefix('users')->controller(UserController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('user.view');
        Route::get('view/{id}', 'view')->name('view')->can('user.edit');
        Route::get('list', 'get')->name('list');
        // No ->can(): the session is authenticated as the impersonated user here,
        // who has no 'user.impersonate' permission of their own.
        Route::get('impersonate/leave', 'leaveImpersonation')->name('impersonate-leave');
        Route::name('employee::')->prefix('employee')->group(function (): void {
            Route::get('', 'employee')->name('index')->can('employee.view');
            Route::get('view/{id}', 'view')->name('view')->can('employee.edit');
            Route::get('attendance', [UserAttendanceController::class, 'index'])->name('attendance')->can('employee attendance.view');
            Route::get('commission', 'employeeCommission')->name('commission')->can('employee commission.view');
            Route::get('service-staff', 'serviceStaff')->name('service-staff')->can('employee service staff.view');
            Route::controller(EmployeeDutyRosterController::class)->prefix('duty-roster')->name('duty-roster')->group(function (): void {
                Route::get('', 'index')->can('employee duty roster.view');
                Route::get('data', 'data')->name('.data')->can('employee duty roster.view');
                Route::put('', 'save')->name('.save')->can('employee duty roster.edit');
                Route::post('off', 'markOff')->name('.off')->can('employee duty roster.edit');
            });
        });
    });

    Route::name('notification::')->prefix('notification')->controller(NotificationController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('excel-view', 'excelView')->name('excel-view');
    });
    Route::name('audit::')->prefix('audit')->controller(AuditController::class)->group(function (): void {
        Route::get('{model}/{id}', 'index')->name('index');
    });
    // A backup is a dump of the whole shared database (every tenant): platform admins only.
    Route::name('backup::')->prefix('backup')->middleware(RequireSuperAdmin::class)->controller(BackupController::class)->group(function (): void {
        Route::get('/', 'index')->name('index')->can('backup.view');
        Route::get('download/{file}', 'get')->name('download')->can('backup.download');
        Route::get('create', 'store')->name('create')->can('backup.create');
    });

    Route::name('appointment::')->prefix('appointment')->controller(AppointmentController::class)->group(function (): void {
        Route::get('', 'index')->name('list')->can('appointment.view');
        Route::get('employee-calendar', 'calendar')->name('index')->can('appointment.view');
        // The salon calendar's Vue app (AppointmentController::calendar) reads and writes through these.
        Route::get('calendar/data', 'calendarData')->name('calendar.data')->can('appointment.view');
        Route::get('calendar/services', 'services')->name('calendar.services')->can('appointment.view');
        Route::post('calendar', 'book')->name('calendar.book')->can('appointment.create');
        Route::put('calendar/{id}', 'update')->whereNumber('id')->name('calendar.update')->can('appointment.edit');
        Route::post('calendar/{id}/services', 'addServices')->whereNumber('id')->name('calendar.add-services')->can('appointment.edit');
        Route::get('calendar/{id}/history', 'history')->whereNumber('id')->name('calendar.history')->can('appointment.view');
        Route::patch('calendar/{id}/status', 'updateStatus')->whereNumber('id')->name('calendar.status')->can('appointment.edit');
        Route::post('calendar/{id}/checkout', 'checkout')->whereNumber('id')->name('calendar.checkout')->can('appointment.checkout');
    });

    Route::get('generate-image', [ImageGenComfyController::class, 'generate'])->name('generate-image');
    Route::get('family-tree', [FamilyTreeController::class, 'index'])->name('family-tree'); // ->can('family-tree.view');
    Route::get('visitor-analytics', [VisitorAnalyticsController::class, 'index'])->name('visitor-analytics')->can('visitor analytics.view');

    Route::get('health', [HealthController::class, 'index'])->name('health')->can('system health.view');
    // Migration comparison spans every tenant's rent-outs: platform admins only.
    Route::get('property/rentout-comparison', RentOutComparisonDashboard::class)
        ->name('property::rentout-comparison')
        ->middleware(RequireSuperAdmin::class);

    // Purchase Request Routes
    Route::name('purchase-request::')->prefix('purchase-requests')->controller(PurchaseRequestController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('{purchaseRequest}/decision', 'decision')->name('decision');
        Route::get('{purchaseRequest}', 'show')->name('view');
        Route::get('{purchaseRequest}/edit', 'edit')->name('edit');
    });

    // LPO
    Route::name('lpo::')->prefix('local-purchase-orders')->controller(LocalPurchaseOrderController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('create', 'create')->can('local purchase order.create')->name('create');
        Route::get('{localPurchaseOrder}/edit', 'edit')->can('local purchase order.edit')->name('edit');
        Route::get('{localPurchaseOrder}', 'show')->can('local purchase order.view')->name('view');
        Route::get('{localPurchaseOrder}/decision', 'decision')->can('local purchase order.decide')->name('decision');
        Route::get('{localPurchaseOrder}/confirmation', 'confirmation')->can('local purchase order.confirm')->name('confirmation');
        Route::get('{localPurchaseOrder}/print', 'print')->can('local purchase order.print')->name('print');
    });

    // GRN
    Route::name('grn::')->prefix('grns')->controller(GrnController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('{grn}/edit', 'edit')->name('edit');
        Route::get('{grn}', 'show')->name('view');
        Route::get('{grn}/decision', 'decision')->name('decision');
    });

    // LPO Purchase
    Route::name('lpo-purchase::')->prefix('lpo-purchases')->controller(LpoPurchaseController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::get('{purchase}/edit', 'edit')->name('edit');
        Route::get('{purchase}', 'show')->name('view');
        Route::get('{purchase}/decision', 'decision')->name('decision');
    });

    // Purchase Vendor
    Route::name('purchase-vendor::')->prefix('purchase-vendors')->controller(PurchaseVendorController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('{id}', 'show')->name('view');
    });

    // Supply Request - Add
    Route::name('supply-request::')->prefix('supply-requests')->controller(SupplyRequestController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->defaults('type', 'Add');
        Route::get('create', 'create')->name('create')->defaults('type', 'Add');
        Route::get('{id}/edit', 'edit')->name('edit');
        Route::get('{id}/print/{mode?}', 'print')->name('print')->can('supply request.print');
    });

    // Supply Request - Return
    Route::name('supply-return::')->prefix('supply-returns')->controller(SupplyRequestController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->defaults('type', 'Return');
        Route::get('create', 'create')->name('create')->defaults('type', 'Return');
        Route::get('{id}/edit', 'edit')->name('edit');
        Route::get('{id}/print/{mode?}', 'print')->name('print')->can('supply request.print');
    });
});

// Physical Visitor Management Routes
Route::middleware(['auth'])->group(function (): void {
    Route::get('/visitors', [PhysicalVisitorController::class, 'index'])->name('visitors.index');
    Route::get('/visitors/create', [PhysicalVisitorController::class, 'create'])->name('visitors.create');
    Route::post('/visitors', [PhysicalVisitorController::class, 'store'])->name('visitors.store');
    Route::get('/visitors/stats', [PhysicalVisitorController::class, 'stats'])->name('visitors.stats');
    Route::get('/visitors/{visitor}', [PhysicalVisitorController::class, 'show'])->name('visitors.show');
    Route::post('/visitors/{visitor}/checkout', [PhysicalVisitorController::class, 'checkout'])->name('visitors.checkout');
});
