<?php

namespace App\Exports\RentOut;

use App\Models\RentOutTransaction;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * The Payment tab of one agreement. The tab hands over its own filtered and
 * sorted query so the sheet always matches what is on screen; money that left
 * (Transfer Out / Payout debits) is exported as a negative amount.
 */
class AgreementPaymentsExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    private int $rowNumber = 0;

    /** @param  Builder<RentOutTransaction>  $paymentsQuery */
    public function __construct(public Builder $paymentsQuery) {}

    public function query(): Builder
    {
        return $this->paymentsQuery;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['#', 'Date', 'Due Date', 'Cheque Date', 'Source', 'Group', 'Category', 'Reason', 'Payment Mode', 'Cheque No', 'Amount', 'Remark', 'Created At'];
    }

    /**
     * @param  RentOutTransaction  $row
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            ++$this->rowNumber,
            $row->date?->format('d-m-Y'),
            $row->due_date?->format('d-m-Y'),
            $row->cheque_date?->format('d-m-Y'),
            $row->source,
            $row->group,
            $row->categoryAccount?->name,
            $row->reason,
            $row->account?->name,
            $row->cheque_no,
            $row->debit > 0 ? -1 * (float) $row->debit : (float) $row->credit,
            $row->remark,
            $row->created_at?->format('d-m-Y h:i A'),
        ];
    }
}
