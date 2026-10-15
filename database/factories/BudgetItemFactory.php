<?php

namespace Database\Factories;

use App\Enums\BudgetNature;
use App\Enums\MovementType;
use App\Models\BudgetItem;
use App\Models\BudgetPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetItem>
 */
class BudgetItemFactory extends Factory
{
    protected $model = BudgetItem::class;

    public function definition(): array
    {
        return [
            'budget_period_id' => BudgetPeriod::factory(),
            'user_id' => fn (array $attributes) => BudgetPeriod::find($attributes['budget_period_id'])->user_id,
            'category_id' => null,
            'account_id' => null,
            'description' => $this->faker->randomElement(['Arriendo', 'Servicios', 'Mercado', 'Salario']),
            'type' => MovementType::EXPENSE,
            'nature' => BudgetNature::FIXED,
            'planned_amount' => $this->faker->randomFloat(2, 10000, 2000000),
            'due_date' => '2026-10-05',
        ];
    }

    public function variable(): static
    {
        return $this->state(fn (array $attributes) => ['nature' => BudgetNature::VARIABLE]);
    }

    public function income(): static
    {
        return $this->state(fn (array $attributes) => ['type' => MovementType::INCOME]);
    }
}
