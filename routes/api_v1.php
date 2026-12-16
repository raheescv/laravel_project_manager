<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AppReleaseController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\CatalogItemController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ClientErrorController;
use App\Http\Controllers\Api\V1\ColorController;
use App\Http\Controllers\Api\V1\CurrencyController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DaySessionController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\PaymentMethodController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductSettingController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SaleReturnController;
use App\Http\Controllers\Api\V1\SaleSettingController;
use App\Http\Controllers\Api\V1\SizeController;
use App\Http\Controllers\Api\V1\StockCheckController;
use App\Http\Controllers\Api\V1\StockTransferController;
use App\Http\Controllers\Api\V1\StorefrontAddressController;
use App\Http\Controllers\Api\V1\StorefrontCheckoutController;
use App\Http\Controllers\Api\V1\StorefrontController;
use App\Http\Controllers\Api\V1\StudentCardController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentRegistrationController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Middleware\EnsureMobilePermission;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\IdentifyTenant;
use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for version 1 of your API.
| These routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('v1')->group(function () {

    // Public catalog API — intentionally open (no login), but a tenant MUST resolve.
    // ":required" makes IdentifyTenant abort when no tenant is identified, so these
    // endpoints can never fall through to the un-scoped "all tenants" query.
    Route::middleware(IdentifyTenant::class.':required')->group(function () {

        // Product routes
        Route::prefix('products')->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('api.v1.products.index');
            Route::get('/single/', [ProductController::class, 'show'])->name('api.v1.products.show');
            Route::get('/{id}', [ProductController::class, 'get'])->name('api.v1.products.show-by-id');
        });

        // Category routes
        Route::prefix('categories')->group(function () {
            Route::get('/', [CategoryController::class, 'index'])->name('api.v1.categories.index');
        });

        // Brand routes
        Route::prefix('brands')->group(function () {
            Route::get('/', [BrandController::class, 'index'])->name('api.v1.brands.index');
        });

        // Size routes
        Route::prefix('sizes')->group(function () {
            Route::get('/', [SizeController::class, 'index'])->name('api.v1.sizes.index');
        });

        // Newest APK in the server's release folder (no login: checked before sign-in too)
        Route::get('app/latest-version', [AppReleaseController::class, 'latest'])->name('api.v1.app.latest-version');

        // Color routes
        Route::prefix('colors')->group(function () {
            Route::get('/', [ColorController::class, 'index'])->name('api.v1.colors.index');
        });

        // Branch routes
        Route::prefix('branches')->group(function () {
            Route::get('/', [BranchController::class, 'index'])->name('api.v1.branches.index');
        });

        // Storefront branding (accent color the showcase website applies at boot)
        Route::get('settings/branding', [StorefrontController::class, 'branding'])->name('api.v1.settings.branding');

        // Qatar National Address pickers for the storefront delivery form (QNAS, proxied + cached)
        Route::prefix('storefront/address')->middleware('throttle:60,1')->group(function () {
            Route::get('zones', [StorefrontAddressController::class, 'zones'])->name('api.v1.storefront.address.zones');
            Route::get('zones/{zone}/streets', [StorefrontAddressController::class, 'streets'])
                ->whereNumber('zone')
                ->name('api.v1.storefront.address.streets');
            Route::get('zones/{zone}/streets/{street}/buildings', [StorefrontAddressController::class, 'buildings'])
                ->whereNumber(['zone', 'street'])
                ->name('api.v1.storefront.address.buildings');
        });

        Route::post('storefront/coupons/search', [StorefrontCheckoutController::class, 'coupons'])
            ->middleware('throttle:60,1')
            ->name('api.v1.storefront.coupons.search');

        // Storefront checkout through Tap Payments (Settings → Online Payments)
        Route::prefix('storefront/checkout')->group(function () {
            Route::get('config', [StorefrontCheckoutController::class, 'config'])->name('api.v1.storefront.checkout.config');
            Route::post('/', [StorefrontCheckoutController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('api.v1.storefront.checkout.store');
            Route::post('tap-webhook', [StorefrontCheckoutController::class, 'webhook'])
                ->middleware('throttle:120,1')
                ->name('api.v1.storefront.checkout.webhook');
            Route::get('{reference}', [StorefrontCheckoutController::class, 'show'])
                ->where('reference', '[A-Za-z0-9]{32}')
                ->middleware('throttle:60,1')
                ->name('api.v1.storefront.checkout.show');
        });
    });

    // Mobile routes (PIN-authenticated staff / POS app)
    Route::middleware(IdentifyTenant::class)->group(function () {

        // Auth routes (public) — one endpoint handles PIN and username/password.
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('api.v1.login');

        // Authenticated routes (admin + employee)
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout'])->name('api.v1.logout');
            Route::post('change-pin', [AuthController::class, 'changePin'])->name('api.v1.change-pin');
            Route::post('change-password', [AuthController::class, 'changePassword'])->name('api.v1.change-password');

            // Profile — the signed-in user edits their own name/email/mobile and avatar.
            // No extra permission gate: anyone authenticated may manage their own profile.
            Route::match(['put', 'patch', 'post'], 'profile', [ProfileController::class, 'update'])->name('api.v1.profile.update');
            Route::post('profile/photo', [ProfileController::class, 'updatePhoto'])->name('api.v1.profile.photo');

            // Bill routes
            Route::prefix('sale')->group(function () {
                Route::get('/', [SaleController::class, 'index'])->name('api.v1.sale.index');
                Route::post('/', [SaleController::class, 'store'])->name('api.v1.sale.store');
                // Every sold line, one row each — the Items tab of the Sales list.
                Route::get('/items', [SaleController::class, 'items'])->name('api.v1.sale.items');
                Route::get('/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('api.v1.sale.show');
                Route::get('/{sale}/receipt', [SaleController::class, 'receipt'])->whereNumber('sale')->name('api.v1.sale.receipt');
                Route::match(['post', 'put', 'patch'], '/{sale}', [SaleController::class, 'update'])->whereNumber('sale')->name('api.v1.sale.update');
                // Delete is the one permission-gated sale action (matching the web
                // `sale.delete` guard); the create/view/edit endpoints stay open.
                Route::delete('/{sale}', [SaleController::class, 'destroy'])->whereNumber('sale')
                    ->middleware(EnsureMobilePermission::class.':sale.delete')
                    ->name('api.v1.sale.destroy');
            });

            // Sale return routes — a return is always raised against a paid sale.
            // Access is permission-driven (Spatie) to match the web module:
            // viewing, creating and editing returns are gated separately.
            Route::prefix('sale-return')->group(function () {
                Route::get('/', [SaleReturnController::class, 'index'])
                    ->middleware(EnsureMobilePermission::class.':sales return.view')
                    ->name('api.v1.sale-return.index');
                Route::post('/', [SaleReturnController::class, 'store'])
                    ->middleware(EnsureMobilePermission::class.':sales return.create')
                    ->name('api.v1.sale-return.store');
                // Shared by the create pick-flow and the edit re-fetch, so allow either.
                Route::get('/from-sale/{sale}', [SaleReturnController::class, 'fromSale'])->whereNumber('sale')
                    ->middleware(EnsureMobilePermission::class.':sales return.create,sales return.edit')
                    ->name('api.v1.sale-return.from-sale');
                Route::get('/{saleReturn}', [SaleReturnController::class, 'show'])->whereNumber('saleReturn')
                    ->middleware(EnsureMobilePermission::class.':sales return.view')
                    ->name('api.v1.sale-return.show');
                Route::match(['put', 'patch'], '/{saleReturn}', [SaleReturnController::class, 'update'])->whereNumber('saleReturn')
                    ->middleware(EnsureMobilePermission::class.':sales return.edit')
                    ->name('api.v1.sale-return.update');
            });

            // Student cards (School module only; QLOUD POS reads the NFC card). Looking a card up is part
            // of ringing a sale, so it is open to any cashier; searching students and
            // linking a card is gated like the web Card tab.
            Route::prefix('students')->middleware(EnsureModuleEnabled::class.':'.ModuleAccess::SCHOOL)->group(function () {
                Route::get('card/{uid}', [StudentCardController::class, 'show'])->name('api.v1.students.card');
                // The tap list a till keeps on the device (only tills that may take cards ask for it).
                Route::get('cards', [StudentCardController::class, 'cards'])
                    ->middleware(EnsureMobilePermission::class.':student card.assign')
                    ->name('api.v1.students.cards');
                Route::get('/', [StudentCardController::class, 'index'])
                    ->middleware(EnsureMobilePermission::class.':student card.assign')
                    ->name('api.v1.students.index');
                Route::post('{account}/card', [StudentCardController::class, 'link'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student card.assign')
                    ->name('api.v1.students.card.link');
                // The Students page: list → student (card, guardians, statement) → top-up. Gated
                // like the web student pages; the top-up checks create vs refund per direction.
                Route::get('list', [StudentController::class, 'index'])
                    ->middleware(EnsureMobilePermission::class.':student.view')
                    ->name('api.v1.students.list');
                Route::get('{account}', [StudentController::class, 'show'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student.view')
                    ->name('api.v1.students.show');
                Route::get('{account}/statement', [StudentController::class, 'statement'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student.view')
                    ->name('api.v1.students.statement');
                Route::post('{account}/topup', [StudentController::class, 'topup'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student topup.create,student topup.refund')
                    ->name('api.v1.students.topup');
                // Add / edit / delete, gated like the web student form and list.
                Route::post('/', [StudentController::class, 'store'])
                    ->middleware(EnsureMobilePermission::class.':student.create')
                    ->name('api.v1.students.store');
                Route::put('{account}', [StudentController::class, 'update'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student.edit')
                    ->name('api.v1.students.update');
                Route::delete('{account}', [StudentController::class, 'destroy'])->whereNumber('account')
                    ->middleware(EnsureMobilePermission::class.':student.delete')
                    ->name('api.v1.students.destroy');
                // The public registration form's inbox, gated like the web Registrations page.
                Route::get('registrations', [StudentRegistrationController::class, 'index'])
                    ->middleware(EnsureMobilePermission::class.':student registration.view')
                    ->name('api.v1.students.registrations.index');
                Route::post('registrations/{guardian}/approve', [StudentRegistrationController::class, 'approve'])->whereNumber('guardian')
                    ->middleware(EnsureMobilePermission::class.':student registration.approve')
                    ->name('api.v1.students.registrations.approve');
                Route::post('registrations/{guardian}/reject', [StudentRegistrationController::class, 'reject'])->whereNumber('guardian')
                    ->middleware(EnsureMobilePermission::class.':student registration.approve')
                    ->name('api.v1.students.registrations.reject');
            });

            // Customer routes
            Route::prefix('customers')->group(function () {
                Route::get('/', [CustomerController::class, 'index'])->name('api.v1.customers.index');
            });

            // Employees (stylists) — for assigning a stylist to a sale / line.
            Route::get('employees', [EmployeeController::class, 'index'])->name('api.v1.employees.index');

            // Payment methods (for the custom-payment selector)
            Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('api.v1.payment-methods.index');

            // Currencies (multi-currency list + base, cached by the app for offline use)
            Route::get('settings/currencies', [CurrencyController::class, 'index'])->name('api.v1.settings.currencies');

            // Sale settings (default quantity, cached by the app for offline use)
            Route::get('settings/sale', [SaleSettingController::class, 'index'])->name('api.v1.settings.sale');

            // Company logo bytes for the receipt header (cached by the app,
            // re-fetched when print.logo_version changes)
            Route::get('settings/logo', [SaleSettingController::class, 'logo'])->name('api.v1.settings.logo');

            // Uncaught client errors (CrashReporter). Throttled — a crash loop
            // on one till must not be able to flood api_logs.
            Route::post('client-error', [ClientErrorController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('api.v1.client-error');

            // Edit the thermal-print options from the app — writes the shared
            // Sale Configuration, gated like the web Settings page.
            Route::put('settings/sale/print', [SaleSettingController::class, 'updatePrint'])
                ->middleware(EnsureMobilePermission::class.':configuration.settings')
                ->name('api.v1.settings.sale.print');

            // Edit the New Sale catalog order (name / priority, asc / desc) —
            // the same shared Sale Configuration, same gate.
            Route::put('settings/sale/product-sort', [SaleSettingController::class, 'updateProductSort'])
                ->middleware(EnsureMobilePermission::class.':configuration.settings')
                ->name('api.v1.settings.sale.product-sort');

            // Settings → Product Configuration — the shared barcode / POS keys the
            // web settings tab writes, behind the same gate.
            Route::get('settings/product', [ProductSettingController::class, 'index'])
                ->middleware(EnsureMobilePermission::class.':configuration.settings')
                ->name('api.v1.settings.product');
            Route::put('settings/product', [ProductSettingController::class, 'update'])
                ->middleware(EnsureMobilePermission::class.':configuration.settings')
                ->name('api.v1.settings.product.update');

            // Settings → Catalog: products and services, managed from the app.
            // Each type is its own group gated on that type's web permissions,
            // so a role that may edit services but not products sees exactly that.
            Route::get('catalog/options', [CatalogItemController::class, 'options'])
                ->middleware(EnsureMobilePermission::class.':product.view,service.view')
                ->name('api.v1.catalog.options');
            foreach (['product', 'service'] as $catalogType) {
                $can = fn (string ...$actions): string => EnsureMobilePermission::class.':'.implode(',', array_map(fn ($a) => "{$catalogType}.{$a}", $actions));
                Route::prefix("catalog/{$catalogType}")
                    ->name("api.v1.catalog.{$catalogType}.")
                    ->group(function () use ($catalogType, $can): void {
                        Route::get('/', [CatalogItemController::class, 'index'])->middleware($can('view'))->defaults('type', $catalogType)->name('index');
                        Route::post('/', [CatalogItemController::class, 'store'])->middleware($can('create'))->defaults('type', $catalogType)->name('store');
                        Route::get('/{id}', [CatalogItemController::class, 'show'])->whereNumber('id')->middleware($can('view'))->defaults('type', $catalogType)->name('show');
                        Route::match(['put', 'patch'], '/{id}', [CatalogItemController::class, 'update'])->whereNumber('id')->middleware($can('edit'))->defaults('type', $catalogType)->name('update');
                        Route::delete('/{id}', [CatalogItemController::class, 'destroy'])->whereNumber('id')->middleware($can('delete'))->defaults('type', $catalogType)->name('destroy');
                        // A new item's photos upload right after it is created,
                        // so creating is enough to attach them.
                        Route::post('/{id}/images', [CatalogItemController::class, 'storeImage'])->whereNumber('id')->middleware($can('create', 'edit'))->defaults('type', $catalogType)->name('images.store');
                        Route::delete('/{id}/images/{imageId}', [CatalogItemController::class, 'destroyImage'])->whereNumber(['id', 'imageId'])->middleware($can('edit'))->defaults('type', $catalogType)->name('images.destroy');
                    });
            }

            // Salon appointment calendar — the web calendar's rules and actions.
            // Without `appointment.view all` an employee sees and books only their
            // own services, with no client phone numbers or prices.
            Route::prefix('appointments')
                ->name('api.v1.appointments.')
                ->group(function (): void {
                    $can = fn (string $action): string => EnsureMobilePermission::class.':appointment.'.$action;
                    Route::get('/calendar', [AppointmentController::class, 'calendar'])->middleware($can('view'))->name('calendar');
                    Route::get('/services', [AppointmentController::class, 'services'])->middleware($can('view'))->name('services');
                    Route::post('/', [AppointmentController::class, 'store'])->middleware($can('create'))->name('store');
                    Route::match(['put', 'patch'], '/{id}', [AppointmentController::class, 'update'])->whereNumber('id')->middleware($can('edit'))->name('update');
                    Route::post('/{id}/services', [AppointmentController::class, 'addServices'])->whereNumber('id')->middleware($can('edit'))->name('add-services');
                    Route::match(['put', 'patch'], '/{id}/status', [AppointmentController::class, 'updateStatus'])->whereNumber('id')->middleware($can('edit'))->name('status');
                });

            // Stock Check (physical inventory count) — permission-driven, matching
            // the web `inventory.stock check` gate. A count snapshots branch stock
            // on create, is counted against (scan +1 or typed qty), and marking
            // items completed reconciles real inventory.
            Route::prefix('stock-check')
                ->middleware(EnsureMobilePermission::class.':inventory.stock check')
                ->group(function () {
                    Route::get('/', [StockCheckController::class, 'index'])->name('api.v1.stock-check.index');
                    Route::post('/', [StockCheckController::class, 'store'])->name('api.v1.stock-check.store');
                    Route::get('/{id}', [StockCheckController::class, 'show'])->whereNumber('id')->name('api.v1.stock-check.show');
                    Route::get('/{id}/items', [StockCheckController::class, 'items'])->whereNumber('id')->name('api.v1.stock-check.items');
                    Route::post('/{id}/scan', [StockCheckController::class, 'scan'])->whereNumber('id')->name('api.v1.stock-check.scan');
                    Route::match(['put', 'patch'], '/{id}', [StockCheckController::class, 'update'])->whereNumber('id')->name('api.v1.stock-check.update');
                    Route::match(['put', 'patch'], '/{id}/status', [StockCheckController::class, 'updateStatus'])->whereNumber('id')->name('api.v1.stock-check.update-status');
                    Route::delete('/{id}', [StockCheckController::class, 'destroy'])->whereNumber('id')->name('api.v1.stock-check.destroy');
                });

            // Stock Transfer — send stock to another branch or request it from
            // one; under Settings → Request & Approval the other branch approves
            // (and a stock request's receipt is confirmed) before stock moves.
            Route::prefix('stock-transfer')
                ->name('api.v1.stock-transfer.')
                ->group(function (): void {
                    $can = fn (string ...$actions): string => EnsureMobilePermission::class.':'.implode(',', array_map(fn ($a) => "inventory transfer.{$a}", $actions));
                    Route::get('/meta', [StockTransferController::class, 'meta'])->middleware($can('view', 'create'))->name('meta');
                    Route::get('/inventory', [StockTransferController::class, 'inventory'])->middleware($can('create'))->name('inventory');
                    Route::get('/', [StockTransferController::class, 'index'])->middleware($can('view'))->name('index');
                    Route::post('/', [StockTransferController::class, 'store'])->middleware($can('create'))->name('store');
                    Route::get('/{id}', [StockTransferController::class, 'show'])->whereNumber('id')->middleware($can('view'))->name('show');
                    Route::post('/{id}/approve', [StockTransferController::class, 'approve'])->whereNumber('id')->middleware($can('approve'))->name('approve');
                    Route::post('/{id}/confirm-receipt', [StockTransferController::class, 'confirmReceipt'])->whereNumber('id')->middleware($can('approve'))->name('confirm-receipt');
                    Route::post('/{id}/reject', [StockTransferController::class, 'reject'])->whereNumber('id')->middleware($can('approve'))->name('reject');
                    Route::post('/{id}/cancel', [StockTransferController::class, 'cancel'])->whereNumber('id')->middleware($can('create'))->name('cancel');
                });

            // Ticketing board — read one ticket (description, comments, attachments)
            // by the id in a shared `/ticket?ticket={id}` link, with a token
            // instead of a browser session.
            Route::get('tickets/{id}', [TicketController::class, 'show'])
                ->whereNumber('id')
                ->middleware(EnsureMobilePermission::class.':ticket.view')
                ->name('api.v1.tickets.show');

            // Admin routes — access is permission-driven (Spatie), not the is_admin
            // flag, so any staff role granted the permission can reach them.
            Route::prefix('admin')->group(function () {
                // Every signed-in user has a dashboard: GetAction scopes its
                // figures to the account (seesOnlyOwnRecords), so a cashier
                // sees their own takings, not the shop's.
                Route::get('/dashboard', [DashboardController::class, 'index'])
                    ->name('api.v1.admin.dashboard');
                Route::get('/reports', [ReportController::class, 'index'])
                    ->middleware(EnsureMobilePermission::class.':report.sale item')
                    ->name('api.v1.admin.reports');
                Route::get('/reports/wallet/excel', [ReportController::class, 'walletExcel'])
                    ->middleware(EnsureMobilePermission::class.':report.student wallet')
                    ->name('api.v1.admin.reports.wallet-excel');
                // Readable by any signed-in user: it refreshes the same
                // open/closed + timestamps the login response already hands
                // every user (AuthUserResource), so the dashboard's day pill
                // stays true for a cashier too. The till amounts inside
                // `session` are still withheld without 'day session.create'.
                Route::get('/day-status', [DaySessionController::class, 'status'])
                    ->name('api.v1.admin.day-status.check');
                Route::post('/day-status', [DaySessionController::class, 'toggle'])
                    ->middleware(EnsureMobilePermission::class.':day session.create')
                    ->name('api.v1.admin.day-status');
                // The current day session's "Sale Bill Report": which session that is,
                // then its figures (the app lays out the thermal roll itself) or the
                // web's A4 PDF. Same gate as the web print routes.
                Route::get('/day-sessions/current', [DaySessionController::class, 'current'])
                    ->middleware(EnsureMobilePermission::class.':day session.print')
                    ->name('api.v1.admin.day-sessions.current');
                Route::get('/day-sessions/{id}/report', [DaySessionController::class, 'report'])
                    ->whereNumber('id')
                    ->middleware(EnsureMobilePermission::class.':day session.print')
                    ->name('api.v1.admin.day-sessions.report');
                Route::get('/day-sessions/{id}/report/pdf', [DaySessionController::class, 'reportPdf'])
                    ->whereNumber('id')
                    ->middleware(EnsureMobilePermission::class.':day session.print')
                    ->name('api.v1.admin.day-sessions.report-pdf');
            });
        });
    });
});
