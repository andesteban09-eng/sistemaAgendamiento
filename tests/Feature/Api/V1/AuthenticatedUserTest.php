<?php

use App\Models\User;

test('authenticated user can retrieve their profile', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.name', $user->name)
        ->assertJsonPath('user.last_name', $user->last_name)
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('user.rol', $user->rol);
});

test('unauthenticated request cannot retrieve a profile', function () {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized();
});

test('invalid token cannot retrieve a profile', function () {
    $this->withToken('invalid-token')
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});

test('expired token cannot retrieve a profile', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Expired token',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});

test('revoked token cannot retrieve a profile', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Revoked token',
        ['*'],
        now()->addDays(7)
    );

    $plainTextToken = $token->plainTextToken;

    $token->accessToken->delete();

    $this->withToken($plainTextToken)
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});

test('deactivated user cannot access protected resources', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $user->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertForbidden();
});

test('unverified user cannot access protected resources', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $user->forceFill([
        'email_verified_at' => null,
    ])->save();

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertForbidden();
});

test('profile does not expose sensitive user attributes', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.remember_token');
});

test('profile response cannot be cached', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $response = $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk();

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();
});

test('web session alone cannot access token protected resources', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->getJson('/api/v1/me')
        ->assertUnauthorized();
});
