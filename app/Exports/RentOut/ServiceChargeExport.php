<?php

namespace App\Exports\RentOut;

use App\Actions\RentOut\Report\GetServiceChargeReportRowsAction;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The service charge report opened up to its invoices: one row per invoice, with
 * what was paid on it and what is outstanding. Both read from the same action, so
 * an agreement's invoices always add up to its row on the screen.
 */
class ServiceChargeExport implements FromCollection, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles, WithTitle
{
    use Exportable;

    /** Last column letter — bump alongside headings(). */
    private const LAST_COLUMN = 'V';

    private int $rowNumber = 0;

    public function __construct(public array $filters = []) {}

    public function title(): string
    {
        return 'Sale Service Charges';
    }

    public function collection()
    {
        return (new GetServiceChargeReportRowsAction())->invoices($this->filters);
    }

    public function headings(): array
    {
        return [
            '#',
            'Invoice No',
            'Invoice Date',
            'Customer',
            'Group',
            'Building',
            'Property No',
            'Property Type',
            'Ownership',
            'Invoice Period From',
            'Invoice Period To',
            'Months',
            'Days',
            'Unit Size',
            'Per Sq M Price',
            'Per Day Price',
            'Invoice Amount',
            'Paid Amount',
            'Outstanding Balance',
            'Status',
            'Remark',
            'Reason',
        ];
    }

    public function map($row): array
    {
        ['agreement' => $agreement, 'invoice' => $invoice] = $row;

        return [
            ++$this->rowNumber,
            $invoice->invoice_no,
            $this->date($invoice->invoice_date),
            $agreement->customer_name,
            $agreement->group_name,
            $agreement->building_name,
            $agreement->property_number,
            $agreement->type_name,
            $agreement->ownership ? ucfirst($agreement->ownership) : '',
            $this->date($invoice->start_date),
            $this->date($invoice->end_date),
            (int) $invoice->no_of_months,
            (int) $invoice->no_of_days,
            $invoice->unit_size !== null ? (float) $invoice->unit_size : null,
            $invoice->per_square_meter_price !== null ? (float) $invoice->per_square_meter_price : null,
            $invoice->per_day_price !== null ? (float) $invoice->per_day_price : null,
            (float) $invoice->amount,
            (float) $invoice->paid,
            (float) $invoice->balance,
            ucfirst($invoice->status),
            $invoice->remark ?: $invoice->description,
            $invoice->reason,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $highest = $sheet->getHighestRow();
        $lastCol = self::LAST_COLUMN;

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0D6EFD']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        if ($highest > 1) {
            $sheet->getStyle("A1:{$lastCol}{$highest}")->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D4D4D4']],
                ],
            ]);

            // Unit size / prices, then the money columns.
            $sheet->getStyle("N2:P{$highest}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("Q2:S{$highest}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("L2:S{$highest}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("Q2:S{$highest}")->getFont()->setBold(true);

            // Totals row, so the workbook reconciles on its own.
            $total = $highest + 1;
            $sheet->setCellValue("A{$total}", 'Total');
            $sheet->setCellValue("Q{$total}", "=SUM(Q2:Q{$highest})");
            $sheet->setCellValue("R{$total}", "=SUM(R2:R{$highest})");
            $sheet->setCellValue("S{$total}", "=SUM(S2:S{$highest})");
            $sheet->getStyle("A{$total}:{$lastCol}{$total}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F3F5']],
            ]);
            $sheet->getStyle("Q{$total}:S{$total}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("Q{$total}:S{$total}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->freezePane('A2');

        return [];
    }

    private function date($value): string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d-m-Y') : '';
    }
}
