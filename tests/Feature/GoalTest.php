<?php

use App\Models\Account;
use App\Models\BudgetItem;
use App\Models\BudgetPeriod;
use App\Models\Category;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function goalSetup(array $goal = []): array
{
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['initial_balance' => 1000]);

    return [$user, $account, Goal::factory()->for($user)->create($goal)];
}

function goalPayload(Account $account, Goal $goal, array $overrides = []): array
{
    return $overrides + [
        'account_id' => $account->id,
        'goal_id' => $goal->id,
        'description' => 'Aporte',
        'amount' => 300,
        'date' => '2026-10-05',
        'type' => 'expense',
    ];
}

test('store creates a goal starting today by default', function () {
    [$user] = goalSetup();

    $this->actingAs($user)->postJson('/api/goals', ['description' => 'Viaje', 'target_amount' => 5000])
        ->assertStatus(201)
        ->assertJson(['data' => [
            'description' => 'Viaje', 'target_amount' => '5000.00', 'annual_rate' => null,
            'initial_date' => Goal::today(), 'total' => '0.00', 'is_active' => true,
        ]]);
});

test('store validates the rate, its frequency and the initial date', function () {
    [$user] = goalSetup();
    $payload = ['description' => 'Viaje', 'target_amount' => 5000];

    $this->actingAs($user)->postJson('/api/goals', $payload + ['annual_rate' => 10])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['yield_frequency']]);
    $this->actingAs($user)->postJson('/api/goals', $payload + ['annual_rate' => 0, 'yield_frequency' => 'daily'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['annual_rate']]);
    $this->actingAs($user)->postJson('/api/goals', $payload + ['initial_date' => '2999-01-01'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['initial_date']]);
});

test('the estimated yield is reported apart and added to the total', function () {
    Carbon::setTestNow('2027-01-01 12:00:00');
    [$user] = goalSetup();

    $this->actingAs($user)->postJson('/api/goals', [
        'description' => 'Viaje', 'target_amount' => 2200000, 'annual_rate' => 10, 'yield_frequency' => 'monthly',
        'initial_balance' => 1000000, 'initial_date' => '2026-01-01',
    ])->assertStatus(201)->assertJson(['data' => [
        'saved' => '1000000.00', 'estimated_yield' => '100000.00', 'total' => '1100000.00', 'progress' => 50,
    ]]);
});

test('today follows the Colombian calendar day', function () {
    Carbon::setTestNow('2026-10-06 02:00:00');

    expect(Goal::today())->toBe('2026-10-05');
});

test('update can remove the rate and delete archives the goal', function () {
    [$user, , $goal] = goalSetup(['annual_rate' => 10, 'yield_frequency' => 'daily']);

    $this->actingAs($user)->putJson("/api/goals/{$goal->id}", ['annual_rate' => null])
        ->assertStatus(200)->assertJson(['data' => ['annual_rate' => null, 'yield_frequency' => null]]);
    $this->actingAs($user)->deleteJson("/api/goals/{$goal->id}")->assertStatus(200);

    expect($goal->fresh()->is_active)->toBeFalse();
});

test('goals of another user are not accessible', function () {
    [$user, $account] = goalSetup();
    $other = Goal::factory()->create();

    $this->actingAs($user)->getJson("/api/goals/{$other->id}")->assertStatus(404);
    $this->actingAs($user)->putJson("/api/goals/{$other->id}", ['description' => 'X'])->assertStatus(404);
    $this->actingAs($user)->deleteJson("/api/goals/{$other->id}")->assertStatus(404);
    $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $other))
        ->assertStatus(422)->assertJsonStructure(['errors' => ['goal_id']]);
});

test('a contribution leaves the account and enters the goal, and a withdrawal does the opposite', function () {
    [$user, $account, $goal] = goalSetup();

    $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $goal, ['is_transfer' => false]))
        ->assertStatus(200)
        ->assertJson(['data' => ['goal_id' => $goal->id, 'category_id' => null, 'is_transfer' => true, 'type' => 'expense']]);

    $this->actingAs($user)->getJson('/api/reports/balance')
        ->assertJsonPath('data.accounts.0.balance', '700.00')
        ->assertJsonPath('data.goals', ['saved' => '300.00', 'estimated_yield' => '0.00', 'total' => '300.00']);

    $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $goal, ['type' => 'income', 'amount' => 100]))
        ->assertStatus(200);

    $this->actingAs($user)->getJson('/api/reports/balance')
        ->assertJsonPath('data.accounts.0.balance', '800.00')
        ->assertJsonPath('data.goals.total', '200.00');
    $this->actingAs($user)->getJson("/api/goals/{$goal->id}")
        ->assertJson(['data' => ['contributed' => '300.00', 'withdrawn' => '100.00', 'total' => '200.00']]);
});

test('a withdrawal cannot exceed the goal total, also when editing', function () {
    [$user, $account, $goal] = goalSetup(['initial_balance' => 500]);

    $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $goal, ['type' => 'income', 'amount' => 500.01]))
        ->assertStatus(422)->assertJsonStructure(['errors' => ['amount']]);

    $id = $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $goal, ['type' => 'income', 'amount' => 400]))
        ->assertStatus(200)->json('data.id');

    $this->actingAs($user)->putJson("/api/movements/{$id}", ['amount' => 500])->assertStatus(200);
    $this->actingAs($user)->putJson("/api/movements/{$id}", ['amount' => 501])->assertStatus(422);
});

