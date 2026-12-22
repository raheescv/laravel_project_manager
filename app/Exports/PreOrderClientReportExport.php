<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The client pre-order workbook: the summary (one row per item served) and the period's
 * "To Prepare" item totals, both in the school's brown.
 *
 * @see \App\Actions\Student\PreOrder\ClientReportAction
 */
class PreOrderClientReportExport implements WithMultipleSheets
{
    use Exportable;

    /**
     * @param  array{from: Carbon, to: Carbon, branchName: ?string, rows: list<array<string, mixed>>, quantity: float, total: float}  $report
     */
    public function __construct(public array $report) {}

    /**
     * @return list<PreOrderReportSheet>
     */
    public function sheets(): array
    {
        return [
            new PreOrderClientSummarySheet($this->report),
            new PreOrderToPrepareSheet($this->report),
        ];
    }
}
