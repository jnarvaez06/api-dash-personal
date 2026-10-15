<?php

namespace Database\Factories;

use App\Enums\BudgetFrequency;
use App\Models\BudgetPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetPeriod>
 */
class BudgetPeriodFactory extends Factory
{
    protected $model = BudgetPeriod::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Octubre 2026',
            'frequency' => BudgetFrequency::MONTHLY,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ];
    }

    public function biweekly(): static
    {
        return $this->state(fn (array $attributes) => [
            'frequency' => BudgetFrequency::BIWEEKLY,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-15',
        ]);
    }
}
