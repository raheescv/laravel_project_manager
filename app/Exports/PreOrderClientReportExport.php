<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * The client pre-order summary as the school's sheet: the merged title on row 1,
 * the period at J3 (and the branch at A3), headings on row 5 in the dark orange
 * band, one row per item served, then the totals.
 *
 * @see \App\Actions\Student\PreOrder\ClientReportAction
 */
class PreOrderClientReportExport implements FromArray, WithCustomStartCell, WithEvents, WithHeadings, WithTitle
{
    use Exportable;

    private const BAND = '974806';

    private const BAND_TEXT = 'F2F2F2';

    private const WIDTHS = ['A' => 15.9, 'B' => 21.7, 'C' => 22.5, 'D' => 17, 'E' => 18.5, 'F' => 16.5, 'G' => 18, 'H' => 28, 'I' => 10.8, 'J' => 15.9];

    /**
     * @param  array{from: Carbon, to: Carbon, branchName: ?string, rows: list<array<string, mixed>>, quantity: float, total: float}  $report
     */
    public function __construct(public array $report) {}

    public function title(): string
    {
        return 'Client Pre-Order';
    }

    public function startCell(): string
    {
        return 'A5';
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Service Date', 'Student First Name', 'Student Last Name', 'School Reg No', 'Grade', 'Class', 'Category', 'Product', 'Quantity', 'Value'];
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

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $from = $this->report['from'];
                $to = $this->report['to'];
                $lastRow = 5 + count($this->report['rows']);
                $totalRow = $lastRow + 1;
                $band = [
                    'font' => ['bold' => true, 'name' => 'Segoe UI', 'color' => ['rgb' => self::BAND_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BAND]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ];

                $sheet->getParent()->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10);
                foreach (self::WIDTHS as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->mergeCells('A1:J1');
                $sheet->setCellValue('A1', 'Client Pre - Order Summary');
                $sheet->getStyle('A1:J1')->applyFromArray($band)->getFont()->setSize(14);
                $sheet->getRowDimension(1)->setRowHeight(23.5);

                if ($this->report['branchName']) {
                    $sheet->setCellValue('A3', $this->report['branchName']);
                    $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(11);
                }

                if ($from->isSameDay($to)) {
                    $sheet->setCellValue('J3', ExcelDate::dateTimeToExcel($from));
                    $sheet->getStyle('J3')->getNumberFormat()->setFormatCode('dd-mm-yyyy');
                } else {
                    $sheet->setCellValue('J3', $from->format('d-m-Y').' to '.$to->format('d-m-Y'));
                    $sheet->getStyle('J3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
                $sheet->getStyle('J3')->getFont()->setBold(true)->setSize(11);

                $sheet->getStyle('A5:J5')->applyFromArray($band)->getFont()->setSize(11);
                $sheet->getRowDimension(5)->setRowHeight(16.5);

                if ($lastRow >= 6) {
                    $sheet->getStyle("A6:J{$lastRow}")->applyFromArray([
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);
                    $sheet->getStyle("A6:A{$lastRow}")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
                    $sheet->getStyle("A6:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("I6:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.##');
                    $sheet->getStyle("J6:J{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                }

                $sheet->mergeCells("A{$totalRow}:H{$totalRow}");
                $sheet->setCellValue("A{$totalRow}", 'Total');
                $sheet->setCellValue("I{$totalRow}", $this->report['quantity']);
                $sheet->setCellValue("J{$totalRow}", $this->report['total']);
                $sheet->getStyle("A{$totalRow}:J{$totalRow}")->applyFromArray($band);
                $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("I{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.##');
                $sheet->getStyle("J{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');

                $sheet->freezePane('A6');
            },
        ];
    }
}
