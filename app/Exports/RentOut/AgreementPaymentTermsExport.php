<?php

namespace App\Exports\RentOut;

use App\Models\RentOutPaymentTerm;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * The payment terms of one agreement, in the order the Terms tab shows them.
 */
class AgreementPaymentTermsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    private int $rowNumber = 0;

    public function __construct(
        public int $rentOutId,
        public bool $isRental = false,
        public string $sortField = 'due_date',
        public string $sortDirection = 'asc',
    ) {}

    public function query(): Builder
    {
        return RentOutPaymentTerm::query()
            ->where('rent_out_id', $this->rentOutId)
            ->orderBy($this->sortField, $this->sortDirection)
            ->orderBy('id');
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['#', 'Due Date', 'Label', $this->isRental ? 'Rent' : 'Installment', 'Discount', 'Amount', 'Paid', 'Balance', 'Status', 'Remarks'];
    }

    /**
     * @param  RentOutPaymentTerm  $row
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            ++$this->rowNumber,
            $row->due_date?->format('d-m-Y'),
            ucwords($row->label ?? ''),
            (float) $row->amount,
            (float) $row->discount,
            (float) $row->total,
            (float) ($row->paid ?? 0),
            (float) ($row->balance ?? 0),
            $row->paid_flag,
            $row->remarks,
        ];
    }
}
