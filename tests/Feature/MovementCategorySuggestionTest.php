<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function recordMovement(User $user, Category $category, string $description, string $date = '2026-10-01', string $type = 'expense'): void
{
    $account = $user->accounts()->first() ?? Account::factory()->for($user)->create();

    $user->movements()->create([
        'account_id' => $account->id,
        'category_id' => $category->id,
        'description' => $description,
        'amount' => 1000,
        'date' => $date,
        'type' => $type,
    ]);
}

function suggestionUrl(string $description, string $type = 'expense'): string
{
    return '/api/movements/category-suggestion?'.http_build_query(['description' => $description, 'type' => $type]);
}

test('suggests the category of the latest movement with the same description', function () {
    $user = User::factory()->create();
    $mercado = Category::factory()->for($user)->create(['name' => 'Mercado']);
    $hogar = Category::factory()->for($user)->create(['name' => 'Hogar']);

    recordMovement($user, $hogar, 'Éxito', '2026-09-01');
    recordMovement($user, $mercado, 'Éxito', '2026-10-01');

    $this->actingAs($user)->getJson(suggestionUrl('exito'))
        ->assertStatus(200)
        ->assertJson(['success' => true, 'data' => ['category_id' => $mercado->id]]);
});

test('suggests the most frequent category among movements sharing a word', function () {
    $user = User::factory()->create();
    $comida = Category::factory()->for($user)->create(['name' => 'Comida']);
    $salud = Category::factory()->for($user)->create(['name' => 'Salud']);

    recordMovement($user, $comida, 'Almuerzo oficina', '2026-09-01');
    recordMovement($user, $comida, 'Almuerzo con amigos', '2026-09-10');
    recordMovement($user, $salud, 'Almuerzo dieta médica', '2026-10-01');

    $this->actingAs($user)->getJson(suggestionUrl('ALMUERZO equipo'))
        ->assertStatus(200)
        ->assertJson(['data' => ['category_id' => $comida->id]]);
});

test('breaks ties with the most recent movement', function () {
    $user = User::factory()->create();
    $comida = Category::factory()->for($user)->create(['name' => 'Comida']);
    $ocio = Category::factory()->for($user)->create(['name' => 'Ocio']);

    recordMovement($user, $comida, 'Café centro', '2026-09-01');
    recordMovement($user, $ocio, 'Café con amigos', '2026-10-01');

    $this->actingAs($user)->getJson(suggestionUrl('cafe'))
        ->assertJson(['data' => ['category_id' => $ocio->id]]);
});

test('returns null when nothing matches', function () {
    $user = User::factory()->create();
    $mercado = Category::factory()->for($user)->create();

    recordMovement($user, $mercado, 'Éxito');

    $this->actingAs($user)->getJson(suggestionUrl('gasolina'))
        ->assertStatus(200)
        ->assertJson(['success' => true, 'data' => null]);
});

test('ignores movements of other users, other types and inactive categories', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    recordMovement($otherUser, Category::factory()->for($otherUser)->create(), 'Nequi');
    recordMovement($user, Category::factory()->for($user)->create(), 'Nequi', type: 'income');
    recordMovement($user, Category::factory()->for($user)->inactive()->create(), 'Nequi');

    $this->actingAs($user)->getJson(suggestionUrl('nequi'))
        ->assertStatus(200)
        ->assertJson(['data' => null]);
});

test('validates description and type', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/movements/category-suggestion?description=ab&type=transfer')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['description', 'type']);
});
