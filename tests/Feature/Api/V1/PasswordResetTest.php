<?php

use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Support\OtpTestHelper;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();

    OtpTestHelper::configure();
});

function passwordResetBinding(array $challenge): array
{
    return [
        'challenge_id' => $challenge['challenge_id'],
        'recovery_token' => $challenge['recovery_token'],
    ];
}

function passwordResetVerificationPayload(
    array $challenge,
    string $code
): array {
    return [
        ...passwordResetBinding($challenge),
        'otp' => $code,
    ];
}

function passwordResetConfirmationPayload(
    array $challenge,
    string $password = 'NuevaSegura2026!'
): array {
    return [
        ...passwordResetBinding($challenge),
        'password' => $password,
        'password_confirmation' => $password,
    ];
}

// ======================================================
// SOLICITUD DE RECUPERACIÓN
// ======================================================

test('an active verified user can request password recovery', function () {
    $user = User::factory()->create();

    $response = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    );

    $response
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'challenge_id',
            'recovery_token',
            'expires_at',
            'resend_after_seconds',
        ])
        ->assertJsonPath(
            'resend_after_seconds',
            (int) config('otp.resend_seconds')
        );

    expect(Str::isUuid($response->json('challenge_id')))
        ->toBeTrue();

    expect($response->json('recovery_token'))
        ->toMatch('/\A[a-f0-9]{64}\z/');

    $challenge = OtpChallenge::query()
        ->findOrFail($response->json('challenge_id'));

    expect((string) $challenge->user_id)
        ->toBe((string) $user->getKey())
        ->and($challenge->purpose)
        ->toBe(OtpChallenge::PURPOSE_PASSWORD_RESET)
        ->and($challenge->verified_at)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull()
        ->and($user->tokens()->exists())
        ->toBeFalse();

    OtpTestHelper::sentCode();
});

test('password recovery does not disclose unavailable accounts', function (
    string $accountType
) {
    $email = match ($accountType) {
        'unknown' => 'unknown@example.com',

        'inactive' => User::factory()->create([
            'estado' => 'inactivo',
        ])->email,

        'unverified' => User::factory()
            ->unverified()
            ->create()
            ->email,
    };

    $response = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $email]
    );

    $response
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'challenge_id',
            'recovery_token',
            'expires_at',
            'resend_after_seconds',
        ])
        ->assertJsonPath(
            'message',
            'Si la cuenta está habilitada, recibirás un código de seguridad.'
        )
        ->assertJsonPath(
            'resend_after_seconds',
            (int) config('otp.resend_seconds')
        );

    expect(Str::isUuid($response->json('challenge_id')))
        ->toBeTrue();

    expect($response->json('recovery_token'))
        ->toMatch('/\A[a-f0-9]{64}\z/');

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
})->with([
    'unknown',
    'inactive',
    'unverified',
]);

test('password recovery response does not expose sensitive data', function () {
    $user = User::factory()->create();

    $response = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    );

    $response
        ->assertOk()
        ->assertJsonMissingPath('otp')
        ->assertJsonMissingPath('code')
        ->assertJsonMissingPath('code_hash')
        ->assertJsonMissingPath('session_hash')
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('user_id')
        ->assertJsonMissingPath('access_token');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();
});

test('password recovery rejects unexpected request attributes', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/reset/request',
        [
            'email' => $user->email,
            'rol' => 'administrador',
        ]
    )->assertUnprocessable();

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
});

test('password recovery rejects an invalid email address', function () {
    $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => 'invalid-email']
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    Notification::assertNothingSent();
});

test('password recovery requests are rate limited', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(
            '/api/v1/password/reset/request',
            ['email' => 'unknown@example.com']
        )->assertOk();
    }

    $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => 'unknown@example.com']
    )->assertStatus(429);
});

// ======================================================
// VERIFICACIÓN OTP
// ======================================================

