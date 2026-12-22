<?php

namespace App\Exports\Templates;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ComplaintImportTemplate implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    /**
     * @return array<int, array<string, string>>
     */
    public function array(): array
    {
        return [
            ['category' => 'Plumbing', 'name' => 'Water Leakage', 'arabic_name' => 'تسرب المياه', 'description' => 'Leak from pipes, taps or ceiling', 'is_active' => 'yes'],
            ['category' => 'Plumbing', 'name' => 'Blocked Drain', 'arabic_name' => 'انسداد الصرف', 'description' => 'Sink, shower or floor drain blocked', 'is_active' => 'yes'],
            ['category' => 'Electrical', 'name' => 'Power Failure', 'arabic_name' => 'انقطاع الكهرباء', 'description' => 'No power in one or more rooms', 'is_active' => 'yes'],
            ['category' => 'Air Conditioning', 'name' => 'AC Not Cooling', 'arabic_name' => 'المكيف لا يبرد', 'description' => '', 'is_active' => 'yes'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['category', 'name', 'arabic_name', 'description', 'is_active'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '0D6EFD'],
                ],
            ],
        ];
    }
}
