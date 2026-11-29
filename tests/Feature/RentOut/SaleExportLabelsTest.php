<?php

use App\Exports\RentOut\BookingExport;
use App\Exports\RentOut\RentOutTableExport;
use Illuminate\Support\Carbon;

/**
 * Sale (lease) list exports are a Sales Report: the amount column reads
 * "Sales" and the file is not named after rent-out. Rentals are unchanged.
 */
beforeEach(function (): void {
    Carbon::setTestNow('2026-11-29 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('labels the sale agreement export as a sales report', function (): void {
    $export = new RentOutTableExport(['agreementType' => 'lease']);

    expect($export->headings())->toContain('Sales')->not->toContain('Rent')
        ->and($export->fileName())->toBe('sales-report-2026-11-29.xlsx');
});

it('labels the sale booking export as a sales booking report', function (): void {
    $export = new BookingExport(['agreementType' => 'lease']);

    expect($export->headings())->toContain('Sales')->not->toContain('Rent')
        ->and($export->fileName())->toBe('sales-booking-report-2026-11-29.xlsx');
});

it('keeps rent wording on rental exports', function (): void {
    $agreements = new RentOutTableExport(['agreementType' => 'rental']);
    $bookings = new BookingExport(['agreementType' => 'rental']);

    expect($agreements->headings())->toContain('Rent')->not->toContain('Sales')
        ->and($agreements->fileName())->toBe('rent-out-rental-2026-11-29.xlsx')
        ->and($bookings->headings())->toContain('Rent')
        ->and($bookings->fileName())->toBe('booking-rental-2026-11-29.xlsx');
});