test('goal movements can be edited, filtered and deleted', function () {
    [$user, $account, $goal] = goalSetup();
    $category = Category::factory()->for($user)->create();
    $normal = $this->actingAs($user)->postJson('/api/movements', ['goal_id' => null, 'category_id' => $category->id] + goalPayload($account, $goal))
        ->assertStatus(200)->assertJson(['data' => ['is_transfer' => false, 'goal_id' => null]])->json('data.id');
    $id = $this->actingAs($user)->postJson('/api/movements', goalPayload($account, $goal))->json('data.id');

    $this->actingAs($user)->putJson("/api/movements/{$id}", ['amount' => 250, 'category_id' => $category->id])
        ->assertStatus(200)->assertJson(['data' => ['amount' => '250.00', 'category_id' => null]]);
    $this->actingAs($user)->putJson("/api/movements/{$id}", ['goal_id' => null])->assertStatus(422);
    $this->actingAs($user)->putJson("/api/movements/{$normal}", ['goal_id' => $goal->id])->assertStatus(422);

    $this->actingAs($user)->getJson("/api/movements?goal_id={$goal->id}")
        ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $id);

    $this->actingAs($user)->deleteJson("/api/movements/{$id}")->assertStatus(200);
    $this->assertDatabaseMissing('movements', ['id' => $id]);
});

test('normal movements still require a category and transfers stay locked', function () {
    [$user, $account, $goal] = goalSetup();
    $to = Account::factory()->for($user)->create();

    $this->actingAs($user)->postJson('/api/movements', ['goal_id' => null] + goalPayload($account, $goal))
        ->assertStatus(422)->assertJsonStructure(['errors' => ['category_id']]);

    $id = $this->actingAs($user)->postJson('/api/transfers', [
        'from_account_id' => $account->id, 'to_account_id' => $to->id, 'amount' => 10, 'date' => '2026-10-05',
    ])->json('data.outgoing.id');

    $this->actingAs($user)->putJson("/api/movements/{$id}", ['amount' => 5])->assertStatus(409);
    $this->actingAs($user)->deleteJson("/api/movements/{$id}")->assertStatus(409);
});

test('paying a budget item with a goal registers a contribution', function () {
    [$user, $account, $goal] = goalSetup();
    $period = BudgetPeriod::factory()->for($user)->create();
    $category = Category::factory()->for($user)->create();

    $itemId = $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/items", [
        'account_id' => $account->id, 'goal_id' => $goal->id, 'category_id' => $category->id, 'description' => 'Ahorro',
        'type' => 'expense', 'nature' => 'fixed', 'planned_amount' => 200, 'due_date' => '2026-10-05',
    ])->assertStatus(201)->assertJson(['data' => ['goal_id' => $goal->id, 'category_id' => null]])->json('data.id');

    $movementId = $this->actingAs($user)->postJson("/api/budget-items/{$itemId}/pay", ['real_amount' => 150, 'date' => '2026-10-05'])
        ->assertStatus(200)->json('data.movement_id');
    $this->assertDatabaseHas('movements', ['id' => $movementId, 'goal_id' => $goal->id, 'is_transfer' => true, 'category_id' => null, 'type' => 'expense']);

    $this->actingAs($user)->getJson("/api/budget-periods/{$period->id}")
        ->assertJson(['data' => ['summary' => [
            'planned_expense' => '0.00', 'real_expense' => '0.00', 'planned_goals' => '200.00', 'real_goals' => '150.00', 'real_balance' => '-150.00',
        ]]]);

    $this->actingAs($user)->putJson("/api/movements/{$movementId}", ['amount' => 1])->assertStatus(409);

    // Quitar la meta convierte el movimiento en un gasto normal.
    $this->actingAs($user)->putJson("/api/budget-items/{$itemId}", ['goal_id' => null, 'category_id' => $category->id])->assertStatus(200);
    $this->assertDatabaseHas('movements', ['id' => $movementId, 'goal_id' => null, 'is_transfer' => false, 'category_id' => $category->id]);

    $this->actingAs($user)->putJson("/api/budget-items/{$itemId}", ['goal_id' => $goal->id])->assertStatus(200);
    $this->actingAs($user)->getJson("/api/goals/{$goal->id}")->assertJsonPath('data.total', '150.00');

    $this->actingAs($user)->deleteJson("/api/budget-items/{$itemId}/pay")->assertStatus(200);
    $this->actingAs($user)->getJson("/api/goals/{$goal->id}")->assertJsonPath('data.total', '0.00');
});

test('an income budget item cannot have a goal', function () {
    [$user, , $goal] = goalSetup();
    $period = BudgetPeriod::factory()->for($user)->create();
    $item = BudgetItem::factory()->for($period, 'period')->create(['goal_id' => $goal->id]);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/items", [
        'goal_id' => $goal->id, 'description' => 'X', 'type' => 'income', 'nature' => 'fixed', 'planned_amount' => 200, 'due_date' => '2026-10-05',
    ])->assertStatus(422)->assertJsonStructure(['errors' => ['goal_id']]);
    $this->actingAs($user)->putJson("/api/budget-items/{$item->id}", ['type' => 'income'])->assertStatus(422);
});

test('duplicating a period keeps active goals, and archived goals cannot be paid', function () {
    [$user, $account, $goal] = goalSetup();
    $period = BudgetPeriod::factory()->for($user)->create();
    $item = BudgetItem::factory()->for($period, 'period')->create(['goal_id' => $goal->id, 'account_id' => $account->id]);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate")
        ->assertStatus(201)->assertJsonPath('data.items.0.goal_id', $goal->id);

    $goal->update(['is_active' => false]);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/duplicate")
        ->assertStatus(201)->assertJsonPath('data.items.0.goal_id', null);
    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 10])->assertStatus(422);
    $this->actingAs($user)->putJson("/api/budget-items/{$item->id}", ['goal_id' => $goal->id, 'description' => 'Y'])->assertStatus(200);
});
