<?php

use App\Models\Account;
use App\Models\BudgetItem;
use App\Models\BudgetPeriod;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function budgetSetup(): array
{
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create(['initial_balance' => 1000]);
    $category = Category::factory()->for($user)->create();
    $period = BudgetPeriod::factory()->for($user)->create();
    $item = BudgetItem::factory()->for($period, 'period')->create([
        'account_id' => $account->id,
        'category_id' => $category->id,
        'planned_amount' => 300,
    ]);

    return [$user, $account, $category, $period, $item];
}

test('store adds an item to the period', function () {
    [$user, $account, $category, $period] = budgetSetup();

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/items", [
        'category_id' => $category->id,
        'account_id' => $account->id,
        'description' => 'Salario',
        'type' => 'income',
        'nature' => 'fixed',
        'planned_amount' => 4000000,
        'due_date' => '2026-10-30',
    ])
        ->assertStatus(201)
        ->assertJson(['success' => true, 'data' => ['description' => 'Salario', 'type' => 'income', 'is_paid' => false]]);

    $this->assertDatabaseHas('budget_items', ['budget_period_id' => $period->id, 'user_id' => $user->id, 'description' => 'Salario']);
});

test('store rejects a due date outside the period and investment type', function () {
    [$user, , , $period] = budgetSetup();
    $payload = ['description' => 'X', 'type' => 'expense', 'nature' => 'fixed', 'planned_amount' => 10];

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/items", $payload + ['due_date' => '2026-11-01'])
        ->assertStatus(422)
        ->assertJson(['message' => 'The due date must be within the budget period.']);

    $this->actingAs($user)->postJson("/api/budget-periods/{$period->id}/items", ['type' => 'investment', 'due_date' => '2026-10-05'] + $payload)
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => ['type']]);
});

test('store returns 404 for a period of another user', function () {
    [$user] = budgetSetup();
    $other = BudgetPeriod::factory()->create();

    $this->actingAs($user)->postJson("/api/budget-periods/{$other->id}/items", [
        'description' => 'X', 'type' => 'expense', 'nature' => 'fixed', 'planned_amount' => 10, 'due_date' => '2026-10-05',
    ])->assertStatus(404);
});

test('pay creates a movement with the item type, account and real amount', function () {
    [$user, $account, $category, , $item] = budgetSetup();

    $response = $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", [
        'real_amount' => 280,
        'date' => '2026-10-05',
    ])
        ->assertStatus(200)
        ->assertJson(['data' => ['is_paid' => true, 'real_amount' => '280.00', 'paid_at' => '2026-10-05', 'variance' => '-20.00']]);

    $this->assertDatabaseHas('movements', [
        'id' => $response->json('data.movement_id'),
        'user_id' => $user->id,
        'account_id' => $account->id,
        'category_id' => $category->id,
        'budget_item_id' => $item->id,
        'amount' => 280,
        'date' => '2026-10-05',
        'type' => 'expense',
        'is_transfer' => false,
    ]);

    $this->actingAs($user)->getJson('/api/reports/balance')
        ->assertJsonPath('data.accounts.0.balance', '720.00');
});

test('paying twice updates the existing movement instead of duplicating it', function () {
    [$user, $account, , , $item] = budgetSetup();
    $otherAccount = Account::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 280])->assertStatus(200);
    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 310, 'account_id' => $otherAccount->id])
        ->assertStatus(200)
        ->assertJsonPath('data.account_id', $otherAccount->id);

    $this->assertDatabaseCount('movements', 1);
    $this->assertDatabaseHas('movements', ['budget_item_id' => $item->id, 'amount' => 310, 'account_id' => $otherAccount->id]);
});

test('pay requires an account when the item has none', function () {
    [$user, , , $period] = budgetSetup();
    $item = BudgetItem::factory()->for($period, 'period')->create(['account_id' => null]);

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 100])
        ->assertStatus(422)
        ->assertJson(['message' => 'An account is required to pay this budget item.']);

    $this->assertDatabaseCount('movements', 0);
});

test('updating a paid item syncs its movement', function () {
    [$user, , , , $item] = budgetSetup();
    $newCategory = Category::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 280])->assertStatus(200);

    $this->actingAs($user)->patchJson("/api/budget-items/{$item->id}", [
        'description' => 'Arriendo apto',
        'category_id' => $newCategory->id,
        'planned_amount' => 350,
    ])
        ->assertStatus(200)
        ->assertJsonPath('data.planned_amount', '350.00');

    $this->assertDatabaseHas('movements', [
        'budget_item_id' => $item->id,
        'description' => 'Arriendo apto',
        'category_id' => $newCategory->id,
        'amount' => 280,
    ]);

    $this->actingAs($user)->patchJson("/api/budget-items/{$item->id}", ['account_id' => null])
        ->assertStatus(422);
});

test('unpay deletes the movement and clears the real value', function () {
    [$user, , , , $item] = budgetSetup();

    $this->actingAs($user)->deleteJson("/api/budget-items/{$item->id}/pay")->assertStatus(409);

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 280])->assertStatus(200);
    $this->actingAs($user)->deleteJson("/api/budget-items/{$item->id}/pay")
        ->assertStatus(200)
        ->assertJson(['data' => ['is_paid' => false, 'real_amount' => null, 'paid_at' => null, 'movement_id' => null]]);

    $this->assertDatabaseCount('movements', 0);
});

test('destroy deletes the item and its movement', function () {
    [$user, , , , $item] = budgetSetup();

    $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 280])->assertStatus(200);
    $this->actingAs($user)->deleteJson("/api/budget-items/{$item->id}")->assertStatus(200);

    $this->assertDatabaseMissing('budget_items', ['id' => $item->id]);
    $this->assertDatabaseCount('movements', 0);
});

test('budget movements cannot be modified or deleted from the movements endpoints', function () {
    [$user, , , , $item] = budgetSetup();

    $movementId = $this->actingAs($user)->postJson("/api/budget-items/{$item->id}/pay", ['real_amount' => 280])
        ->json('data.movement_id');

    $this->actingAs($user)->patchJson("/api/movements/{$movementId}", ['amount' => 1])
        ->assertStatus(409)
        ->assertJson(['message' => 'Budget movements must be managed from their budget item.']);

    $this->actingAs($user)->deleteJson("/api/movements/{$movementId}")->assertStatus(409);
});

test('items of another user return 404', function () {
    [$user] = budgetSetup();
    [, , , , $foreignItem] = budgetSetup();

    $this->actingAs($user)->postJson("/api/budget-items/{$foreignItem->id}/pay", ['real_amount' => 1])->assertStatus(404);
    $this->actingAs($user)->deleteJson("/api/budget-items/{$foreignItem->id}")->assertStatus(404);
});
