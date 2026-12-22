<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * One sheet of the client pre-order workbook, in the school's brown: a centred title band on
 * row 1 (the sheet's title, the branch and the period on one line), headings on row 2, one
 * striped row per line, then the totals band. Text columns are left-aligned and the trailing
 * number columns right-aligned, headings included.
 *
 * @phpstan-type Column array{width: float|int, format?: string, number?: bool}
 *
 * @see PreOrderClientReportExport
 */
abstract class PreOrderReportSheet implements FromArray, WithCustomStartCell, WithEvents, WithHeadings, WithTitle
{
    private const TITLE_FILL = '6B3205';

    private const HEADING_FILL = '974806';

    private const HEADING_TEXT = 'FFFFFF';

    private const STRIPE_FILL = 'FBF3EC';

    private const RULE = 'E2CDBB';

    private const TEXT = '2B2118';

    private const HEADING_ROW = 2;

    /**
     * @param  array{from: Carbon, to: Carbon, branchName: ?string, rows: list<array<string, mixed>>, quantity: float, total: float}  $report
     */
    public function __construct(public array $report) {}

    /**
     * The words that open the title band, before the branch and period.
     */
    abstract protected function bandTitle(): string;

    /**
     * Heading => its width, its number format, and whether it holds a number (right-aligned).
     *
     * @return array<string, Column>
     */
    abstract protected function columns(): array;

    /**
     * The totals band's figures, keyed by the heading of the number column they sit under.
     *
     * @return array<string, float|int>
     */
    abstract protected function totals(): array;

    /**
     * The branch (when filtered) and the period, as shown in the title band.
     *
     * @param  array{from: Carbon, to: Carbon, branchName: ?string}  $report
     */
    public static function caption(array $report): string
    {
        $from = $report['from'];
        $to = $report['to'];
        $period = $from->isSameDay($to) ? $from->format('d-m-Y') : $from->format('d-m-Y').' to '.$to->format('d-m-Y');

        return collect([$report['branchName'], $period])->filter()->implode('  |  ');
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
        return array_keys($this->columns());
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $columns = array_values($this->columns());
                $headings = $this->headings();
                $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
                $headingRow = self::HEADING_ROW;
                $firstRow = $headingRow + 1;
                $lastRow = $headingRow + count($this->array());
                $totalRow = $lastRow + 1;
                $firstNumber = collect($columns)->search(fn (array $column): bool => $column['number'] ?? false);

                $sheet->getParent()->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10)->getColor()->setRGB(self::TEXT);
                $sheet->setShowGridlines(false);

                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->setCellValue('A1', $this->bandTitle().'  |  '.self::caption($this->report));
                $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(34);

                $sheet->getStyle("A{$headingRow}:{$lastColumn}{$headingRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADING_FILL]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension($headingRow)->setRowHeight(22);

                if ($lastRow >= $firstRow) {
                    $sheet->getStyle("A{$firstRow}:{$lastColumn}{$lastRow}")->applyFromArray([
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => ['horizontal' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::RULE]]],
                    ]);
                    for ($row = $firstRow + 1; $row <= $lastRow; $row += 2) {
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE_FILL);
                    }
                }

                foreach ($columns as $index => $column) {
                    $letter = Coordinate::stringFromColumnIndex($index + 1);
                    $horizontal = ($column['number'] ?? false) ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT;
                    $sheet->getColumnDimension($letter)->setWidth($column['width']);
                    $sheet->getStyle("{$letter}{$headingRow}:{$letter}{$totalRow}")->getAlignment()->setHorizontal($horizontal)->setIndent(1);
                    if (isset($column['format'])) {
                        $sheet->getStyle("{$letter}{$firstRow}:{$letter}{$totalRow}")->getNumberFormat()->setFormatCode($column['format']);
                    }
                }

                $labelEnd = Coordinate::stringFromColumnIndex(max(1, (int) $firstNumber));
                if ($labelEnd !== 'A') {
                    $sheet->mergeCells("A{$totalRow}:{$labelEnd}{$totalRow}");
                }
                $sheet->setCellValue("A{$totalRow}", 'Total');
                $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                foreach ($this->totals() as $heading => $value) {
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex(array_search($heading, $headings, true) + 1).$totalRow, $value);
                }
                $sheet->getStyle("A{$totalRow}:{$lastColumn}{$totalRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => self::HEADING_TEXT]],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension($totalRow)->setRowHeight(22);

                $sheet->freezePane('A'.$firstRow);
                $sheet->getPageSetup()
                    ->setOrientation(count($columns) > 5 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
                    ->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0)
                    ->setRowsToRepeatAtTopByStartAndEnd(1, $headingRow);
                $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
            },
        ];
    }
}
