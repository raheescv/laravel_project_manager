<?php

use App\Enums\RentOut\RentOutStatus;
use App\Exports\RentOut\BookingExport;
use App\Exports\RentOut\RentOutTableExport;
use App\Models\Account;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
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

    expect($export->headings())->toContain('Sale')->not->toContain('Rent')
        ->and($export->fileName())->toBe('sales-report-2026-11-29.xlsx');
});

it('uses the accounts software columns for the sale agreement export', function (): void {
    expect((new RentOutTableExport(['agreementType' => 'lease']))->headings())->toBe([
        '#', 'Purchase Date', 'End Date', 'Vacate Date', 'Type', 'Group', 'Building', 'Property No/Unit',
        'Ownership', 'Customer', 'Mobile', 'Email', 'Nationality', 'ID No', 'Remark', 'Agreement Type',
        'Booking Type', 'Sale', 'Total Sale', 'Current Total Due', 'Total Paid', 'Remaining Payment', 'Status',
    ]);
});

it('uses the accounts software columns for the rental agreement export', function (): void {
    expect((new RentOutTableExport(['agreementType' => 'rental']))->headings())->toBe([
        '#', 'Start Date', 'End Date', 'Vacate Date', 'Type', 'Group', 'Building', 'Property No/Unit',
        'Ownership', 'Customer', 'Mobile', 'Email', 'Nationality', 'ID No', 'Remark', 'Agreement Type',
        'Booking Type', 'Rent', 'Total Rent', 'Current Total Rent', 'Total Paid', 'Remaining Payment', 'Status',
    ]);
});

it('maps each agreement row like the accounts software export', function (): void {
    $rentOut = new RentOut([
        'agreement_type' => 'lease',
        'booking_type' => 'Long Term',
        'status' => RentOutStatus::Occupied->value,
        'start_date' => '2024-02-04',
        'end_date' => '2123-01-01',
        'remark' => 'OWNER UNIT',
        'rent' => 1000000,
    ]);
    $rentOut->forceFill(['payment_term_total' => 1000000, 'total_current_rent' => 600000, 'total_paid' => 250000]);
    $rentOut->setRelation('type', new PropertyType(['name' => '1 Bedroom']));
    $rentOut->setRelation('group', new PropertyGroup(['name' => 'Bin Al Sheikh Towers']));
    $rentOut->setRelation('building', new PropertyBuilding(['name' => 'TOWER A']));
    $rentOut->setRelation('property', new Property(['number' => '1508', 'ownership' => 'Owner']));
    $rentOut->setRelation('customer', (new Account())->forceFill([
        'name' => 'Ameena', 'mobile' => '5111 3727', 'email' => 'a@example.com', 'nationality' => 'Qatar', 'id_no' => '27763402390',
    ]));

    $export = new RentOutTableExport(['agreementType' => 'lease']);

    expect($export->map($rentOut))->toBe([
        1, '04-02-2024', '01-01-2123', null, '1 Bedroom', 'Bin Al Sheikh Towers', 'TOWER A', '1508',
        'Owner', 'Ameena', '5111 3727', 'a@example.com', 'Qatar', '27763402390', 'OWNER UNIT', 'Sale',
        'Long Term', 1000000.0, 1000000.0, 600000.0, 250000.0, 350000.0, RentOutStatus::Occupied->label(),
    ])->and($export->map($rentOut)[0])->toBe(2);
});

it('labels the sale booking export as a sales booking report', function (): void {
    $export = new BookingExport(['agreementType' => 'lease']);

    expect($export->headings())->toContain('Sales')->not->toContain('Rent')
        ->and($export->fileName())->toBe('sales-booking-report-2026-11-29.xlsx');
});

it('keeps rent wording on rental exports', function (): void {
    $agreements = new RentOutTableExport(['agreementType' => 'rental']);
    $bookings = new BookingExport(['agreementType' => 'rental']);

    expect($agreements->headings())->toContain('Rent')->not->toContain('Sale')
        ->and($agreements->fileName())->toBe('rent-out-rental-2026-11-29.xlsx')
        ->and($bookings->headings())->toContain('Rent')
        ->and($bookings->fileName())->toBe('booking-rental-2026-11-29.xlsx');
});
