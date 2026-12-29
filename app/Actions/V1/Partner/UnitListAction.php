<?php

namespace App\Actions\V1\Partner;

use App\Enums\RentOut\AgreementType;
use App\Enums\RentOut\RentOutStatus;
use App\Models\ApiClient;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;

/**
 * The units a partner may read. The projects come from the client's own record,
 * never from the request, so no parameter can widen it.
 */
class UnitListAction
{
    /**
     * @return Builder<Property>
     */
    public function query(ApiClient $client): Builder
    {
        return Property::query()
            ->select([
                'id', 'property_group_id', 'property_building_id', 'property_type_id',
                'number', 'floor', 'size', 'balcony_size', 'sale_price', 'status', 'availability_status',
            ])
            ->whereIn('property_group_id', $client->groups()->pluck('property_groups.id'))
            ->where('flag', 'active')
            ->with(['group:id,name', 'building:id,name', 'type:id,name'])
            ->withExists([
                'rentOuts as has_sale' => fn ($query) => $query
                    ->where('agreement_type', AgreementType::Lease)
                    ->where('status', RentOutStatus::Occupied),
                'rentOuts as has_booking' => fn ($query) => $query->where('status', RentOutStatus::Booked),
            ])
            ->orderBy('property_group_id')
            ->orderBy('property_building_id')
            ->orderBy('number')
            ->orderBy('id');
    }
}
