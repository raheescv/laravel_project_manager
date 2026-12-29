<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithPreCalculateFormulas;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Daily Sale report on one sheet: value, item quantity and mode of payment
 * under each other, with live SUM totals. The totals are calculated on export
 * too, or phone and mail previews would show them as 0.
 *
 * @see \App\Support\Sale\DailySaleReport::build() for the shape of $report
 */
class DailySaleReportExport implements WithEvents, WithPreCalculateFormulas, WithTitle
{
    use Exportable;

    private const NAVY = '2A4B75';

    private const TOTAL_FILL = 'DFEAF5';

    private const BORDER = 'BFBFBF';

    /**
     * @param  array<string, mixed>  $report
     * @param  array{company: string, period: string, group: string, filters: string}  $heading
     */
    public function __construct(private array $report, private array $heading) {}

    public function title(): string
    {
        return 'Daily Sale Report';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $this->write($event->sheet->getDelegate());
            },
        ];
    }

    private function write(Worksheet $sheet): void
    {
        $money = '#,##0'.(currency_decimals() > 0 ? '.'.str_repeat('0', currency_decimals()) : '');
        $group = $this->heading['group'];
        $totals = $this->report['totals'];

        $sheet->setCellValueExplicit('A1', $this->heading['company'].' – Daily Sale Report', DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB(self::NAVY);
        $sheet->setCellValue('A2', 'Report date');
        $sheet->setCellValueExplicit('B2', $this->heading['period'], DataType::TYPE_STRING);
        $sheet->getStyle('A2:B2')->getFont()->setBold(true);
        if ($this->heading['filters'] !== '') {
            $sheet->setCellValueExplicit('A3', $this->heading['filters'], DataType::TYPE_STRING);
            $sheet->getStyle('A3')->getFont()->setItalic(true);
        }

        $columns = ['Bills' => fn (array $row) => $row['bills']];
        $formats = ['#,##0'];
        if ($totals['returns_count'] > 0) {
            $columns += ['Sales' => fn (array $row) => $row['sales'], 'Returns' => fn (array $row) => -$row['returns']];
            array_push($formats, $money, $money);
        }
        $columns['Total Sales'] = fn (array $row) => $row['net'];
        $formats[] = $money;
        if ($totals['tips'] != 0) {
            $columns['Tips'] = fn (array $row) => $row['tips'];
            $formats[] = $money;
        }
        $next = $this->section($sheet, 5, "Sales by {$group} (Value)", array_keys($columns), $formats, fn (array $row) => array_map(fn ($value) => $value($row), array_values($columns)));

        $itemLabels = array_column($this->report['itemColumns'], 'label');
        $next = $this->section($sheet, $next, "Item Quantity by {$group}", $itemLabels, array_fill(0, count($itemLabels), '#,##0.###;-#,##0.###;0'), fn (array $row) => array_values($row['items']), true);

        $paymentLabels = [...array_column($this->report['paymentColumns'], 'label'), 'Credit'];
        $this->section($sheet, $next, 'Sales by Mode of Payment', $paymentLabels, array_fill(0, count($paymentLabels), $money), fn (array $row) => [...array_values($row['payments']), $row['credit']], true);

        $last = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        $sheet->getColumnDimension('A')->setWidth(26);
        for ($index = 2; $index <= $last; $index++) {
            $sheet->getColumnDimensionByColumn($index)->setWidth(17);
        }
        $sheet->setShowGridlines(false);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->setSelectedCell('A1');
    }

    /**
     * One titled table. Returns the row the next one starts on.
     *
     * @param  list<string>  $labels
     * @param  list<string>  $formats
     * @param  callable(array<string, mixed>): list<float|int>  $values
     */
    private function section(Worksheet $sheet, int $top, string $title, array $labels, array $formats, callable $values, bool $withRowTotal = false): int
    {
        $header = $top + 1;
        $first = $header + 1;
        $total = $first + count($this->report['rows']);
        $lastValue = Coordinate::stringFromColumnIndex(count($labels) + 1);
        $last = Coordinate::stringFromColumnIndex(count($labels) + ($withRowTotal ? 2 : 1));

        $sheet->setCellValue("A{$top}", $title);
        $sheet->getStyle("A{$top}")->getFont()->setBold(true)->setSize(12)->getColor()->setRGB(self::NAVY);

        foreach ([$this->heading['group'], ...$labels, ...($withRowTotal ? ['TOTAL'] : [])] as $index => $label) {
            $sheet->setCellValueExplicit([$index + 1, $header], $label, DataType::TYPE_STRING);
        }

        foreach ($this->report['rows'] as $offset => $row) {
            $line = $first + $offset;
            $sheet->setCellValueExplicit("A{$line}", $row['name'], DataType::TYPE_STRING);
            foreach ($values($row) as $index => $value) {
                $sheet->setCellValueExplicit([$index + 2, $line], $value, DataType::TYPE_NUMERIC);
            }
            if ($withRowTotal) {
                $sheet->setCellValue("{$last}{$line}", "=SUM(B{$line}:{$lastValue}{$line})");
            }
        }

        $sheet->setCellValue("A{$total}", 'TOTAL');
        for ($index = 2; $index <= Coordinate::columnIndexFromString($last); $index++) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->setCellValue("{$column}{$total}", $total > $first ? "=SUM({$column}{$first}:{$column}".($total - 1).')' : 0);
            $sheet->getStyle("{$column}{$first}:{$column}{$total}")->getNumberFormat()->setFormatCode($formats[$index - 2] ?? end($formats));
        }

        $sheet->getStyle("A{$header}:{$last}{$total}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("B{$header}:{$last}{$total}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A{$header}:{$last}{$header}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['wrapText' => true],
        ]);
        $sheet->getStyle("A{$total}:{$last}{$total}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TOTAL_FILL]],
        ]);
        if ($withRowTotal && $total > $first) {
            $sheet->getStyle("{$last}{$first}:{$last}".($total - 1))->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TOTAL_FILL]],
            ]);
        }

        return $total + 2;
    }
}