test('a valid recovery otp authorizes password reset without changing credentials', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $response = $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    );

    $response
        ->assertOk()
        ->assertJsonPath('otp_verified', true)
        ->assertJsonMissingPath('access_token');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->verified_at)
        ->not->toBeNull()
        ->and($storedChallenge->consumed_at)
        ->toBeNull()
        ->and($user->fresh()->password)
        ->toBe($originalHash);
});

test('an incorrect recovery otp increments failed attempts', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::invalidCode(
                OtpTestHelper::sentCode()
            )
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->attempts)
        ->toBe(1)
        ->and($storedChallenge->failedAttempts()->count())
        ->toBe(1)
        ->and($storedChallenge->verified_at)
        ->toBeNull();
});

test('an incorrect recovery token cannot verify a password reset otp', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $payload = passwordResetVerificationPayload(
        $challenge,
        OtpTestHelper::sentCode()
    );

    $payload['recovery_token'] = bin2hex(random_bytes(32));

    $this->postJson(
        '/api/v1/password/reset/verify',
        $payload
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->attempts)
        ->toBe(0)
        ->and($storedChallenge->verified_at)
        ->toBeNull();
});

test('an expired recovery otp cannot authorize password reset', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $this->travel(
        (int) config('otp.expiration_minutes')
    )->minutes();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            $code
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $this->travelBack();
});

test('an email verification challenge cannot authorize password recovery', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        [
            'email' => $user->email,
            'password' => 'password',
        ]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'recovery_token' => $challenge['verification_token'],
            'otp' => OtpTestHelper::sentCode(),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->verified_at)
        ->toBeNull()
        ->and($storedChallenge->consumed_at)
        ->toBeNull();
});

test('password recovery rejects malformed challenge identifiers', function () {
    $this->postJson(
        '/api/v1/password/reset/verify',
        [
            'challenge_id' => 'invalid-uuid',
            'recovery_token' => bin2hex(random_bytes(32)),
            'otp' => '123456',
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('challenge_id');
});

test('a nonexistent recovery challenge cannot be verified', function () {
    $this->postJson(
        '/api/v1/password/reset/verify',
        [
            'challenge_id' => (string) Str::uuid(),
            'recovery_token' => bin2hex(random_bytes(32)),
            'otp' => '123456',
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');
});

// ======================================================
// CONFIRMACIÓN Y ACTUALIZACIÓN DE CONTRASEÑA
// ======================================================

test('password cannot be reset before recovery otp verification', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->password)
        ->toBe($originalHash);
});

test('password recovery rejects an invalid new password', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload(
            $challenge,
            '123'
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($user->fresh()->password)
        ->toBe($originalHash);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->toBeNull();
});

test('password recovery rejects the current password as the new password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('Anterior2026!'),
    ]);

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload(
            $challenge,
            'Anterior2026!'
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect($user->fresh()->password)
        ->toBe($originalHash);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->toBeNull();
});

test('a verified recovery challenge cannot be consumed with another token', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $payload = passwordResetConfirmationPayload($challenge);

    $payload['recovery_token'] = bin2hex(random_bytes(32));

    $this->postJson(
        '/api/v1/password/reset/confirm',
        $payload
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->password)
        ->toBe($originalHash);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->toBeNull();
});

test('a verified recovery challenge expires before confirmation', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $this->travel(
        (int) config('otp.expiration_minutes')
    )->minutes();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->password)
        ->toBe($originalHash);

    $this->travelBack();
});

test('password can be reset and the new credentials allow authentication', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $response = $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    );

    $response
        ->assertOk()
        ->assertJsonPath('password_reset', true)
        ->assertJsonMissingPath('access_token');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();

    expect(
        Hash::check(
            'NuevaSegura2026!',
            $user->fresh()->password
        )
    )->toBeTrue();

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->not->toBeNull();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'SIGAC Android',
    ])->assertUnauthorized();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'NuevaSegura2026!',
        'device_name' => 'SIGAC Android',
    ])->assertCreated();
});

