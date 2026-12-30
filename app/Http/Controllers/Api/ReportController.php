<?php

namespace App\Http\Controllers\Api;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;

#[Group('Reports', 'Reportes financieros del usuario autenticado.')]
class ReportController extends Controller
{
    #[Endpoint('Balance report', 'Balance por cada cuenta activa y balance general: initial_balance + income - expense - investment. Las metas activas se informan aparte en `goals`, con su rendimiento estimado; no suman al balance general.')]
    #[Response(status: 200, content: [
        'success' => true,
        'message' => 'Balance report retrieved successfully.',
        'data' => [
            'accounts' => [[
                'account_id' => 1,
                'name' => 'Cuenta de ahorros',
                'type' => 'bank_account',
                'initial_balance' => '1500000.00',
                'income' => '500000.00',
                'expense' => '200000.00',
                'investment' => '0.00',
                'balance' => '1800000.00',
            ]],
            'general' => [
                'initial_balance' => '1500000.00',
                'income' => '500000.00',
                'expense' => '200000.00',
                'investment' => '0.00',
                'balance' => '1800000.00',
            ],
            'goals' => [
                'saved' => '4000000.00',
                'estimated_yield' => '120000.00',
                'total' => '4120000.00',
            ],
        ],
    ])]
    public function balance(Request $request)
    {
        $accounts = $request->user()->accounts()
            ->where('is_active', true)
            ->withSum(['movements as income_sum' => fn ($q) => $q->where('type', MovementType::INCOME->value)], 'amount')
            ->withSum(['movements as expense_sum' => fn ($q) => $q->where('type', MovementType::EXPENSE->value)], 'amount')
            ->withSum(['movements as investment_sum' => fn ($q) => $q->where('type', MovementType::INVESTMENT->value)], 'amount')
            ->get();

        $general = ['initial_balance' => 0, 'income' => 0, 'expense' => 0, 'investment' => 0, 'balance' => 0];

        $data = $accounts->map(function ($account) use (&$general) {
            $initialBalance = (float) $account->initial_balance;
            $income = (float) ($account->income_sum ?? 0);
            $expense = (float) ($account->expense_sum ?? 0);
            $investment = (float) ($account->investment_sum ?? 0);
            $balance = $initialBalance + $income - $expense - $investment;

            $general['initial_balance'] += $initialBalance;
            $general['income'] += $income;
            $general['expense'] += $expense;
            $general['investment'] += $investment;
            $general['balance'] += $balance;

            return [
                'account_id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'initial_balance' => number_format($initialBalance, 2, '.', ''),
                'income' => number_format($income, 2, '.', ''),
                'expense' => number_format($expense, 2, '.', ''),
                'investment' => number_format($investment, 2, '.', ''),
                'balance' => number_format($balance, 2, '.', ''),
            ];
        })->values();

        $general = array_map(fn ($value) => number_format($value, 2, '.', ''), $general);

        $goals = ['saved' => 0, 'estimated_yield' => 0, 'total' => 0];

        foreach ($request->user()->goals()->where('is_active', true)->with('movements')->get() as $goal) {
            $totals = $goal->totals();
            foreach (array_keys($goals) as $key) {
                $goals[$key] += $totals[$key];
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Balance report retrieved successfully.',
            'data' => [
                'accounts' => $data,
                'general' => $general,
                'goals' => array_map(fn ($value) => number_format($value, 2, '.', ''), $goals),
            ],
        ]);
    }
}
