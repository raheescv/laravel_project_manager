<?php

use App\Http\Controllers\LogController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\RequireSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::name('log::')->prefix('log')
        ->controller(LogController::class)->group(function (): void {
            Route::get('inventory', 'inventory')->name('inventory')->can('log.inventory');
            // The queue tables are shared by every tenant: platform admins only.
            Route::get('jobs', 'jobs')->name('jobs')->can('log.inventory')->middleware(RequireSuperAdmin::class);
            Route::get('failed-jobs', 'failedJobs')->name('failed_jobs')->can('log.inventory')->middleware(RequireSuperAdmin::class);
            Route::get('emails', 'emails')->name('emails')->can('log.email');
            Route::get('emails/{emailLog}/attachments/{index}', 'emailAttachment')->name('email_attachment')->can('log.email')->whereNumber(['emailLog', 'index']);
        });

    Route::name('report::')->prefix('report')
        ->controller(ReportController::class)->group(function (): void {
            Route::get('sale_item', 'sale_item')->name('sale_item');
            Route::get('sale_category', 'sale_category')->name('sale_category')->can('report.sale category');
            Route::get('daily_sale', 'daily_sale')->name('daily_sale')->can('report.daily sale');
            Route::get('sale_feedback', 'sale_feedback')->name('sale_feedback')->can('report.sale feedback');
            Route::get('sale_return_item', 'sale_return_item')->name('sale_return_item');
            Route::get('sale_mixed_items', 'sale_mixed_items')->name('sale_mixed_items');
            Route::get('purchase_item', 'purchase_item')->name('purchase_item');
            Route::get('tailoring_order_item', 'tailoring_order_item')->name('tailoring_order_item')->can('report.tailoring order item');
            Route::get('tailoring_order_item_tailor', 'tailoring_order_item_tailor')->name('tailoring_order_item_tailor')->can('report.tailoring order item tailor');
            Route::get('tailoring_non_delivery', 'tailoring_non_delivery')->name('tailoring_non_delivery')->can('report.tailoring non delivery');
            Route::get('purchase_return_item', 'purchase_return_item')->name('purchase_return_item');
            Route::get('day_book', 'day_book')->name('day_book');

            Route::get('daily_sales_insights', 'dailySalesInsights')->name('daily_sales_insights')->can('report.daily sales insights');

            Route::get('sales_overview', 'sales_overview')->name('sales_overview')->can('report.sales overview');
            Route::get('sale_calendar', 'sale_calendar')->name('sale_calendar')->can('report.sale calendar');
            Route::get('profit_loss', 'profit_loss')->name('profit_loss')->can('report.profit loss');
            Route::get('profit_loss_statement', 'profit_loss_statement')->name('profit_loss_statement')->can('report.profit loss statement');
            Route::get('trial_balance', 'trial_balance')->name('trial_balance')->can('report.trial balance');
            Route::get('balance_sheet', 'balance_sheet')->name('balance_sheet')->can('report.balance sheet');
            Route::get('customer', 'customer')->name('customer')->can('report.customer');
            Route::get('employee', 'employee')->name('employee')->can('report.employee');
            Route::get('product', 'product')->name('product')->can('report.product');
            Route::get('stock_analysis', 'stock_analysis')->name('stock_analysis')->can('report.stock analysis');
            Route::get('ai_generated', 'ai_generated')->name('ollama');
            Route::get('employee_productivity', 'employee_productivity')->name('employee_productivity')->can('report.employee productivity');
            Route::get('customer_callback_reminder', 'customer_callback_reminder')->name('customer_callback_reminder')->can('report.customer callback reminder');
            Route::get('customer_aging', 'customer_aging')->name('customer_aging')->can('report.customer aging');
            Route::get('day_wise_sale', 'day_wise_sale')->name('day_wise_sale')->can('report.day wise sale');
            Route::get('vendor_aging', 'vendor_aging')->name('vendor_aging')->can('report.vendor aging');
            Route::get('day_wise_tax_report', 'day_wise_tax_report')->name('day_wise_tax_report')->can('report.day wise tax report');
            Route::get('tax_report', 'tax_report')->name('tax_report')->can('report.tax report');
            Route::get('monthly_sale', 'monthly_sale')->name('monthly_sale')->can('report.monthly sale');
            Route::get('moq_day_close_sync', 'moq_day_close_sync')->name('moq_day_close_sync')->can('report.moq day close sync');
            Route::get('issue_item', 'issue_item')->name('issue_item')->can('report.issue item');
            Route::get('issue_aging', 'issue_aging')->name('issue_aging')->can('report.issue aging');
        });
});
