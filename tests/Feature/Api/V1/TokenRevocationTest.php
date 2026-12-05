<?php

use App\Models\User;

test('authenticated user can revoke their current token', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    );

    $this->withToken($token->plainTextToken)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});

test('logout does not revoke tokens from other devices', function () {
    $user = User::factory()->create();

    $currentToken = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    );

    $otherToken = $user->createToken(
        'Flutter',
        ['*'],
        now()->addDays(7)
    );

    $this->withToken($currentToken->plainTextToken)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $currentToken->accessToken->id,
    ]);

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $otherToken->accessToken->id,
    ]);
});

test('revoked token cannot access protected resources after logout', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});

test('unauthenticated user cannot revoke a token', function () {
    $this->deleteJson('/api/v1/tokens/current')
        ->assertUnauthorized();
});

test('invalid token cannot be revoked', function () {
    $this->withToken('invalid-token')
        ->deleteJson('/api/v1/tokens/current')
        ->assertUnauthorized();
});

test('expired token cannot authenticate a logout request', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Expired token',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->deleteJson('/api/v1/tokens/current')
        ->assertUnauthorized();
});

test('deactivated user can revoke their own token', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    );

    $user->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($token->plainTextToken)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});

test('unverified user can revoke their own token', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    );

    $user->forceFill([
        'email_verified_at' => null,
    ])->save();

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();

    $this->withToken($token->plainTextToken)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});

test('web session alone cannot revoke an api token', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Postman',
        ['*'],
        now()->addDays(7)
    );

    $this->actingAs($user, 'web')
        ->deleteJson('/api/v1/tokens/current')
        ->assertUnauthorized();

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});
