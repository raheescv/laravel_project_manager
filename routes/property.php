<?php

use App\Enums\RentOut\HandoverGuideline;
use App\Http\Controllers\Property\MaintenanceController;
use App\Http\Controllers\Property\PropertyAppointmentController;
use App\Http\Controllers\Property\PropertyBuildingController;
use App\Http\Controllers\Property\PropertyController;
use App\Http\Controllers\Property\PropertyGroupController;
use App\Http\Controllers\Property\PropertyLeadController;
use App\Http\Controllers\Property\PropertyTypeController;
use App\Http\Controllers\Property\RentOutChecklistController;
use App\Http\Controllers\Property\RentOutController;
use App\Http\Controllers\Property\RentOutReportController;
use App\Http\Controllers\Property\RentOutTransactionController;
use App\Http\Controllers\Property\ServiceRequestController;
use App\Http\Controllers\Property\TenantDetailController;
use App\Http\Controllers\Property\UtilityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::name('property::')->prefix('property')->group(function (): void {
        // Property Groups
        Route::name('group::')->prefix('group')->controller(PropertyGroupController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('property group.view');
            Route::get('list', 'get')->name('list');
        });

        // Property Buildings
        Route::name('building::')->prefix('building')->controller(PropertyBuildingController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('property building.view');
            Route::get('list', 'get')->name('list');
        });

        // Properties
        Route::name('property::')->prefix('properties')->controller(PropertyController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('property.view');
            Route::get('list', 'get')->name('list');
            Route::get('import', 'import')->name('import')->can('property.create');
            Route::get('view/{id}', 'view')->name('view')->can('property.view');
        });

        // Property Leads
        Route::name('lead::')->prefix('lead')->controller(PropertyLeadController::class)->group(function (): void {
            Route::get('', 'index')->name('list')->can('property lead.view');
            Route::get('list', 'index')->name('index')->can('property lead.view');
            Route::get('board', 'board')->name('board')->can('property lead.view');
            Route::get('calendar', 'calendar')->name('calendar')->can('property lead.view');
            Route::get('calendar/data', 'calendarData')->name('calendar.data')->can('property lead.view');
            Route::get('create', 'create')->name('create')->can('property lead.create');
            Route::get('edit/{id}', 'edit')->name('edit')->can('property lead.view');
        });

        // Property Types (Settings)
        Route::name('type::')->prefix('type')->controller(PropertyTypeController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('property type.view');
            Route::get('list', 'get')->name('list');
        });

        // Utilities (Settings)
        Route::name('utility::')->prefix('utility')->controller(UtilityController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('utility.view');
            Route::get('list', 'get')->name('list');
        });

        // RentOut - Rent Module (agreement_type = rental)
        Route::name('rent::')->prefix('rent')->group(function (): void {
            Route::controller(RentOutController::class)->group(function (): void {
                Route::get('', 'index')->name('index')->can('rent out.view');
                Route::get('create/{id?}', 'page')->name('create')->can('rent out.create');
                Route::get('edit/{id}', 'page')->name('edit')->can('rent out.edit');
                Route::get('view/{id}', 'view')->name('view')->can('rent out.view');
                Route::get('booking', 'booking')->name('booking')->can('rent out booking.view');
                Route::get('booking/create/{id?}', 'bookingPage')->name('booking.create')->can('rent out booking.create');
                Route::get('booking/edit/{id}', 'bookingPage')->name('booking.edit')->can('rent out booking.edit');
                Route::get('booking/view/{id}', 'bookingView')->name('booking.view')->can('rent out booking.view');
                Route::get('payment-term/{id}', 'paymentTerm')->name('payment-term')->can('rent out.view');
                Route::get('import', 'import')->name('import')->can('rent out.create');
            });

            Route::controller(RentOutTransactionController::class)->group(function (): void {
                Route::get('payments', 'payments')->name('payments')->defaults('agreement_type', 'rental')->can('rent out.payment');
                Route::get('utilities', 'utilities')->name('utilities')->can('rent out utility.view');
                Route::get('services', 'services')->name('services')->defaults('agreement_type', 'rental')->can('rent out service.view');
                Route::get('payment-due', 'paymentDue')->name('payment-due')->defaults('agreement_type', 'rental')->can('rent out.payment');
                Route::get('cheque-management', 'chequeManagement')->name('cheque-management')->defaults('agreement_type', 'rental')->can('rent out cheque.view');
                Route::get('payment-history', 'paymentHistory')->name('payment-history')->defaults('agreement_type', 'rental')->can('rent out.payment history');
            });
        });

        // RentOut - Sale/Lease Module (agreement_type = lease)
        Route::name('sale::')->prefix('sale')->group(function (): void {
            Route::controller(RentOutController::class)->group(function (): void {
                Route::get('', 'index')->name('index')->can('rent out lease.view');
                Route::get('create/{id?}', 'page')->name('create')->can('rent out lease.create');
                Route::get('edit/{id}', 'page')->name('edit')->can('rent out lease.create');
                Route::get('view/{id}', 'view')->name('view')->can('rent out lease.view');
                Route::get('booking', 'booking')->name('booking')->can('rent out lease booking.view');
                Route::get('booking/create/{id?}', 'bookingPage')->name('booking.create')->can('rent out lease booking.create');
                Route::get('booking/edit/{id}', 'bookingPage')->name('booking.edit')->can('rent out lease booking.edit');
                Route::get('booking/view/{id}', 'bookingView')->name('booking.view')->can('rent out lease booking.view');
                Route::get('payment-term/{id}', 'paymentTerm')->name('payment-term')->can('rent out lease.view');
                Route::get('import', 'import')->name('import')->can('rent out lease.create');
            });

            Route::controller(RentOutReportController::class)->group(function (): void {
                Route::get('commissions', 'commissions')->name('commissions')->can('rent out commission.view');
            });

            // Appointment Scheduler — the Calendly-style self-service bookings.
            // Named appointment_schedule:: rather than appointment:: so it
            // cannot be confused with the Sale module's appointment:: routes,
            // nor with property::sale::booking, which is the pre-agreement
            // RentOut reservation — three different things, three namespaces.
            Route::name('appointment_schedule::')->prefix('appointment-schedule')->controller(PropertyAppointmentController::class)->group(function (): void {
                Route::get('', 'index')->name('index')->can('property appointment.view');
                Route::get('calendar', 'calendar')->name('calendar')->can('property appointment.calendar');
                Route::get('calendar/data', 'calendarData')->name('calendar.data')->can('property appointment.calendar');
                Route::get('pdf', 'pdf')->name('pdf')->can('property appointment.export');
            });

            Route::controller(RentOutTransactionController::class)->group(function (): void {
                Route::get('payments', 'payments')->name('payments')->defaults('agreement_type', 'lease')->can('rent out lease.payment');
                Route::get('services', 'services')->name('services')->defaults('agreement_type', 'lease')->can('rent out service.view');
                Route::get('payment-due', 'paymentDue')->name('payment-due')->defaults('agreement_type', 'lease')->can('rent out lease.payment');
                Route::get('payment-history', 'paymentHistory')->name('payment-history')->defaults('agreement_type', 'lease')->can('rent out lease.payment history');
                Route::get('cheque-management', 'chequeManagement')->name('cheque-management')->defaults('agreement_type', 'lease')->can('rent out lease.cheque management');
            });
        });

        // RentOut - Move-In / Move-Out Checklist (handover print + sign)
        Route::name('rent_out::checklist::')->prefix('rent-out/checklist')->controller(RentOutChecklistController::class)->group(function (): void {
            Route::get('print/{id}', 'print')->name('print')->can('rent out checklist.print');
        });

        // RentOut - Hand-over guideline documents (Building Rules, Owner Guidelines): view + owner signs
        Route::name('rent_out::guideline::')->prefix('rent-out/guideline')->controller(RentOutChecklistController::class)->group(function (): void {
            Route::get('{id}/{document}', 'guideline')->whereNumber('id')->whereIn('document', array_column(HandoverGuideline::cases(), 'value'))->name('sign')->can('rent out checklist.print');
        });

        // Reports
        // customer-property, security and daybook serve both agreement types, so
        // RentOutReportController checks the rental or sale report permission.
        Route::name('report::')->prefix('report')->controller(RentOutReportController::class)->group(function (): void {
            Route::get('customer-property/{agreement_type?}', 'customerProperty')->name('customer-property')->where('agreement_type', 'rental|lease');
            Route::get('security/{agreement_type?}', 'security')->name('security')->where('agreement_type', 'rental|lease');
            Route::get('service-charge', 'serviceCharge')->name('service-charge')->can('rent out lease.service charge report');
            Route::get('roi', 'roi')->name('roi')->can('rent out roi.view');
            Route::get('commission', 'commission')->name('commission')->can('rent out commission.report');
            Route::get('daybook/{agreement_type?}', 'daybook')->name('daybook')->where('agreement_type', 'rental|lease');
        });

        // Tenant Details
        Route::name('tenant::')->prefix('tenant')->controller(TenantDetailController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('tenant detail.view');
        });

        // Maintenance
        Route::name('maintenance::')->prefix('maintenance')->controller(MaintenanceController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('maintenance.view');
            Route::get('create', 'create')->name('create')->can('maintenance.create');
            Route::get('edit/{id}', 'edit')->name('edit')->can('maintenance.edit');
            Route::get('assign/{id}', 'assign')->name('assign')->can('maintenance.assign');
            Route::get('technician', 'technician')->name('technician')->can('maintenance.technician view');
            Route::get('complaint/{id}', 'complaint')->name('complaint')->can('maintenance.view');
        });

        // Service Requests - utility connect / disconnect
        Route::name('service_request::')->prefix('service-request')->controller(ServiceRequestController::class)->group(function (): void {
            Route::get('', 'index')->name('index')->can('property service request.view');
            Route::get('create', 'create')->name('create')->can('property service request.create');
            Route::get('edit/{id}', 'edit')->name('edit')->can('property service request.view');
            Route::get('report', 'report')->name('report')->can('property service request.report');
        });
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// PUBLIC booking booking — no auth, no session. The tenant is resolved from the
// token itself (see PropertyAppointmentController::publicPage) rather than trusted
// from the host, so a link always reads its own tenant's data and nothing else.
// Rate limited because it is an unauthenticated endpoint that writes.
// ─────────────────────────────────────────────────────────────────────────────
Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('appointment/b/{token}', [PropertyAppointmentController::class, 'publicPage'])->name('property_appointment::public');

    // The page is a Vue app: it loads its slots once from here, so picking a
    // day or a time costs nothing over the network. Only booking posts back.
    Route::get('appointment/b/{token}/data', [PropertyAppointmentController::class, 'publicData'])->name('property_appointment::public.data');
    Route::post('appointment/b/{token}/book', [PropertyAppointmentController::class, 'publicBook'])->name('property_appointment::public.book');
});
