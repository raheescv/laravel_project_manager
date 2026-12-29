<?php

namespace App\Http\Resources\V1\Partner;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\UnitSaleStatus;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything a partner website sees of a unit. Fields are listed one by one on
 * purpose: customer, booking, payment and utility account details never belong here.
 *
 * @mixin Property
 */
class UnitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->saleStatus();

        return [
            'id' => $this->id,
            'project_id' => $this->property_group_id,
            'project' => $this->group?->name,
            'building' => $this->building?->name,
            'unit_number' => $this->number,
            'floor' => $this->floor,
            'unit_type' => $this->type?->name,
            'size_sqm' => $this->positive($this->size),
            'balcony_sqm' => $this->positive($this->balcony_size),
            'status' => $status->value,
            'sale_price' => $status === UnitSaleStatus::Available ? $this->positive($this->sale_price) : null,
        ];
    }

    /**
     * A booking leaves the unit's own status untouched until it is submitted, and
     * submitting marks the unit sold, so agreements are checked before the unit.
     */
    private function saleStatus(): UnitSaleStatus
    {
        return match (true) {
            (bool) $this->resource->getAttribute('has_sale') => UnitSaleStatus::Sold,
            (bool) $this->resource->getAttribute('has_booking') => UnitSaleStatus::Reserved,
            $this->availability_status === 'sold', $this->status === PropertyStatus::Sold => UnitSaleStatus::Sold,
            in_array($this->status, [PropertyStatus::Booked, PropertyStatus::Occupied], true) => UnitSaleStatus::Reserved,
            default => UnitSaleStatus::Available,
        };
    }

    /** Zero means "not entered" in the ERP, which must not read as a real size or price. */
    private function positive(mixed $value): ?float
    {
        return (float) $value > 0 ? (float) $value : null;
    }
}
