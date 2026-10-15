<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum BudgetFrequency: string
{
    case BIWEEKLY = 'biweekly';
    case MONTHLY = 'monthly';

    /**
     * Fecha final por defecto de un periodo que inicia en $start.
     */
    public function endDateFrom(CarbonInterface $start): CarbonInterface
    {
        return match ($this) {
            self::BIWEEKLY => $start->copy()->addDays(14),
            self::MONTHLY => $start->copy()->addMonthNoOverflow()->subDay(),
        };
    }
}
