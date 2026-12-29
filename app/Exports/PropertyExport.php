<?php

namespace App\Exports;

use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class PropertyExport implements FromQuery, WithColumnFormatting, WithHeadings, WithMapping
{
    use Exportable;

    public function __construct(public array $filters = []) {}

    public function query(): Builder
    {
        return Property::with(['branch', 'group', 'building.group', 'type', 'createdUser', 'updatedUser'])
            ->when($this->filters['search'] ?? '', function ($query, $value) {
                return $query->where(function ($q) use ($value) {
                    $q->where('number', 'like', "%{$value}%")
                        ->orWhere('floor', 'like', "%{$value}%")
                        ->orWhere('gas_meter_number', 'like', "%{$value}%")
                        ->orWhere('water_number', 'like', "%{$value}%")
                        ->orWhere('btu_number', 'like', "%{$value}%");
                });
            })
            ->when($this->filters['filterGroup'] ?? '', function ($query, $value) {
                return $query->where('property_group_id', $value);
            })
            ->when($this->filters['filterBuilding'] ?? '', function ($query, $value) {
                return $query->where('property_building_id', $value);
            })
            ->when($this->filters['filterType'] ?? '', function ($query, $value) {
                return $query->where('property_type_id', $value);
            })
            ->when($this->filters['filterStatus'] ?? '', function ($query, $value) {
                return $query->where('status', $value);
            })
            ->when($this->filters['filterAvailabilityStatus'] ?? '', function ($query, $value) {
                return $query->where('availability_status', $value);
            })
            ->when($this->filters['filterFlag'] ?? '', function ($query, $value) {
                return $query->where('flag', $value);
            })
            ->when($this->filters['filterOwnership'] ?? '', function ($query, $value) {
                return $query->where('ownership', $value);
            })
            ->orderBy('number');
    }

    public function headings(): array
    {
        return [
            '#',
            'Branch',
            'Number',
            'Code',
            'Unit No',
            'Type',
            'Group',
            'Building',
            'Floor',
            'Rooms',
            'Hall',
            'Kitchen',
            'Toilet',
            'Size',
            'Balcony Size',
            'Rent',
            'Sale Price',
            'Ownership',
            'Electricity',
            'Kahramaa',
            'Gas Meter Number',
            'Water Number',
            'BTU Number',
            'Parking',
            'Furniture',
            'Status',
            'Availability Status',
            'Flag',
            'Remark',
            'Description',
            'Floor Plan',
            'Created By',
            'Updated By',
            'Created At',
            'Updated At',
        ];
    }

    /**
     * @param  Property  $row
     */
    public function map($row): array
    {
        return [
            $row->id,
            $row->branch?->name,
            $row->number,
            $row->code,
            $row->unit_no,
            $row->type?->name,
            $row->group->name ?? $row->building?->group?->name,
            $row->building?->name,
            $row->floor,
            $row->rooms,
            $row->hall,
            $row->kitchen,
            $row->toilet,
            $row->size,
            $row->balcony_size,
            $row->rent,
            $row->sale_price,
            $row->ownership,
            $row->electricity,
            $row->kahramaa,
            $row->gas_meter_number,
            $row->water_number,
            $row->btu_number,
            $row->parking,
            $row->furniture,
            $row->status->label(),
            ucfirst($row->availability_status ?? ''),
            ucfirst($row->flag ?? ''),
            $row->remark,
            $row->description,
            $row->floor_plan ? asset('storage/'.$row->floor_plan) : null,
            $row->createdUser?->name,
            $row->updatedUser?->name,
            $row->created_at ? systemDateTime($row->created_at) : null,
            $row->updated_at ? systemDateTime($row->updated_at) : null,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'N' => NumberFormat::FORMAT_NUMBER_00,
            'O' => NumberFormat::FORMAT_NUMBER_00,
            'P' => NumberFormat::FORMAT_NUMBER_00,
            'Q' => NumberFormat::FORMAT_NUMBER_00,
        ];
    }
}
