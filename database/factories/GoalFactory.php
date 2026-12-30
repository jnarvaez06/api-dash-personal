<?php

namespace Database\Factories;

use App\Enums\GoalYieldFrequency;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Goal>
 */
class GoalFactory extends Factory
{
    protected $model = Goal::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'description' => $this->faker->randomElement(['Viaje', 'Fondo de emergencia', 'Moto']),
            'target_amount' => 10000000,
            'annual_rate' => null,
            'yield_frequency' => null,
            'initial_balance' => 0,
            'initial_date' => Goal::today(),
            'is_active' => true,
        ];
    }

    public function yielding(float $rate = 10, GoalYieldFrequency $frequency = GoalYieldFrequency::DAILY): static
    {
        return $this->state(fn (array $attributes) => ['annual_rate' => $rate, 'yield_frequency' => $frequency]);
    }
}
