<?php

namespace App\Actions\Product\WeighedBarcode;

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\WeighedBarcode;

/**
 * The barcode for one product + weight + total: the existing one when that
 * combination was printed before, else a new one. The weight is kept to 3
 * decimals and the total to 2 before comparing, so 1.5 g and 1.500 g are
 * the same label.
 *
 * Runs without a transaction of its own: each step is one statement, a row
 * left without its barcode is completed on the next call, and a race on the
 * combination is settled by its unique index.
 */
class ResolveAction
{
    /**
     * @param  array{product_id: int, weight: float|string, total_price: float|string, unit_price?: float|string|null, tax?: float|string|null, inventory_id?: ?int, product_unit_id?: ?int, branch_id?: ?int, printed?: bool}  $data
     * @return array{success: bool, message: string, data?: WeighedBarcode}
     */
    public function execute(array $data, ?int $userId = null): array
    {
        try {
            $weight = round((float) ($data['weight'] ?? 0), 3);
            $totalPrice = round((float) ($data['total_price'] ?? 0), 2);

            if (empty($data['product_id'])) {
                throw new \InvalidArgumentException('Choose a product for the weighed barcode.');
            }
            if ($weight <= 0) {
                throw new \InvalidArgumentException('Enter a weight above zero for the weighed barcode.');
            }
            if ($totalPrice < 0) {
                throw new \InvalidArgumentException('The total price of a weighed barcode cannot be negative.');
            }

            $model = WeighedBarcode::query()->firstOrCreate(
                ['product_id' => (int) $data['product_id'], 'weight' => $weight, 'total_price' => $totalPrice],
                [
                    'branch_id' => $data['branch_id'] ?? session('branch_id'),
                    'inventory_id' => $data['inventory_id'] ?? null,
                    'product_unit_id' => $data['product_unit_id'] ?? null,
                    'unit_price' => round((float) ($data['unit_price'] ?? 0), 4),
                    'tax' => round((float) ($data['tax'] ?? 0), 2),
                    'created_by' => $userId,
                ],
            );

            if (! $model->barcode) {
                $model->barcode = $this->mint($model);
                $model->save();
            }

            if ($data['printed'] ?? false) {
                $model->increment('print_count', 1, ['last_printed_at' => now()]);
            }

            return ['success' => true, 'message' => 'Weighed barcode ready.', 'data' => $model];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
    }

    /**
     * An EAN-13 in the in-store range: the prefix, the row id padded to ten
     * digits, and the check digit. Should a product already use that number,
     * a random one in the same range is taken instead.
     */
    private function mint(WeighedBarcode $model): string
    {
        $body = WeighedBarcode::PREFIX.str_pad((string) $model->id, 10, '0', STR_PAD_LEFT);
        $barcode = $body.self::checkDigit($body);

        while ($this->isTaken($barcode)) {
            $body = WeighedBarcode::PREFIX.str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $barcode = $body.self::checkDigit($body);
        }

        return $barcode;
    }

    private function isTaken(string $barcode): bool
    {
        return Product::withTrashed()->where('barcode', $barcode)->exists()
            || Inventory::query()->where('barcode', $barcode)->exists()
            || ProductUnit::query()->where('barcode', $barcode)->exists()
            || WeighedBarcode::query()->where('barcode', $barcode)->exists();
    }

    public static function checkDigit(string $twelveDigits): int
    {
        $sum = 0;
        foreach (str_split($twelveDigits) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }
}
