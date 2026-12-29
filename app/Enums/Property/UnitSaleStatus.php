<?php

namespace App\Enums\Property;

/** What an outside website may know about a unit: can it be bought or not. */
enum UnitSaleStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
}
