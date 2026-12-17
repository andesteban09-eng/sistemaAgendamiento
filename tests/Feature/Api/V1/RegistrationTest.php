<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SigacTestSchema;

uses(RefreshDatabase::class);
beforeEach(function () {
    SigacTestSchema::create();
});

function registrationPayload(array $overrides = []): array
{
    return array_replace([
        'name' => 'Anderson',
        'last_name' => 'Peña',
        'email' => 'paciente@example.com',
        'password' => 'ExamplePassword2026!',
        'password_confirmation' => 'ExamplePassword2026!',
    ], $overrides);
}

test('a patient can register through the api', function () {
    $response = $this->postJson(
        '/api/v1/register',
        registrationPayload()
    );

    $response
        ->assertCreated()
        ->assertJsonPath(
            'email_verification_required',
            true
        );

    $user = User::query()
        ->where('email', 'paciente@example.com')
        ->firstOrFail();

    expect($user->rol)->toBe('paciente')
        ->and($user->estado)->toBe('activo')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->paciente()->exists())->toBeFalse()
        ->and($user->tokens()->exists())->toBeFalse();

    expect(
        Hash::check(
            'ExamplePassword2026!',
            $user->password
        )
    )->toBeTrue();
});

test('registration does not expose sensitive data', function () {
    $this->postJson(
        '/api/v1/register',
        registrationPayload()
    )
        ->assertCreated()
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('remember_token')
        ->assertJsonMissingPath('access_token')
        ->assertJsonMissingPath('user');
});

test('a duplicate email cannot be registered', function () {
    User::factory()->create([
        'email' => 'paciente@example.com',
    ]);

    $this->postJson(
        '/api/v1/register',
        registrationPayload()
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(
        User::query()
            ->where('email', 'paciente@example.com')
            ->count()
    )->toBe(1);
});

test('registration rejects privileged attributes', function (
    string $attribute,
    mixed $value
) {
    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            $attribute => $value,
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($attribute);

    $this->assertDatabaseMissing('users', [
        'email' => 'paciente@example.com',
    ]);
})->with([
    ['rol', 'administrador'],
    ['rol', 'profesional'],
    ['estado', 'activo'],
    ['email_verified_at', '2026-12-15'],
    ['id', 100],
]);

test('registration requires password confirmation', function () {
    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            'password_confirmation' => 'DifferentPassword!',
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

test('registration rejects missing required fields', function (
    string $field
) {
    $payload = registrationPayload();

    unset($payload[$field]);

    $this->postJson('/api/v1/register', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'name',
    'last_name',
    'email',
    'password',
    'password_confirmation',
]);

test('registration rejects invalid email addresses', function () {
    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            'email' => 'invalid-email',
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('registration rejects uppercase email addresses', function () {
    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            'email' => 'Paciente@example.com',
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('registration rejects passwords exceeding 72 bytes', function () {
    $password = str_repeat('é', 40);

    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            'password' => $password,
            'password_confirmation' => $password,
        ])
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

test('an unverified registered user cannot obtain an access token', function () {
    $this->postJson(
        '/api/v1/register',
        registrationPayload()
    )->assertCreated();

    $this->postJson('/api/v1/tokens', [
        'email' => 'paciente@example.com',
        'password' => 'ExamplePassword2026!',
        'device_name' => 'SIGAC Android',
    ])->assertForbidden();

    $user = User::query()
        ->where('email', 'paciente@example.com')
        ->firstOrFail();

    expect($user->tokens()->exists())->toBeFalse();
});

test('registration requests are rate limited', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson(
            '/api/v1/register',
            registrationPayload([
                'email' => "paciente{$i}@example.com",
            ])
        )->assertCreated();
    }

    $this->postJson(
        '/api/v1/register',
        registrationPayload([
            'email' => 'another@example.com',
        ])
    )->assertStatus(429);
});
