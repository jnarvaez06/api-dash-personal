<?php

namespace App\Models;

use App\Enums\BudgetFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'frequency',
    'start_date',
    'end_date',
])]
class BudgetPeriod extends Model
{
    use HasFactory;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BudgetItem::class);
    }

    protected function casts(): array
    {
        return [
            'frequency' => BudgetFrequency::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }
}
