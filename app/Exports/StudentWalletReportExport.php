<?php

namespace App\Exports;

use App\Livewire\Report\Student\WalletReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * The student wallet report as filtered (WalletReport::filteredQuery), in the
 * school's sheet layout: the headings on row 1 in a light peach band, one row
 * per student, then a Total row. Admission numbers and card numbers stay text,
 * so a leading zero or a long card UID is never turned into a number.
 *
 * Served by the web report's Export button and the mobile app's
 * Reports ▸ Wallet ▸ Excel (GET /api/v1/admin/reports/wallet/excel).
 */
class StudentWalletReportExport extends DefaultValueBinder implements FromQuery, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithTitle
{
    use Exportable;

    private const BAND = 'FCE4D6';

    private const TEXT_COLUMNS = ['A', 'F'];

    private const WIDTHS = ['A' => 16, 'B' => 26, 'C' => 9, 'D' => 9, 'E' => 10, 'F' => 22, 'G' => 11, 'H' => 12, 'I' => 12, 'J' => 12, 'K' => 14, 'L' => 14, 'M' => 14];

    public function __construct(public array $filters = []) {}

    public function title(): string
    {
        return 'Student Wallet';
    }

    public function query(): Builder
    {
        return WalletReport::filteredQuery($this->filters);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['Admission No', 'Student', 'Grade', 'Section', 'Status', 'Card', 'Card Status', 'Opening', 'Added', 'Spent', 'Order Placed Till', 'Order Placed Amount', 'Closing Balance'];
    }

    /**
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            $row->admission_no,
            $row->name,
            $row->grade,
            $row->section,
            $row->student_status,
            $row->card_uid,
            $row->card_uid ? $row->card_status : '',
            round((float) $row->opening_balance, 2),
            round((float) $row->period_in, 2),
            round((float) $row->period_out, 2),
            $row->order_placed_till ? ExcelDate::dateTimeToExcel(Carbon::parse($row->order_placed_till)) : null,
            round((float) $row->order_placed_amount, 2),
            round((float) $row->closing_balance, 2),
        ];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($cell->getRow() > 1 && in_array($cell->getColumn(), self::TEXT_COLUMNS, true) && $value !== null && $value !== '') {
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
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(1, $sheet->getHighestDataRow());
                $totalRow = $lastRow + 1;
                $grid = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '8C8C8C']]]];
                $band = [
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::BAND]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ];
                $money = '#,##0.00;[Red]-#,##0.00;"-"';

                foreach (self::WIDTHS as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getStyle('A1:M1')->applyFromArray($band);
                $sheet->getStyle('C1:E1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('H1:M1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension(1)->setRowHeight(32);

                if ($lastRow >= 2) {
                    $sheet->getStyle("C2:E{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("K2:K{$lastRow}")->getNumberFormat()->setFormatCode('dd-mmm-yyyy');
                    $sheet->getStyle("K2:K{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    foreach (['H', 'I', 'J', 'L', 'M'] as $column) {
                        $sheet->getStyle("{$column}2:{$column}{$lastRow}")->getNumberFormat()->setFormatCode($money);
                    }
                }

                $sheet->setCellValue("A{$totalRow}", 'Total');
                foreach (['H', 'I', 'J', 'L', 'M'] as $column) {
                    $sheet->setCellValue("{$column}{$totalRow}", $lastRow >= 2 ? "=SUM({$column}2:{$column}{$lastRow})" : 0);
                    $sheet->getStyle("{$column}{$totalRow}")->getNumberFormat()->setFormatCode($money);
                }
                $sheet->getStyle("A{$totalRow}:M{$totalRow}")->applyFromArray($band);

                $sheet->getStyle("A1:M{$totalRow}")->applyFromArray($grid);
                $sheet->setAutoFilter("A1:M{$lastRow}");
                $sheet->freezePane('C2');
            },
        ];
    }
}
