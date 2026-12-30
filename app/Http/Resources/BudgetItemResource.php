<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BudgetItemResource extends JsonResource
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
            'budget_period_id' => $this->budget_period_id,
            'category_id' => $this->category_id,
            'account_id' => $this->account_id,
            'goal_id' => $this->goal_id,
            'description' => $this->description,
            'type' => $this->type,
            'nature' => $this->nature,
            'planned_amount' => $this->planned_amount,
            'due_date' => $this->due_date?->toDateString(),
            'real_amount' => $this->real_amount,
            'paid_at' => $this->paid_at?->toDateString(),
            'is_paid' => $this->is_paid,
            'variance' => $this->is_paid
                ? number_format((float) $this->real_amount - (float) $this->planned_amount, 2, '.', '')
                : null,
            'movement_id' => $this->movement?->id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
