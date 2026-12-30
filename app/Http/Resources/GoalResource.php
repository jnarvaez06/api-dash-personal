<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GoalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totals = $this->totals();
        $format = fn (float $value) => number_format($value, 2, '.', '');

        return [
            'id' => $this->id,
            'description' => $this->description,
            'target_amount' => $this->target_amount,
            'annual_rate' => $this->annual_rate,
            'yield_frequency' => $this->yield_frequency,
            'initial_balance' => $this->initial_balance,
            'initial_date' => $this->initial_date->toDateString(),
            'is_active' => $this->is_active,
            ...array_map($format, $totals),
            'progress' => round($totals['total'] / (float) $this->target_amount * 100, 1),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
