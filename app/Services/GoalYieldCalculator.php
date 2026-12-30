<?php

namespace App\Services;

use App\Enums\GoalYieldFrequency;
use App\Enums\MovementType;
use App\Models\Goal;
use App\Models\Movements;
use DateTimeImmutable;

/**
 * Estima el rendimiento de una meta a partir de su tasa EA, día a día y con el saldo de cierre.
 * No guarda nada: el valor es aproximado y se recalcula en cada consulta.
 */
class GoalYieldCalculator
{
    /**
     * @param  iterable<Movements>  $movements  Aportes (expense) y retiros (income) de la meta.
     * @param  string  $asOf  Fecha de corte (YYYY-MM-DD). Ese día todavía no ha rendido.
     * @return array{contributed: float, withdrawn: float, saved: float, estimated_yield: float, pending_yield: float, total: float}
     */
    public function calculate(Goal $goal, iterable $movements, string $asOf): array
    {
        $initialBalance = (float) $goal->initial_balance;
        $contributed = 0.0;
        $withdrawn = 0.0;
        $changes = [$goal->initial_date->toDateString() => $initialBalance];

        foreach ($movements as $movement) {
            $amount = (float) $movement->amount;
            $date = substr((string) $movement->date, 0, 10);

            if ($movement->type === MovementType::INCOME) {
                $withdrawn += $amount;
                $amount = -$amount;
            } else {
                $contributed += $amount;
            }

            $changes[$date] = ($changes[$date] ?? 0) + $amount;
        }

        [$credited, $pending] = $this->accrue($goal, $changes, $asOf);
        $saved = $initialBalance + $contributed - $withdrawn;

        return [
            'contributed' => round($contributed, 2),
            'withdrawn' => round($withdrawn, 2),
            'saved' => round($saved, 2),
            'estimated_yield' => round($credited, 2),
            'pending_yield' => round($pending, 2),
            'total' => round(round($saved, 2) + round($credited, 2), 2),
        ];
    }

    /**
     * @param  array<string, float>  $changes  Cambio del saldo por fecha.
     * @return array{0: float, 1: float} Rendimiento ya abonado y rendimiento acumulado por abonar.
     */
    private function accrue(Goal $goal, array $changes, string $asOf): array
    {
        $rate = (float) $goal->annual_rate / 100;

        if ($rate <= 0) {
            return [0.0, 0.0];
        }

        $monthly = $goal->yield_frequency === GoalYieldFrequency::MONTHLY;
        $periodRate = (1 + $rate) ** (1 / ($monthly ? 12 : 365)) - 1;

        $principal = 0.0;
        $credited = 0.0;
        $pending = 0.0;
        $day = new DateTimeImmutable(min(array_keys($changes)));

        while (($key = $day->format('Y-m-d')) < $asOf) {
            $principal += $changes[$key] ?? 0;
            $balance = max(0, $principal + $credited);

            if ($monthly) {
                $daysInMonth = (int) $day->format('t');
                $pending += $balance * $periodRate / $daysInMonth;

                // Al cerrar el mes se abona lo acumulado.
                if ((int) $day->format('j') === $daysInMonth) {
                    $credited += $pending;
                    $pending = 0.0;
                }
            } else {
                $credited += $balance * $periodRate;
            }

            $day = $day->modify('+1 day');
        }

        return [$credited, $pending];
    }
}
