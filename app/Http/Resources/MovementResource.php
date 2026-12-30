<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovementResource extends JsonResource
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
            'account_id' => $this->account_id,
            'category_id' => $this->category_id,
            'transfer_id' => $this->transfer_id,
            'budget_item_id' => $this->budget_item_id,
            'goal_id' => $this->goal_id,
            'description' => $this->description,
            'amount' => $this->amount,
            'date' => $this->date,
            'type' => $this->type,
            'is_transfer' => $this->is_transfer,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
