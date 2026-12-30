<?php

use App\Enums\GoalYieldFrequency;
use App\Enums\MovementType;
use App\Models\Goal;
use App\Models\Movements;
use App\Services\GoalYieldCalculator;
use Tests\TestCase;

uses(TestCase::class);

function yieldingGoal(?GoalYieldFrequency $frequency, float $initial = 1000000): Goal
{
    return new Goal([
        'target_amount' => 5000000,
        'annual_rate' => $frequency ? 10 : null,
        'yield_frequency' => $frequency,
        'initial_balance' => $initial,
        'initial_date' => '2026-01-01',
    ]);
}

function goalMovement(MovementType $type, float $amount, string $date): Movements
{
    return new Movements(['type' => $type, 'amount' => $amount, 'date' => $date]);
}

function calculateGoal(Goal $goal, array $movements, string $asOf): array
{
    return (new GoalYieldCalculator)->calculate($goal, $movements, $asOf);
}

test('a full year yields the effective annual rate with both frequencies', function (GoalYieldFrequency $frequency) {
    $totals = calculateGoal(yieldingGoal($frequency), [], '2027-01-01');

    expect($totals['total'])->toEqualWithDelta(1100000, 0.05)
        ->and($totals['estimated_yield'])->toEqualWithDelta(100000, 0.05)
        ->and($totals['pending_yield'])->toEqual(0);
})->with([GoalYieldFrequency::DAILY, GoalYieldFrequency::MONTHLY]);

test('the monthly frequency keeps the yield pending until the month closes', function () {
    $goal = yieldingGoal(GoalYieldFrequency::MONTHLY);

    $midMonth = calculateGoal($goal, [], '2026-01-16');
    expect($midMonth['estimated_yield'])->toEqual(0)
        ->and($midMonth['pending_yield'])->toBeGreaterThan(0)
        ->and($midMonth['total'])->toEqual(1000000);

    $nextMonth = calculateGoal($goal, [], '2026-02-01');
    expect($nextMonth['pending_yield'])->toEqual(0)
        ->and($nextMonth['estimated_yield'])->toEqualWithDelta(1000000 * (1.1 ** (1 / 12) - 1), 0.01);
});

test('a goal without rate has no yield', function () {
    $totals = calculateGoal(yieldingGoal(null), [], '2027-01-01');

    expect($totals['estimated_yield'])->toEqual(0)->and($totals['total'])->toEqual(1000000);
});

test('contributions start yielding the next day and withdrawals stop yielding', function () {
    $goal = yieldingGoal(GoalYieldFrequency::DAILY, 0);
    $contribution = goalMovement(MovementType::EXPENSE, 1000000, '2026-03-10');

    expect(calculateGoal($goal, [$contribution], '2026-03-10')['estimated_yield'])->toEqual(0)
        ->and(calculateGoal($goal, [$contribution], '2026-03-11')['estimated_yield'])->toEqualWithDelta(261.16, 0.01);

    $totals = calculateGoal($goal, [$contribution, goalMovement(MovementType::INCOME, 400000, '2026-03-11')], '2026-03-11');
    expect($totals['contributed'])->toEqual(1000000)
        ->and($totals['withdrawn'])->toEqual(400000)
        ->and($totals['saved'])->toEqual(600000);
});

test('future movements count towards the total but do not yield yet', function () {
    $goal = yieldingGoal(GoalYieldFrequency::DAILY, 0);
    $totals = calculateGoal($goal, [goalMovement(MovementType::EXPENSE, 500, '2026-05-01')], '2026-04-01');

    expect($totals['total'])->toEqual(500)->and($totals['estimated_yield'])->toEqual(0);
});
