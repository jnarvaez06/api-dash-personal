<?php

namespace App\Models;

use App\Enums\GoalYieldFrequency;
use App\Services\GoalYieldCalculator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'description',
    'target_amount',
    'annual_rate',
    'yield_frequency',
    'initial_balance',
    'initial_date',
    'is_active',
])]
class Goal extends Model
{
    use HasFactory;

    /**
     * La app corre en UTC: los cortes de rendimiento usan el día calendario de Colombia.
     */
    public const TIMEZONE = 'America/Bogota';

    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movements::class);
    }

    /**
     * Totales de la meta a hoy. $exceptMovementId permite evaluarla sin un movimiento que se está editando.
     *
     * @return array{contributed: float, withdrawn: float, saved: float, estimated_yield: float, pending_yield: float, total: float}
     */
    public function totals(?int $exceptMovementId = null): array
    {
        return app(GoalYieldCalculator::class)->calculate(
            $this,
            $this->movements->where('id', '!=', $exceptMovementId),
            self::today(),
        );
    }

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'annual_rate' => 'decimal:2',
            'yield_frequency' => GoalYieldFrequency::class,
            'initial_balance' => 'decimal:2',
            'initial_date' => 'date',
            'is_active' => 'boolean',
        ];
    }
}
