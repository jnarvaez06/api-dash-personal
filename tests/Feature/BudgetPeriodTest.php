<?php

use App\Enums\BudgetNature;
use App\Models\Account;
use App\Models\BudgetItem;
use App\Models\BudgetPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('index returns only the authenticated user budget periods', function () {
    $user = User::factory()->create();
    BudgetPeriod::factory()->count(2)->for($user)->create();
    BudgetPeriod::factory()->count(3)->create();

    $this->actingAs($user)->getJson('/api/budget-periods')
        ->assertStatus(200)
        ->assertJson(['success' => true])
        ->assertJsonCount(2, 'data.data');
});

test('store calculates end date for a monthly period', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/budget-periods', [
        'name' => 'Febrero 2026',
        'frequency' => 'monthly',
        'start_date' => '2026-02-01',
    ])
        ->assertStatus(201)
        ->assertJson([
            'success' => true,
            'message' => 'Budget period created successfully.',
            'data' => ['frequency' => 'monthly', 'start_date' => '2026-02-01', 'end_date' => '2026-02-28'],
        ]);

    $this->assertDatabaseHas('budget_periods', ['user_id' => $user->id, 'name' => 'Febrero 2026']);
});

test('store calculates end date for a biweekly period', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/budget-periods', [
        'name' => 'Primera quincena',
        'frequency' => 'biweekly',
        'start_date' => '2026-10-01',
    ])
        ->assertStatus(201)
        ->assertJsonPath('data.end_date', '2026-10-15');
});

test('store fails validation with an invalid frequency', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/budget-periods', [
        'name' => 'X',
        'frequency' => 'weekly',
        'start_date' => '2026-10-01',
    ])
        ->assertStatus(422)
        ->assertJsonStructure(['success', 'message', 'data', 'errors' => ['frequency']]);
});

test('show returns items and the planned vs real summary', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->create();
    BudgetItem::factory()->for($period, 'period')->income()->create(['planned_amount' => 4000000]);
    BudgetItem::factory()->for($period, 'period')->create([
        'planned_amount' => 1200000,
        'real_amount' => 1180000,
        'paid_at' => '2026-10-05',
    ]);

    $this->actingAs($user)->getJson("/api/budget-periods/{$period->id}")
        ->assertStatus(200)
        ->assertJsonCount(2, 'data.items')
        ->assertJson(['data' => ['summary' => [
            'planned_income' => '4000000.00',
            'planned_expense' => '1200000.00',
            'planned_balance' => '2800000.00',
            'real_income' => '0.00',
            'real_expense' => '1180000.00',
            'real_balance' => '-1180000.00',
            'paid_count' => 1,
            'pending_count' => 1,
        ]]]);
});

test('show returns 404 for a period belonging to another user', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->create();

    $this->actingAs($user)->getJson("/api/budget-periods/{$period->id}")
        ->assertStatus(404)
        ->assertJson(['success' => false, 'message' => 'Resource not found.', 'data' => null]);
});

test('update rejects an end date before the start date', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->create();

    $this->actingAs($user)->patchJson("/api/budget-periods/{$period->id}", ['end_date' => '2026-09-01'])
        ->assertStatus(422);

    $this->actingAs($user)->patchJson("/api/budget-periods/{$period->id}", ['name' => 'Renombrado'])
        ->assertStatus(200)
        ->assertJsonPath('data.name', 'Renombrado');
});

test('destroy removes the period, its items and their movements', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $period = BudgetPeriod::factory()->for($user)->create();
    $item = BudgetItem::factory()->for($period, 'period')->create(['account_id' => $account->id]);

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 100])->assertStatus(200);
    $this->assertDatabaseCount('movements', 1);

    $this->actingAs($user)->deleteJson("/api/budget-periods/{$period->id}")->assertStatus(200);

    $this->assertDatabaseMissing('budget_periods', ['id' => $period->id]);
    $this->assertDatabaseCount('budget_items', 0);
    $this->assertDatabaseCount('movements', 0);
});

test('duplicate creates the next monthly period with unpaid copies of the items', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->create();
    BudgetItem::factory()->for($period, 'period')->create([
        'due_date' => '2026-10-31',
        'real_amount' => 500,
        'paid_at' => '2026-10-31',
    ]);
    BudgetItem::factory()->for($period, 'period')->variable()->create(['due_date' => '2026-10-10']);

    $response = $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", ['name' => 'Noviembre 2026'])
        ->assertStatus(201)
        ->assertJson(['data' => [
            'name' => 'Noviembre 2026',
            'frequency' => 'monthly',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]])
        ->assertJsonCount(2, 'data.items');

    $items = $response->json('data.items');
    expect(array_column($items, 'due_date'))->toBe(['2026-11-10', '2026-11-30'])
        ->and(array_column($items, 'is_paid'))->toBe([false, false]);
});

test('duplicate uses the chosen date range and sets every item to the start date', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->create();
    BudgetItem::factory()->for($period, 'period')->create(['due_date' => '2026-10-31']);
    BudgetItem::factory()->for($period, 'period')->variable()->create(['due_date' => '2026-10-10']);

    $response = $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", [
        'start_date' => '2026-11-05',
        'end_date' => '2026-12-04',
    ])
        ->assertStatus(201)
        ->assertJsonPath('data.start_date', '2026-11-05')
        ->assertJsonPath('data.end_date', '2026-12-04')
        ->assertJsonCount(2, 'data.items');

    expect(array_column($response->json('data.items'), 'due_date'))->toBe(['2026-11-05', '2026-11-05']);
});

test('duplicate computes the end date from the frequency when only start date is sent', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->biweekly()->create();

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", ['start_date' => '2026-11-01'])
        ->assertStatus(201)
        ->assertJsonPath('data.start_date', '2026-11-01')
        ->assertJsonPath('data.end_date', '2026-11-15');
});

test('duplicate validates the chosen date range', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", [
        'start_date' => '2026-11-10',
        'end_date' => '2026-11-01',
    ])->assertStatus(422)->assertJsonValidationErrors(['end_date']);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", ['end_date' => '2026-11-30'])
        ->assertStatus(422)->assertJsonValidationErrors(['start_date']);
});

test('duplicate can copy only fixed items of a biweekly period', function () {
    $user = User::factory()->create();
    $period = BudgetPeriod::factory()->for($user)->biweekly()->create();
    BudgetItem::factory()->for($period, 'period')->create(['due_date' => '2026-10-05']);
    BudgetItem::factory()->for($period, 'period')->variable()->create(['due_date' => '2026-10-06']);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate", ['only_fixed' => true])
        ->assertStatus(201)
        ->assertJsonPath('data.start_date', '2026-10-16')
        ->assertJsonPath('data.end_date', '2026-10-30')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.due_date', '2026-10-20')
        ->assertJsonPath('data.items.0.nature', BudgetNature::FIXED->value);
});