test('a consumed password recovery challenge cannot be reused', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload(
            $challenge,
            'OtraSegura2026!'
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect(
        Hash::check(
            'NuevaSegura2026!',
            $user->fresh()->password
        )
    )->toBeTrue();
});

test('a deactivated account cannot complete password recovery', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $user->update([
        'estado' => 'inactivo',
    ]);

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    )->assertUnprocessable();

    expect($user->fresh()->password)
        ->toBe($originalHash);
});

// ======================================================
// INTEROPERABILIDAD WEB Y API
// ======================================================

test('api password recovery revokes mobile tokens and web sessions', function () {
    $user = User::factory()->create();

    $otherUser = User::factory()->create();

    $originalRememberToken = $user->remember_token;

    $user->createToken('mobile');

    $user->createToken('external-client');

    $otherUser->createToken('other-mobile');

    DB::table('sessions')->insert([
        [
            'id' => 'api-recovery-web-session',
            'user_id' => $user->getKey(),
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Test Browser',
            'payload' => base64_encode('test-payload'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'api-recovery-other-session',
            'user_id' => $otherUser->getKey(),
            'ip_address' => '192.0.2.11',
            'user_agent' => 'Test Browser',
            'payload' => base64_encode('test-payload'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        )
    )->assertOk();

    $this->postJson(
        '/api/v1/password/reset/confirm',
        passwordResetConfirmationPayload($challenge)
    )->assertOk();

    expect($user->tokens()->count())
        ->toBe(0)
        ->and($otherUser->tokens()->count())
        ->toBe(1)
        ->and($user->fresh()->remember_token)
        ->not->toBe($originalRememberToken);

    $this->assertDatabaseMissing('sessions', [
        'id' => 'api-recovery-web-session',
    ]);

    $this->assertDatabaseHas('sessions', [
        'id' => 'api-recovery-other-session',
    ]);
});

test('web password recovery revokes mobile api tokens', function () {
    $user = User::factory()->create();

    $otherUser = User::factory()->create();

    $user->createToken('mobile');

    $otherUser->createToken('other-mobile');

    $component = Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('requestOtp')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    $component
        ->set('otp', OtpTestHelper::sentCode())
        ->call('verifyOtp')
        ->assertHasNoErrors()
        ->assertSet('step', 3);

    $component
        ->set('password', 'NuevaSegura2026!')
        ->set('password_confirmation', 'NuevaSegura2026!')
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertRedirect(route('login'));

    expect($user->tokens()->count())
        ->toBe(0)
        ->and($otherUser->tokens()->count())
        ->toBe(1);
});

test('a web recovery request invalidates an earlier mobile recovery challenge', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $originalCode = OtpTestHelper::sentCode();

    $this->travel(
        (int) config('otp.resend_seconds') + 1
    )->seconds();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('requestOtp')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->revoked_at)
        ->not->toBeNull();

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $challenge,
            $originalCode
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $this->travelBack();
});

test('a mobile recovery request invalidates an earlier web recovery challenge', function () {
    $user = User::factory()->create();

    $component = Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('requestOtp')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    $originalCode = OtpTestHelper::sentCode();

    $originalChallenge = OtpChallenge::query()
        ->where('user_id', $user->getKey())
        ->where('purpose', OtpChallenge::PURPOSE_PASSWORD_RESET)
        ->sole();

    $this->travel(
        (int) config('otp.resend_seconds') + 1
    )->seconds();

    $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk();

    expect($originalChallenge->fresh()->revoked_at)
        ->not->toBeNull();

    $component
        ->set('otp', $originalCode)
        ->call('verifyOtp')
        ->assertHasErrors(['otp'])
        ->assertSet('step', 2);

    $this->travelBack();
});

test('a web recovery challenge cannot be verified with an unrelated api token', function () {
    $user = User::factory()->create();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('requestOtp')
        ->assertHasNoErrors();

    $challenge = OtpChallenge::query()
        ->where('user_id', $user->getKey())
        ->where('purpose', OtpChallenge::PURPOSE_PASSWORD_RESET)
        ->sole();

    $this->postJson(
        '/api/v1/password/reset/verify',
        [
            'challenge_id' => $challenge->getKey(),
            'recovery_token' => bin2hex(random_bytes(32)),
            'otp' => OtpTestHelper::sentCode(),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($challenge->fresh()->verified_at)
        ->toBeNull()
        ->and($challenge->fresh()->attempts)
        ->toBe(0);
});

test('web and api recovery share the otp resend cooldown', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    Volt::test('pages.auth.forgot-password')
        ->set('email', $user->email)
        ->call('requestOtp')
        ->assertHasNoErrors()
        ->assertSet('step', 2);

    $this->assertDatabaseCount('otp_challenges', 1);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->revoked_at
    )->toBeNull();
});

test('an early resend preserves a valid recovery authorization', function () {
    $user = User::factory()->create();

    $original = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $response = $this->postJson(
        '/api/v1/password/reset/request',
        [
            'email' => $user->email,
            ...passwordResetBinding($original),
        ]
    );

    $response
        ->assertOk()
        ->assertJsonPath(
            'challenge_id',
            $original['challenge_id']
        )
        ->assertJsonPath(
            'recovery_token',
            $original['recovery_token']
        )
        ->assertJsonPath(
            'expires_at',
            $original['expires_at']
        );

    $this->assertDatabaseCount('otp_challenges', 1);

    $this->postJson(
        '/api/v1/password/reset/verify',
        passwordResetVerificationPayload(
            $original,
            $code
        )
    )->assertOk();
});

test('an early resend cannot recover a challenge using an incorrect token', function () {
    $user = User::factory()->create();

    $original = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $response = $this->postJson(
        '/api/v1/password/reset/request',
        [
            'email' => $user->email,
            'challenge_id' => $original['challenge_id'],
            'recovery_token' => bin2hex(random_bytes(32)),
        ]
    )->assertOk();

    expect($response->json('challenge_id'))
        ->not->toBe($original['challenge_id'])
        ->and($response->json('recovery_token'))
        ->not->toBe($original['recovery_token']);

    $this->assertDatabaseCount('otp_challenges', 1);

    expect(
        OtpChallenge::query()
            ->findOrFail($original['challenge_id'])
            ->revoked_at
    )->toBeNull();
});

test('an allowed resend replaces the previous recovery authorization', function () {
    $user = User::factory()->create();

    $original = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->travel(
        (int) config('otp.resend_seconds') + 1
    )->seconds();

    $replacement = $this->postJson(
        '/api/v1/password/reset/request',
        [
            'email' => $user->email,
            ...passwordResetBinding($original),
        ]
    )->assertOk()->json();

    expect($replacement['challenge_id'])
        ->not->toBe($original['challenge_id'])
        ->and($replacement['recovery_token'])
        ->not->toBe($original['recovery_token']);

    expect(
        OtpChallenge::query()
            ->findOrFail($original['challenge_id'])
            ->revoked_at
    )->not->toBeNull();

    expect(
        OtpChallenge::query()
            ->findOrFail($replacement['challenge_id'])
            ->canBeVerified()
    )->toBeTrue();

    $this->assertDatabaseCount('otp_challenges', 2);

    $this->travelBack();
});

test('recovery resend requires both previous authorization attributes', function (
    string $attribute
) {
    $this->postJson(
        '/api/v1/password/reset/request',
        [
            'email' => 'patient@example.com',
            $attribute => $attribute === 'challenge_id'
                ? (string) Str::uuid()
                : bin2hex(random_bytes(32)),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors(
            $attribute === 'challenge_id'
                ? 'recovery_token'
                : 'challenge_id'
        );

    Notification::assertNothingSent();
})->with([
    'challenge_id',
    'recovery_token',
]);
