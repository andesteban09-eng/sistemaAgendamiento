<?php

use App\Models\User;

test('active verified user can obtain an access token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('user.rol', $user->rol)
        ->assertJsonStructure([
            'token_type',
            'access_token',
            'expires_at',
            'user' => [
                'id',
                'name',
                'last_name',
                'email',
                'rol',
            ],
        ]);

    expect($user->tokens()->count())->toBe(1);
});

test('invalid password cannot generate an access token', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'Postman',
    ])->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

test('unknown user cannot generate an access token', function () {
    $this->postJson('/api/v1/tokens', [
        'email' => 'unknown@example.com',
        'password' => 'password',
        'device_name' => 'Postman',
    ])->assertUnauthorized();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('inactive user cannot generate an access token', function () {
    $user = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

test('unverified user cannot generate an access token', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ]);

    $response
        ->assertForbidden()
        ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED')
        ->assertJsonPath(
            'message',
            'Debes verificar tu correo electrónico.'
        )
        ->assertJsonMissingPath('access_token')
        ->assertJsonMissingPath('user');

    expect($user->tokens()->count())->toBe(0)
        ->and($user->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and(
            $response->headers->hasCacheControlDirective('no-store')
        )->toBeTrue()
        ->and(
            $response->headers->hasCacheControlDirective('private')
        )->toBeTrue();
});

test('token creation requires valid input', function () {
    $this->postJson('/api/v1/tokens', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email',
            'password',
            'device_name',
        ]);
});

test('access token is stored as a secure hash', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])->assertCreated();

    $plainTextToken = $response->json('access_token');

    [$id, $secret] = explode('|', $plainTextToken, 2);

    $storedToken = $user->tokens()->firstOrFail();

    expect((string) $storedToken->id)->toBe($id)
        ->and($storedToken->token)
        ->toBe(hash('sha256', $secret))
        ->and($storedToken->token)
        ->not->toBe($plainTextToken)
        ->and($storedToken->name)
        ->toBe('Postman');
});

test('access token expires after seven days', function () {
    $this->freezeSecond();

    $user = User::factory()->create();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])->assertCreated();

    $token = $user->tokens()->firstOrFail();

    expect($token->expires_at)->not->toBeNull();

    expect(
        $token->expires_at->equalTo(now()->addDays(7))
    )->toBeTrue();
});

test('authentication attempts are rate limited', function () {
    $user = User::factory()->create();

    $credentials = [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'Postman',
    ];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/v1/tokens', $credentials)
            ->assertUnauthorized();
    }

    $this->postJson('/api/v1/tokens', $credentials)
        ->assertStatus(429);

    expect($user->tokens()->count())->toBe(0);
});

test('token response cannot be cached', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])->assertCreated();

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();
});

test('token response does not expose sensitive user attributes', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])
        ->assertCreated()
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.remember_token');
});

test('invalid credentials do not disclose email verification status', function () {
    $user = User::factory()->unverified()->create();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'device_name' => 'Postman',
    ])
        ->assertUnauthorized()
        ->assertJsonMissingPath('code')
        ->assertJsonMissingPath('access_token');

    expect($user->tokens()->count())->toBe(0);
});

test('inactive unverified account cannot initiate email verification through login', function () {
    $user = User::factory()->unverified()->create([
        'estado' => 'inactivo',
    ]);

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Postman',
    ])
        ->assertUnauthorized()
        ->assertJsonMissingPath('code')
        ->assertJsonMissingPath('access_token');

    expect($user->tokens()->count())->toBe(0);
});
