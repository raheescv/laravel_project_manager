<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Callers pass tenant_id, branch_id, created_by and updated_by: they belong to
 * the tenant world the test builds.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\KitchenProduction>
 */
class KitchenProductionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => now()->toDateString(),
            'title' => fake()->randomElement(['Morning batch', 'Lunch prep', 'Evening batch']),
            'remarks' => null,
            'status' => 'pending',
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => 'completed']);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => 'cancelled']);
    }
}
