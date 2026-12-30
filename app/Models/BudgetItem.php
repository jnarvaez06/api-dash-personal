<?php

namespace App\Models;

use App\Enums\BudgetNature;
use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'category_id',
    'account_id',
    'goal_id',
    'description',
    'type',
    'nature',
    'planned_amount',
    'due_date',
    'real_amount',
    'paid_at',
])]
class BudgetItem extends Model
{
    use HasFactory;

    public function period(): BelongsTo
    {
        return $this->belongsTo(BudgetPeriod::class, 'budget_period_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function movement(): HasOne
    {
        return $this->hasOne(Movements::class);
    }

    protected function isPaid(): Attribute
    {
        return Attribute::get(fn () => $this->real_amount !== null);
    }

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'nature' => BudgetNature::class,
            'planned_amount' => 'decimal:2',
            'real_amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'date',
        ];
    }
}
