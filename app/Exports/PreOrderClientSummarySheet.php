<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * The client pre-order summary: one row per item served on a paid pre-order day.
 *
 * @see \App\Actions\Student\PreOrder\ClientReportAction
 */
class PreOrderClientSummarySheet extends PreOrderReportSheet
{
    public function title(): string
    {
        return 'Client Pre-Order';
    }

    protected function bandTitle(): string
    {
        return 'Client Pre-Order Summary';
    }

    protected function columns(): array
    {
        return [
            'Service Date' => ['width' => 16, 'format' => 'dd-mm-yyyy'],
            'Student First Name' => ['width' => 25],
            'Student Last Name' => ['width' => 25],
            'School Reg No' => ['width' => 19],
            'Grade' => ['width' => 12],
            'Class' => ['width' => 11],
            'Category' => ['width' => 20],
            'Product' => ['width' => 32],
            'Quantity' => ['width' => 13, 'format' => '#,##0.##', 'number' => true],
            'Value' => ['width' => 14, 'format' => '#,##0.00', 'number' => true],
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return collect($this->report['rows'])->map(fn (array $row): array => [
            ExcelDate::dateTimeToExcel($row['date']),
            $row['first_name'],
            $row['last_name'],
            $row['admission_no'],
            $row['grade'],
            $row['section'],
            $row['category'],
            $row['product'],
            $row['quantity'],
            $row['value'],
        ])->all();
    }

    protected function totals(): array
    {
        return ['Quantity' => $this->report['quantity'], 'Value' => $this->report['total']];
    }
}
