<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\WeighedBarcode>
 */
class WeighedBarcodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $weight = fake()->randomFloat(3, 0.1, 5);
        $unitPrice = fake()->randomFloat(2, 1, 50);

        return [
            'product_id' => Product::factory(),
            'barcode' => null,
            'weight' => $weight,
            'unit_price' => $unitPrice,
            'tax' => 0,
            'total_price' => round($weight * $unitPrice, 2),
        ];
    }
}
