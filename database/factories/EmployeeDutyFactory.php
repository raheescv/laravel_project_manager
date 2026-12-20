<?php

namespace Database\Factories;

use App\Models\EmployeeDuty;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EmployeeDuty>
 */
class EmployeeDutyFactory extends Factory
{
    /**
     * A weekly pattern day on own hours with a half-hour break.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => User::factory(),
            'weekday' => fake()->numberBetween(0, 6),
            'mode' => EmployeeDuty::OWN,
            'start_time' => '10:00',
            'end_time' => '18:00',
            'break_start' => '13:00',
            'break_end' => '13:30',
        ];
    }

    public function off(): static
    {
        return $this->state(fn (): array => ['mode' => EmployeeDuty::OFF, 'start_time' => null, 'end_time' => null, 'break_start' => null, 'break_end' => null]);
    }

    /** A change for one date instead of a weekday. */
    public function on(string $date): static
    {
        return $this->state(fn (): array => ['weekday' => null, 'date' => $date]);
    }
}
