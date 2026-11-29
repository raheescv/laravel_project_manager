<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A barcode minted at the weighing counter for one product + weight + total.
 *
 * The barcode cart prints it in weight mode; scanning it anywhere in the
 * tenant reads the product, weight and total back from this row.
 *
 * @property int $id
 * @property int $product_id
 * @property ?int $inventory_id
 * @property ?int $product_unit_id
 * @property ?string $barcode
 * @property float $weight
 * @property float $unit_price
 * @property float $tax
 * @property float $total_price
 */
class WeighedBarcode extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<\Database\Factories\WeighedBarcodeFactory> */
    use HasFactory;

    /**
     * EAN-13 in-store range: never issued to a manufacturer, so it can't
     * clash with a printed product barcode.
     */
    public const PREFIX = '29';

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'product_id',
        'inventory_id',
        'product_unit_id',
        'barcode',
        'weight',
        'unit_price',
        'tax',
        'total_price',
        'print_count',
        'last_printed_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'weight' => 'float',
            'unit_price' => 'float',
            'tax' => 'float',
            'total_price' => 'float',
            'print_count' => 'integer',
            'last_printed_at' => 'datetime',
        ];
    }

    public static function findByBarcode(?string $barcode): ?self
    {
        $barcode = trim((string) $barcode);
        if ($barcode === '' || ! str_starts_with($barcode, self::PREFIX)) {
            return null;
        }

        return self::query()->with('product')->where('barcode', $barcode)->first();
    }

    /**
     * The unit price a sale line takes so the line total, with [taxRate] on
     * top (this label's own tax unless given), comes back to the printed total.
     */
    public function saleUnitPrice(?float $taxRate = null): float
    {
        if ($this->weight <= 0) {
            return 0.0;
        }

        $taxRate ??= $this->tax;
        $printedUnitPrice = round($this->unit_price, 4);
        if (round($printedUnitPrice * $this->weight * (1 + $taxRate / 100), 2) === round($this->total_price, 2)) {
            return $printedUnitPrice;
        }

        return round($this->total_price / ($this->weight * (1 + $taxRate / 100)), 4);
    }

    /**
     * The fields a sale line takes from a scanned weighed label. Pass
     * [taxRate] where the sale charges a fixed rate (the mobile API always
     * uses the product's), so the unit price absorbs the difference.
     *
     * @return array{weighed_barcode_id: int, barcode: string, quantity: float, unit_price: float, tax: float, total: float}
     */
    public function saleLine(?float $taxRate = null): array
    {
        return [
            'weighed_barcode_id' => $this->id,
            'barcode' => (string) $this->barcode,
            'quantity' => $this->weight,
            'unit_price' => $this->saleUnitPrice($taxRate),
            'tax' => $taxRate ?? $this->tax,
            'total' => $this->total_price,
        ];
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

    /** @return BelongsTo<ProductUnit, $this> */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
