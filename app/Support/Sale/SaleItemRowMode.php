<?php

namespace App\Support\Sale;

use App\Models\Configuration;

/**
 * Settings → Sale "item row mode": with merge (the default) a product sold
 * again by the same employee raises the quantity of its line; with separate
 * every sale is a line of its own.
 */
final class SaleItemRowMode
{
    public static function merges(): bool
    {
        return (Configuration::where('key', 'sale_item_row_mode')->value('value') ?? 'merge') !== 'separate';
    }
}
