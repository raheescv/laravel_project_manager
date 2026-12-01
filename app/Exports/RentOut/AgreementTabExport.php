<?php

namespace App\Exports\RentOut;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * One management tab of an agreement (Services, ROI, Cheques, ...). The tab
 * builds the rows from the same data it renders, so the sheet matches the
 * screen — including ledgers whose running balance is worked out in PHP.
 */
class AgreementTabExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(public array $headings, public array $rows) {}

    /** @return list<list<mixed>> */
    public function array(): array
    {
        return $this->rows;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->headings;
    }
}
