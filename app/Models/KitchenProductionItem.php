<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KitchenProductionItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'kitchen_production_id',
        'product_id',
        'inventory_id',
        'quantity',
        'unit_cost',
        'total_cost',
        'remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'unit_cost' => 'float',
            'total_cost' => 'float',
        ];
    }

    /**
     * @param  array<string, mixed>  $merge
     * @return array<string, mixed>
     */
    public static function rules(int|string $id = 0, array $merge = []): array
    {
        return array_merge([
            'kitchen_production_id' => ['required'],
            'inventory_id' => ['required'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ], $merge);
    }

    /** @return BelongsTo<KitchenProduction, $this> */
    public function kitchenProduction(): BelongsTo
    {
        return $this->belongsTo(KitchenProduction::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Inventory, $this> */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }
}
