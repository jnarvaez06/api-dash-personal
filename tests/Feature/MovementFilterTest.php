<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createMovement(User $user, Account $account, Category $category, string $date): void
{
    $user->movements()->create([
        'account_id' => $account->id,
        'category_id' => $category->id,
        'description' => "Movimiento {$date}",
        'amount' => 1000,
        'date' => $date,
        'type' => 'expense',
    ]);
}

test('index filters movements by date range inclusively', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $category = Category::factory()->for($user)->create();

    foreach (['2026-07-31', '2026-08-01', '2026-08-15', '2026-08-31', '2026-09-01'] as $date) {
        createMovement($user, $account, $category, $date);
    }

    $response = $this->actingAs($user)->getJson('/api/movements?date_from=2026-08-01&date_to=2026-08-31');

    $response->assertStatus(200)->assertJsonCount(3, 'data.data');
});

test('index filters movements by account and category', function () {
    $user = User::factory()->create();
    $accountA = Account::factory()->for($user)->create();
    $accountB = Account::factory()->for($user)->create();
    $categoryA = Category::factory()->for($user)->create();
    $categoryB = Category::factory()->for($user)->create();

    createMovement($user, $accountA, $categoryA, '2026-08-01');
    createMovement($user, $accountA, $categoryB, '2026-08-02');
    createMovement($user, $accountB, $categoryA, '2026-08-03');

    $this->actingAs($user)->getJson("/api/movements?account_id={$accountA->id}")
        ->assertStatus(200)->assertJsonCount(2, 'data.data');

    $this->actingAs($user)->getJson("/api/movements?category_id={$categoryA->id}")
        ->assertStatus(200)->assertJsonCount(2, 'data.data');

    $this->actingAs($user)->getJson("/api/movements?account_id={$accountA->id}&category_id={$categoryA->id}")
        ->assertStatus(200)->assertJsonCount(1, 'data.data');
});

test('index keeps filters in pagination links', function () {
    $user = User::factory()->create();
    $account = Account::factory()->for($user)->create();
    $category = Category::factory()->for($user)->create();

    $response = $this->actingAs($user)->getJson("/api/movements?account_id={$account->id}");

    expect($response->json('data.links.first'))->toContain("account_id={$account->id}");
});

test('index rejects filters with another user account or category', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $account = Account::factory()->for($otherUser)->create();
    $category = Category::factory()->for($otherUser)->create();

    $this->actingAs($user)->getJson("/api/movements?account_id={$account->id}&category_id={$category->id}")
        ->assertStatus(422)
        ->assertJsonValidationErrors(['account_id', 'category_id']);
});

test('index rejects a date range that ends before it starts', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/movements?date_from=2026-08-31&date_to=2026-08-01')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['date_to']);
});
