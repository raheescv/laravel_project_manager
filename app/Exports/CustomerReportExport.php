<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * One tab of /report/customer as a sheet: the tab's headings, one row per line and,
 * when given, a bold totals row. Each tab's Livewire component builds the rows from the
 * same query the screen shows, so the file always matches the filters on screen.
 */
class CustomerReportExport implements FromArray, WithColumnFormatting, WithEvents, WithHeadings, WithTitle
{
    use Exportable;

    public const MONEY = NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1;

    public const QUANTITY = '#,##0.###';

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     * @param  list<mixed>  $totals  an empty list adds no totals row
     * @param  array<int, string>  $columnFormats  zero-based column index => number format
     */
    public function __construct(
        public string $sheetTitle,
        public array $headings,
        public array $rows,
        public array $totals = [],
        public array $columnFormats = [],
    ) {}

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return $this->totals === [] ? $this->rows : [...$this->rows, $this->totals];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->columnFormats as $index => $format) {
            $formats[Coordinate::stringFromColumnIndex($index + 1)] = $format;
        }

        return $formats;
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = Coordinate::stringFromColumnIndex(count($this->headings));

                $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '475569']],
                ]);

                if ($this->totals !== []) {
                    $totalsRow = count($this->rows) + 2;
                    $sheet->getStyle("A{$totalsRow}:{$lastColumn}{$totalsRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    ]);
                }

                foreach (range(1, count($this->headings)) as $columnIndex) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
                }

                $sheet->freezePane('A2');
            },
        ];
    }
}
