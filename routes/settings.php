<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\ComboOfferController;
use App\Http\Controllers\FixedAssetController;
use App\Http\Controllers\OptionGroupController;
use App\Http\Controllers\PackageCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductOfferController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\Settings\AccountCategoryController;
use App\Http\Controllers\Settings\ApiClientController;
use App\Http\Controllers\Settings\BranchController;
use App\Http\Controllers\Settings\CategoryController;
use App\Http\Controllers\Settings\ChecklistItemController;
use App\Http\Controllers\Settings\ComplaintCategoryController;
use App\Http\Controllers\Settings\ComplaintController;
use App\Http\Controllers\Settings\CountryController;
use App\Http\Controllers\Settings\CustomerTypeController;
use App\Http\Controllers\Settings\DepartmentController;
use App\Http\Controllers\Settings\DesignationController;
use App\Http\Controllers\Settings\DocumentTypeController;
use App\Http\Controllers\Settings\EmailTemplateController;
use App\Http\Controllers\Settings\HolidayController;
use App\Http\Controllers\Settings\RackController;
use App\Http\Controllers\Settings\TailoringCategoryController;
use App\Http\Controllers\Settings\TailoringMeasurementOptionController;
use App\Http\Controllers\Settings\UnitController;
use App\Http\Controllers\Settings\WorkingDayController;
use App\Http\Controllers\SettingsController;
use App\Http\Middleware\EnsureBranchSelected;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {

    Route::name('settings::')->prefix('settings')->controller(SettingsController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('configuration.settings');
        Route::get('login-preview', [AuthenticatedSessionController::class, 'preview'])->name('login_preview')->can('configuration.settings');
        Route::name('category::')->prefix('category')->controller(CategoryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('category.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('account_category::')->prefix('account_category')->controller(AccountCategoryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('account category.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('unit::')->prefix('unit')->controller(UnitController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('unit.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('designation::')->prefix('designation')->controller(DesignationController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('designation.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('rack::')->prefix('rack')->controller(RackController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('rack.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('tailoring_category::')->prefix('tailoring-category')->controller(TailoringCategoryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('tailoring category.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('tailoring_measurement_option::')->prefix('tailoring-measurement-option')->controller(TailoringMeasurementOptionController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('tailoring measurement option.view');
            Route::get('list', 'getByType')->name('list');
        });
        Route::name('branch::')->prefix('branch')->controller(BranchController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('branch.view');
            Route::get('list', 'get')->name('list');
            Route::get('assigned-list', 'fetch')->name('assigned-list');
        });
        Route::name('department::')->prefix('department')->controller(DepartmentController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('department.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('roles::')->prefix('roles')->controller(RoleController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('role.view');
            Route::get('{id}/permissions', 'permissions')->name('permission')->can('role.permissions');
        });
        Route::name('country::')->prefix('country')->controller(CountryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('service.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('customer_type::')->prefix('customer_type')->controller(CustomerTypeController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('customer type.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('working_day::')->prefix('working-day')->controller(WorkingDayController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('configuration.settings');
        });
        Route::name('holiday::')->prefix('holiday')->controller(HolidayController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('configuration.settings');
        });
        Route::name('email_template::')->prefix('email-template')
            ->controller(EmailTemplateController::class)->group(function (): void {
                Route::get('', 'index')->name('index')->can('email template.view')->middleware(EnsureBranchSelected::class);
            });
        Route::name('document_type::')->prefix('document-type')->controller(DocumentTypeController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('document type.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('api_client::')->prefix('api-client')->controller(ApiClientController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('api client.view');
        });
        Route::name('checklist_item::')->prefix('checklist-item')->controller(ChecklistItemController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('rent out checklist item.view');
            Route::get('import', 'import')->name('import')->can('rent out checklist item.import');
            Route::get('list', 'get')->name('list');
        });
        Route::name('complaint_category::')->prefix('complaint-category')->controller(ComplaintCategoryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('complaint category.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('complaint::')->prefix('complaint')->controller(ComplaintController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('complaint.view');
            Route::get('import', 'import')->name('import')->can('complaint.import');
            Route::get('list', 'get')->name('list');
        });
        Route::name('brand::')->prefix('brand')->controller(BrandController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('brand.view');
            Route::get('list', 'get')->name('list');
        });
        Route::name('package_category::')->prefix('package-category')->controller(PackageCategoryController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('package category.view');
            Route::get('list', 'get')->name('list');
        });
    });
    Route::name('product::option_group::')->prefix('product/option-group')->controller(OptionGroupController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('option group.view');
    });
    Route::name('product::offer::')->prefix('product/offer')->controller(ProductOfferController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('product offer.view');
        Route::get('create', 'page')->name('create')->can('product offer.create');
        Route::get('edit/{id}', 'page')->whereNumber('id')->name('edit')->can('product offer.edit');
        Route::name('api::')->prefix('api')->group(function (): void {
            Route::get('', 'list')->name('list')->can('product offer.view');
            Route::get('categories', 'categories')->name('categories')->can('product offer.view');
            Route::get('products', 'products')->name('products')->can('product offer.view');
            Route::get('{id}', 'show')->whereNumber('id')->name('show')->can('product offer.view');
            Route::post('', 'store')->name('store')->can('product offer.create');
            Route::put('{id}', 'update')->whereNumber('id')->name('update')->can('product offer.edit');
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy')->can('product offer.delete');
        });
    });
    Route::name('product::')->prefix('product')->controller(ProductController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('product.view');
        Route::get('create', 'page')->name('create')->can('product.create');
        Route::get('edit/{id}', 'page')->name('edit')->can('product.view');
        Route::get('import', 'import')->name('import')->can('product.create');
        Route::get('gallery', 'gallery')->name('gallery')->can('product.view');
        Route::get('list', 'get')->name('list');
        Route::get('catalogue', 'catalogue')->name('catalogue');
        Route::get('{product}/download-document', 'downloadDocument')->name('download-document')->can('product.view');
    });
    Route::name('service::')->prefix('service')->controller(ServiceController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('service.view');
        Route::get('create', 'page')->name('create')->can('service.create');
        Route::get('edit/{id}', 'page')->name('edit')->can('service.edit');
        Route::get('import', 'import')->name('import')->can('service.create');
        Route::get('list', 'get')->name('list');
    });
    Route::name('asset::')->prefix('asset')->controller(FixedAssetController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('asset.view');
        Route::get('create', 'page')->name('create')->can('asset.create');
        Route::get('edit/{id}', 'page')->name('edit')->can('asset.edit');
        Route::get('import', 'import')->name('import')->can('asset.import');
        Route::get('list', 'get')->name('list');
    });
    Route::name('combo_offer::')->prefix('combo_offer')->controller(ComboOfferController::class)->group(function (): void {
        Route::get('', 'index')->name('index')->can('combo offer.view');
        Route::get('list', 'get')->name('list');
    });
});
