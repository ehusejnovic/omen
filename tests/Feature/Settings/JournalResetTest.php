<?php

use App\Models\GridTrade;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $trade = GridTrade::factory()->create();

    $this->delete(route('journal.reset'), ['password' => 'password'])
        ->assertRedirect(route('login'));

    expect($trade->fresh())->not->toBeNull();
});

test('the journal can be reset, deleting only the user\'s own trades', function () {
    $user = User::factory()->create();
    GridTrade::factory()->for($user)->count(2)->create();
    $othersTrade = GridTrade::factory()->create();

    $this->actingAs($user)
        ->delete(route('journal.reset'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('grid-settings.edit'))
        ->assertInertiaFlash('toast.message', 'Journal reset: 2 trades deleted.');

    expect($user->gridTrades()->count())->toBe(0)
        ->and($othersTrade->fresh())->not->toBeNull();
});

test('the correct password must be provided to reset the journal', function () {
    $user = User::factory()->create();
    GridTrade::factory()->for($user)->create();

    $this->actingAs($user)
        ->from(route('grid-settings.edit'))
        ->delete(route('journal.reset'), ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('grid-settings.edit'));

    expect($user->gridTrades()->count())->toBe(1);
});
