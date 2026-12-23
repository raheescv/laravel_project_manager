<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The "New Card - To be Issued" sheet, in the school's brown like the pre-order workbook:
 * row 1 is the centred title band (the title, the branch and the day on one line, as in
 * PreOrderReportSheet), row 2 the headings,
 * then one striped row per student and a closing band with the count. Columns are sized
 * to what they hold, and every value is text so a reg no or mobile keeps its leading zeros.
 *
 * @see \App\Actions\Student\Card\NewCardReportAction
 */
class NewCardReportExport extends DefaultValueBinder implements FromArray, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    use Exportable;

    public const TITLE = 'New Card - To be Issued';

    private const TITLE_FILL = '6B3205';

    private const HEADING_FILL = '974806';

    private const BAND_TEXT = 'FFFFFF';

    private const STRIPE_FILL = 'FBF3EC';

    private const RULE = 'E2CDBB';

    private const TEXT = '2B2118';

    private const MUTED_TEXT = '8C7F6D';

    /** Heading => the row key it shows. */
    private const COLUMNS = [
        'Student First Name' => 'student_first_name',
        'Student Last Name' => 'student_last_name',
        'School Reg No' => 'admission_no',
        'Grade' => 'grade',
        'Class' => 'section',
        'Parent First Name' => 'parent_first_name',
        'Parent Last Name' => 'parent_last_name',
        'Parent Email' => 'parent_email',
        'Parent Mobile' => 'parent_mobile',
    ];

    private const HEADING_ROW = 2;

    /**
     * @param  array{date: Carbon, branchName: ?string, rows: list<array<string, mixed>>}  $report
     */
    public function __construct(public array $report) {}

    public function title(): string
    {
        return 'New Cards';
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
        return array_keys(self::COLUMNS);
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return array_map(
            fn (array $row): array => array_map(fn (string $key): string => trim((string) ($row[$key] ?? '')), array_values(self::COLUMNS)),
            $this->report['rows'],
        );
    }

    /** The title band: the title, the branch and the day, as the pre-order sheets show it. */
    public function bandTitle(): string
    {
        return collect([self::TITLE, $this->report['branchName'], $this->report['date']->format('d-m-Y')])->filter()->implode('  |  ');
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($cell->getRow() > self::HEADING_ROW && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => fn (AfterSheet $event) => $this->style($event->sheet->getDelegate()),
        ];
    }

    private function style(Worksheet $sheet): void
    {
        $columnCount = count(self::COLUMNS);
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $headingRow = self::HEADING_ROW;
        $firstRow = $headingRow + 1;
        $count = count($this->report['rows']);
        $lastRow = $headingRow + max(1, $count);
        $footerRow = $lastRow + 1;

        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Segoe UI')->setSize(10)->getColor()->setRGB(self::TEXT);
        $sheet->setShowGridlines(false);

        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', $this->bandTitle());
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::BAND_TEXT]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(34);

        $sheet->getStyle("A{$headingRow}:{$lastColumn}{$headingRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::BAND_TEXT]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADING_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension($headingRow)->setRowHeight(24);

        if ($count === 0) {
            $sheet->mergeCells("A{$firstRow}:{$lastColumn}{$firstRow}");
            $sheet->setCellValue("A{$firstRow}", 'No new students registered on this day.');
            $sheet->getStyle("A{$firstRow}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => self::MUTED_TEXT]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        }

        $sheet->getStyle("A{$firstRow}:{$lastColumn}{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        for ($row = $firstRow; $row <= $lastRow; $row++) {
            $sheet->getRowDimension($row)->setRowHeight(21);
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::RULE);
            if (($row - $firstRow) % 2 === 1) {
                $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE_FILL);
            }
        }

        $sheet->mergeCells("A{$footerRow}:{$lastColumn}{$footerRow}");
        $sheet->setCellValue("A{$footerRow}", 'Total: '.$count.' '.($count === 1 ? 'card' : 'cards').' to issue');
        $sheet->getStyle("A{$footerRow}:{$lastColumn}{$footerRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::BAND_TEXT]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TITLE_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension($footerRow)->setRowHeight(22);

        $sheet->getStyle("A1:{$lastColumn}{$footerRow}")->getBorders()->getOutline()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::TITLE_FILL);

        foreach ($this->columnWidths() as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        $sheet->freezePane('A'.$firstRow);
        $sheet->setSelectedCell('A'.$firstRow);

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setHorizontalCentered(true)
            ->setRowsToRepeatAtTopByStartAndEnd(1, $headingRow);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.6);
        $sheet->getHeaderFooter()->setOddFooter('&L&8'.self::TITLE.'&R&8Page &P of &N');
    }

    /**
     * Each column as wide as its longest value or heading, within sensible bounds.
     *
     * @return list<float>
     */
    private function columnWidths(): array
    {
        $rows = $this->array();

        return array_map(function (int $index, string $heading) use ($rows): float {
            $longest = max(mb_strlen($heading), ...array_map(fn (array $row): int => mb_strlen($row[$index]), $rows ?: [[$index => '']]));

            return (float) min(max($longest + 4, 10), 42);
        }, array_keys($this->headings()), $this->headings());
    }
}
