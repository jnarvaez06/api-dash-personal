<?php

namespace App\Http\Resources;

use App\Enums\MovementType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BudgetPeriodResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'frequency' => $this->frequency,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'summary' => $this->whenLoaded('items', fn () => $this->summary()),
            'items' => BudgetItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Totales presupuestados vs reales del periodo.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        // Los aportes a metas se separan de los gastos: el dinero sigue siendo del usuario.
        [$goalItems, $items] = $this->items->partition(fn ($item) => $item->goal_id !== null);

        $sum = fn (MovementType $type, string $field) => (float) $items
            ->where('type', $type)
            ->sum(fn ($item) => (float) $item->{$field});

        $plannedIncome = $sum(MovementType::INCOME, 'planned_amount');
        $plannedExpense = $sum(MovementType::EXPENSE, 'planned_amount');
        $realIncome = $sum(MovementType::INCOME, 'real_amount');
        $realExpense = $sum(MovementType::EXPENSE, 'real_amount');
        $plannedGoals = (float) $goalItems->sum(fn ($item) => (float) $item->planned_amount);
        $realGoals = (float) $goalItems->sum(fn ($item) => (float) $item->real_amount);
        $paidCount = $this->items->filter->is_paid->count();

        $format = fn (float $value) => number_format($value, 2, '.', '');

        return [
            'planned_income' => $format($plannedIncome),
            'planned_expense' => $format($plannedExpense),
            'planned_goals' => $format($plannedGoals),
            'planned_balance' => $format($plannedIncome - $plannedExpense - $plannedGoals),
            'real_income' => $format($realIncome),
            'real_expense' => $format($realExpense),
            'real_goals' => $format($realGoals),
            'real_balance' => $format($realIncome - $realExpense - $realGoals),
            'paid_count' => $paidCount,
            'pending_count' => $this->items->count() - $paidCount,
        ];
    }
}
