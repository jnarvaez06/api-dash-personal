<?php

namespace App\Enums;

enum BudgetNature: string
{
    case FIXED = 'fixed';
    case VARIABLE = 'variable';
}
