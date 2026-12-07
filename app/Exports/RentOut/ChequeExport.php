<?php

namespace App\Exports\RentOut;

use App\Models\RentOutCheque;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Cheque Management sheet. The table hands over its own filtered and sorted
 * query, so the spreadsheet always holds exactly the rows the screen matched.
 * A separately rebuilt query had drifted: it read the multi-select status
 * filter as a single value and silently dropped every other status.
 */
class ChequeExport implements FromQuery, WithHeadings, WithMapping
{
    use Exportable;

    /** @param  Builder<RentOutCheque>  $chequesQuery */
    public function __construct(public Builder $chequesQuery) {}

    public function query(): Builder
    {
        return $this->chequesQuery;
    }

    public function headings(): array
    {
        return ['#', 'Date', 'Customer', 'Building', 'Property No/Unit', 'Bank', 'Cheque No', 'Payee Name', 'Amount', 'Status'];
    }

    public function map($row): array
    {
        return [
            $row->id,
            $row->date?->format('d-m-Y'),
            $row->rentOut?->customer?->name,
            $row->rentOut?->building?->name,
            $row->rentOut?->property?->number,
            $row->bank_name,
            $row->cheque_no,
            $row->payee_name,
            $row->amount,
            $row->status?->label(),
        ];
    }
}
