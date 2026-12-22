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
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * The client pre-order summary in the school's brown: one centred title band on row 1 (the
 * title, branch and period on one line), headings on row 2, one striped row per item
 * served, then the totals band.
 *
 * @see \App\Actions\Student\PreOrder\ClientReportAction
 */
class PreOrderClientReportExport implements FromArray, WithCustomStartCell, WithEvents, WithHeadings, WithTitle
{
    use Exportable;

    private const TITLE_FILL = '6B3205';

    private const HEADING_FILL = '974806';

    private const HEADING_TEXT = 'FFFFFF';

    private const STRIPE_FILL = 'FBF3EC';

    private const RULE = 'E2CDBB';

    private const TEXT = '2B2118';

    private const HEADING_ROW = 2;

    private const WIDTHS = ['A' => 16, 'B' => 25, 'C' => 25, 'D' => 19, 'E' => 12, 'F' => 11, 'G' => 20, 'H' => 32, 'I' => 13, 'J' => 14];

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
        return 'A'.self::HEADING_ROW;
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
     * The branch (when filtered) and the period, as shown on the right of the title band.
     */
    public function caption(): string
    {
        $from = $this->report['from'];
        $to = $this->report['to'];
        $period = $from->isSameDay($to) ? $from->format('d-m-Y') : $from->format('d-m-Y').' to '.$to->format('d-m-Y');

        return collect([$this->report['branchName'], $period])->filter()->implode('  |  ');
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $headingRow = self::HEADING_ROW;
                $firstRow = $headingRow + 1;
                $lastRow = $headingRow + count($this->report['rows']);
                $totalRow = $lastRow + 1;

                $sheet->getParent()->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10)->getColor()->setRGB(self::TEXT);
                $sheet->setShowGridlines(false);
                foreach (self::WIDTHS as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->mergeCells('A1:J1');
                $sheet->setCellValue('A1', 'Client Pre-Order Summary  |  '.$this->caption());
                $sheet->getStyle('A1:J1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(34);

                $sheet->getStyle("A{$headingRow}:J{$headingRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADING_FILL]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("I{$headingRow}:J{$headingRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getRowDimension($headingRow)->setRowHeight(22);

                if ($lastRow >= $firstRow) {
                    $sheet->getStyle("A{$firstRow}:J{$lastRow}")->applyFromArray([
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => ['horizontal' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::RULE]]],
                    ]);
                    for ($row = $firstRow + 1; $row <= $lastRow; $row += 2) {
                        $sheet->getStyle("A{$row}:J{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE_FILL);
                    }
                    $sheet->getStyle("A{$firstRow}:A{$lastRow}")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
                    $sheet->getStyle("A{$firstRow}:H{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
                    $sheet->getStyle("I{$firstRow}:J{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                    $sheet->getStyle("I{$firstRow}:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.##');
                    $sheet->getStyle("J{$firstRow}:J{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                }

                $sheet->mergeCells("A{$totalRow}:H{$totalRow}");
                $sheet->setCellValue("A{$totalRow}", 'Total');
                $sheet->setCellValue("I{$totalRow}", $this->report['quantity']);
                $sheet->setCellValue("J{$totalRow}", $this->report['total']);
                $sheet->getStyle("A{$totalRow}:J{$totalRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("I{$totalRow}:J{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
                $sheet->getStyle("I{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.##');
                $sheet->getStyle("J{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getRowDimension($totalRow)->setRowHeight(22);

                $sheet->freezePane('A'.$firstRow);
                $sheet->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0)
                    ->setRowsToRepeatAtTopByStartAndEnd(1, $headingRow);
                $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
            },
        ];
    }
}
