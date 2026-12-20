<?php

use App\Http\Controllers\TicketCommentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketImportController;
use App\Http\Controllers\TicketShareController;
use App\Http\Controllers\TicketStatusController;
use Illuminate\Support\Facades\Route;

// A signed, expiring link opens one ticket (description, comments, attachments)
// as JSON without a login; the signature covers the host, so it only ever reads
// the tenant it was issued on.
Route::get('ticket/share/{id}', [TicketShareController::class, 'show'])
    ->whereNumber('id')
    ->middleware('signed')
    ->name('ticket::share');

Route::middleware('auth')->group(function (): void {
    Route::name('ticket::')->prefix('ticket')->group(function (): void {
        Route::get('', [TicketController::class, 'index'])->name('index')->can('ticket.view');
        Route::get('report', [TicketController::class, 'report'])->name('report')->can('ticket.view');
        Route::get('import', [TicketController::class, 'import'])->name('import')->can('ticket.import');

        Route::name('api::')->prefix('api')->group(function (): void {
            Route::controller(TicketController::class)->group(function (): void {
                Route::get('board', 'board')->name('board')->can('ticket.view');
                Route::get('report', 'reportRows')->name('report')->can('ticket.view');
                Route::post('', 'store')->name('store')->can('ticket.create');
                Route::put('order', 'reorder')->name('reorder')->can('ticket.edit');
                Route::get('{id}', 'show')->whereNumber('id')->name('show')->can('ticket.view');
                Route::post('{id}', 'update')->whereNumber('id')->name('update')->can('ticket.edit');
                Route::patch('{id}/status', 'status')->whereNumber('id')->name('status')->can('ticket.edit');
                Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy')->can('ticket.delete');
                Route::get('{id}/share-link', [TicketShareController::class, 'link'])->whereNumber('id')->name('share-link')->can('ticket.view');
                Route::delete('{id}/attachment/{attachmentId}', 'destroyAttachment')->whereNumber(['id', 'attachmentId'])->name('attachment.destroy')->can('ticket.edit');
            });

            Route::controller(TicketCommentController::class)->name('comment::')->group(function (): void {
                Route::post('{id}/comment', 'store')->whereNumber('id')->name('store')->can('ticket.comment');
                Route::put('{id}/comment/{commentId}', 'update')->whereNumber(['id', 'commentId'])->name('update')->can('ticket.comment');
                Route::delete('{id}/comment/{commentId}', 'destroy')->whereNumber(['id', 'commentId'])->name('destroy')->can('ticket.comment');
            });

            Route::controller(TicketStatusController::class)->name('status::')->prefix('statuses')->group(function (): void {
                Route::get('', 'index')->name('index')->can('ticket.manage board');
                Route::post('', 'store')->name('store')->can('ticket.manage board');
                Route::put('order', 'reorder')->name('reorder')->can('ticket.manage board');
                Route::put('{statusId}', 'update')->whereNumber('statusId')->name('update')->can('ticket.manage board');
                Route::delete('{statusId}', 'destroy')->whereNumber('statusId')->name('destroy')->can('ticket.manage board');
            });

            Route::controller(TicketImportController::class)->name('import::')->prefix('import')->group(function (): void {
                Route::get('template', 'template')->name('template')->can('ticket.import');
                Route::post('upload', 'upload')->name('upload')->can('ticket.import');
                Route::post('sheet', 'sheet')->name('sheet')->can('ticket.import');
                Route::post('review', 'review')->name('review')->can('ticket.import');
                Route::post('commit', 'commit')->name('commit')->can('ticket.import');
            });
        });
    });
});
