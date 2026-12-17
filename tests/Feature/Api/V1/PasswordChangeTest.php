
<?php

use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\OtpTestHelper;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();

    OtpTestHelper::configure();
});

// ======================================================
// FUNCIONES AUXILIARES
// ======================================================

function passwordChangeToken(User $user): string
{
    return $user->createToken(
        'SIGAC Android',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function passwordChangeHeaders(string $token): array
{
    app('auth')->forgetGuards();

    return [
        'Authorization' => 'Bearer '.$token,
        'Accept' => 'application/json',
    ];
}

function passwordChangeVerificationPayload(
    array $challenge,
    string $code
): array {
    return [
        'challenge_id' => $challenge['challenge_id'],
        'otp' => $code,
    ];
}

function passwordChangeConfirmationPayload(
    array $challenge,
    string $currentPassword = 'password',
    string $newPassword = 'NuevaSegura2026!'
): array {
    return [
        'challenge_id' => $challenge['challenge_id'],
        'current_password' => $currentPassword,
        'password' => $newPassword,
        'password_confirmation' => $newPassword,
    ];
}

// ======================================================
// AUTENTICACIÓN Y AUTORIZACIÓN
// ======================================================

test('password change requires authentication', function (
    string $operation
) {
    $this->postJson(
        '/api/v1/password/change/'.$operation
    )->assertUnauthorized();
})->with([
    'request',
    'verify',
    'confirm',
]);

test('password change rejects expired access tokens', function (
    string $operation
) {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Expired device',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->postJson(
        '/api/v1/password/change/'.$operation,
        [],
        passwordChangeHeaders($token)
    )->assertUnauthorized();
})->with([
    'request',
    'verify',
    'confirm',
]);

test('password change rejects revoked access tokens', function (
    string $operation
) {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $user->tokens()->delete();

    $this->postJson(
        '/api/v1/password/change/'.$operation,
        [],
        passwordChangeHeaders($token)
    )->assertUnauthorized();
})->with([
    'request',
    'verify',
    'confirm',
]);

test('inactive accounts cannot change passwords', function (
    string $operation
) {
    $user = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    $this->postJson(
        '/api/v1/password/change/'.$operation,
        [],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertForbidden();
})->with([
    'request',
    'verify',
    'confirm',
]);

test('unverified accounts cannot change passwords', function (
    string $operation
) {
    $user = User::factory()
        ->unverified()
        ->create();

    $this->postJson(
        '/api/v1/password/change/'.$operation,
        [],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertForbidden();
})->with([
    'request',
    'verify',
    'confirm',
]);

test('password change is available independently of account role', function (
    string $role
) {
    $user = User::factory()->create([
        'rol' => $role,
    ]);

    $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertOk();

    OtpTestHelper::sentCode();
})->with([
    'paciente',
    'profesional',
    'auxiliar',
    'administrador',
]);

// ======================================================
// SOLICITUD DE CAMBIO
// ======================================================

test('an authenticated user can request a password change otp', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $response = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    );

    $response
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'challenge_id',
            'expires_at',
            'resend_after_seconds',
        ])
        ->assertJsonPath(
            'resend_after_seconds',
            (int) config('otp.resend_seconds')
        );

    expect(
        Str::isUuid($response->json('challenge_id'))
    )->toBeTrue();

    $challenge = OtpChallenge::query()
        ->findOrFail($response->json('challenge_id'));

    expect((string) $challenge->user_id)
        ->toBe((string) $user->getKey())
        ->and($challenge->purpose)
        ->toBe(OtpChallenge::PURPOSE_PASSWORD_CHANGE)
        ->and($challenge->destination)
        ->toBe($user->email)
        ->and($challenge->verified_at)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull()
        ->and($user->fresh()->password)
        ->toBe($originalHash)
        ->and($user->tokens()->count())
        ->toBe(1);

    OtpTestHelper::sentCode();
});

test('password change does not require a complete patient profile', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
    ]);

    expect(
        $user->hasCompletePatientProfile()
    )->toBeFalse();

    $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertOk();
});

test('password change rejects an incorrect current password', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'Incorrecta2026!'],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertUnprocessable();

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
});

test('password change requires the current password', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/change/request',
        [],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    Notification::assertNothingSent();
});

test('password change rejects credentials exceeding the byte limit', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/change/request',
        [
            'current_password' => str_repeat('a', 73),
        ],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    Notification::assertNothingSent();
});

test('password change responses do not expose sensitive information', function () {
    $user = User::factory()->create();

    $response = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    );

    $response
        ->assertOk()
        ->assertJsonMissingPath('otp')
        ->assertJsonMissingPath('code')
        ->assertJsonMissingPath('code_hash')
        ->assertJsonMissingPath('session_hash')
        ->assertJsonMissingPath('current_password')
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('user_id')
        ->assertJsonMissingPath('access_token')
        ->assertJsonMissingPath('recovery_token')
        ->assertJsonMissingPath('destination');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();
});

test('password change rejects premature otp resend', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $this->assertDatabaseCount('otp_challenges', 1);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->revoked_at
    )->toBeNull();
});

test('an allowed password change resend revokes the previous challenge', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $original = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $originalCode = OtpTestHelper::sentCode();

    $this->travel(
        (int) config('otp.resend_seconds') + 1
    )->seconds();

    $replacement = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    expect($replacement['challenge_id'])
        ->not->toBe($original['challenge_id']);

    expect(
        OtpChallenge::query()
            ->findOrFail($original['challenge_id'])
            ->revoked_at
    )->not->toBeNull();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $original,
            $originalCode
        ),
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $this->assertDatabaseCount('otp_challenges', 2);

    $this->travelBack();
});

// ======================================================
// VERIFICACIÓN OTP
// ======================================================

test('a valid password change otp authorizes confirmation without changing credentials', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $response = $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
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
        ->toBe($originalHash)
        ->and($user->tokens()->count())
        ->toBe(1);
});

test('an incorrect password change otp increments failed attempts', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::invalidCode(
                OtpTestHelper::sentCode()
            )
        ),
        passwordChangeHeaders($token)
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

test('password change otp is revoked after exhausting attempts', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $invalidCode = OtpTestHelper::invalidCode($code);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(
            '/api/v1/password/change/verify',
            passwordChangeVerificationPayload(
                $challenge,
                $invalidCode
            ),
            passwordChangeHeaders($token)
        )->assertUnprocessable();
    }

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->attempts)
        ->toBe(5)
        ->and($storedChallenge->revoked_at)
        ->not->toBeNull();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            $code
        ),
        passwordChangeHeaders($token)
    )->assertUnprocessable();
});

test('an expired password change otp cannot be verified', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $this->travel(
        (int) config('otp.expiration_minutes')
    )->minutes();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            $code
        ),
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $this->travelBack();
});

test('a password change otp cannot be verified twice', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $payload = passwordChangeVerificationPayload(
        $challenge,
        OtpTestHelper::sentCode()
    );

    $this->postJson(
        '/api/v1/password/change/verify',
        $payload,
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/verify',
        $payload,
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');
});

test('password change rejects malformed challenge identifiers', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/change/verify',
        [
            'challenge_id' => 'invalid-uuid',
            'otp' => '123456',
        ],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('challenge_id');
});

test('password change rejects malformed otp values', function (
    mixed $code
) {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/password/change/verify',
        [
            'challenge_id' => (string) Str::uuid(),
            'otp' => $code,
        ],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');
})->with([
    ['12345'],
    ['1234567'],
    ['abcdef'],
    [123456],
]);

// ======================================================
// AISLAMIENTO ENTRE USUARIOS Y SESIONES
// ======================================================

test('another user cannot verify a password change challenge', function () {
    $user = User::factory()->create();

    $otherUser = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders(
            passwordChangeToken($otherUser)
        )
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

test('another token of the same user cannot verify a password change challenge', function () {
    $user = User::factory()->create();

    $originalToken = passwordChangeToken($user);

    $otherToken = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($originalToken)
    )->assertOk()->json();

    $payload = passwordChangeVerificationPayload(
        $challenge,
        OtpTestHelper::sentCode()
    );

    $this->postJson(
        '/api/v1/password/change/verify',
        $payload,
        passwordChangeHeaders($otherToken)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->attempts)
        ->toBe(0)
        ->and($storedChallenge->verified_at)
        ->toBeNull();

    $this->postJson(
        '/api/v1/password/change/verify',
        $payload,
        passwordChangeHeaders($originalToken)
    )->assertOk();
});

test('another token cannot consume a verified password change challenge', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $originalToken = passwordChangeToken($user);

    $otherToken = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($originalToken)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($originalToken)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($otherToken)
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

test('a recovery challenge cannot authorize an authenticated password change', function () {
    $user = User::factory()->create();

    $challenge = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->verified_at
    )->toBeNull();
});

// ======================================================
// CONFIRMACIÓN DEL CAMBIO
// ======================================================

test('password cannot be changed before otp verification', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->password)
        ->toBe($originalHash);
});

test('password change revalidates the current password during confirmation', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload(
            $challenge,
            'Incorrecta2026!'
        ),
        passwordChangeHeaders($token)
    )->assertUnprocessable();

    expect($user->fresh()->password)
        ->toBe($originalHash);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->toBeNull();

    expect($user->tokens()->count())
        ->toBe(1);

    // El error anterior no debe consumir el OTP.
    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )->assertOk();
});

test('password change rejects invalid new passwords', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload(
            $challenge,
            'password',
            '123'
        ),
        passwordChangeHeaders($token)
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

test('password change rejects the current password as the new password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('Anterior2026!'),
    ]);

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'Anterior2026!'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload(
            $challenge,
            'Anterior2026!',
            'Anterior2026!'
        ),
        passwordChangeHeaders($token)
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

test('password change rejects mismatched password confirmation', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $payload = passwordChangeConfirmationPayload(
        $challenge
    );

    $payload['password_confirmation'] = 'Diferente2026!';

    $this->postJson(
        '/api/v1/password/change/confirm',
        $payload,
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->toBeNull();
});

test('a verified password change challenge expires before confirmation', function () {
    $user = User::factory()->create();

    $originalHash = $user->password;

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->travel(
        (int) config('otp.expiration_minutes')
    )->minutes();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->password)
        ->toBe($originalHash);

    $this->travelBack();
});

test('password change preserves leading and trailing password spaces', function () {
    $currentPassword = ' Anterior2026! ';

    $newPassword = ' NuevaSegura2026! ';

    $user = User::factory()->create([
        'password' => Hash::make($currentPassword),
    ]);

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => $currentPassword],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload(
            $challenge,
            $currentPassword,
            $newPassword
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    expect(
        Hash::check(
            $newPassword,
            $user->fresh()->password
        )
    )->toBeTrue();

    expect(
        Hash::check(
            trim($newPassword),
            $user->fresh()->password
        )
    )->toBeFalse();
});

// ======================================================
// PROTECCIÓN DE ATRIBUTOS
// ======================================================

test('password change rejects unexpected request attributes', function (
    string $operation,
    string $attribute
) {
    $user = User::factory()->create();

    $challenge = [
        'challenge_id' => (string) Str::uuid(),
    ];

    $payload = match ($operation) {
        'request' => [
            'current_password' => 'password',
        ],

        'verify' => passwordChangeVerificationPayload(
            $challenge,
            '123456'
        ),

        'confirm' => passwordChangeConfirmationPayload(
            $challenge
        ),
    };

    $payload[$attribute] = 'unauthorized-value';

    $this->postJson(
        '/api/v1/password/change/'.$operation,
        $payload,
        passwordChangeHeaders(
            passwordChangeToken($user)
        )
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($attribute);

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
})->with([
    ['request', 'user_id'],
    ['request', 'email'],
    ['request', 'purpose'],
    ['request', 'session_id'],
    ['verify', 'user_id'],
    ['verify', 'session_id'],
    ['verify', 'purpose'],
    ['confirm', 'user_id'],
    ['confirm', 'email'],
    ['confirm', 'rol'],
    ['confirm', 'estado'],
    ['confirm', 'session_id'],
]);

// ======================================================
// REVOCACIÓN E INTEROPERABILIDAD
// ======================================================

test('password change updates credentials and revokes all previous access tokens', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $otherToken = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $response = $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    );

    $response
        ->assertOk()
        ->assertJsonPath('password_changed', true)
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

    expect($user->tokens()->count())
        ->toBe(0);

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->not->toBeNull();

    $this->getJson(
        '/api/v1/me',
        passwordChangeHeaders($token)
    )->assertUnauthorized();

    $this->getJson(
        '/api/v1/me',
        passwordChangeHeaders($otherToken)
    )->assertUnauthorized();

    app('auth')->forgetGuards();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'SIGAC Android',
    ])->assertUnauthorized();

    app('auth')->forgetGuards();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'NuevaSegura2026!',
        'device_name' => 'SIGAC Android',
    ])->assertCreated();
});

test('a consumed password change challenge cannot be reused with a new token', function () {
    $user = User::factory()->create();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )->assertOk();

    $newToken = passwordChangeToken($user->fresh());

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload(
            $challenge,
            'NuevaSegura2026!',
            'OtraSegura2026!'
        ),
        passwordChangeHeaders($newToken)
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

test('api password change revokes web sessions and preserves other user credentials', function () {
    $user = User::factory()->create();

    $otherUser = User::factory()->create();

    $originalRememberToken = $user->remember_token;

    $token = passwordChangeToken($user);

    $otherUserToken = passwordChangeToken($otherUser);

    DB::table('sessions')->insert([
        [
            'id' => 'api-change-web-session',
            'user_id' => $user->getKey(),
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Test Browser',
            'payload' => base64_encode('test-payload'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'api-change-other-session',
            'user_id' => $otherUser->getKey(),
            'ip_address' => '192.0.2.11',
            'user_agent' => 'Test Browser',
            'payload' => base64_encode('test-payload'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )->assertOk();

    expect($user->tokens()->count())
        ->toBe(0)
        ->and($otherUser->tokens()->count())
        ->toBe(1)
        ->and($user->fresh()->remember_token)
        ->not->toBe($originalRememberToken);

    $this->assertDatabaseMissing('sessions', [
        'id' => 'api-change-web-session',
    ]);

    $this->assertDatabaseHas('sessions', [
        'id' => 'api-change-other-session',
    ]);

    $this->getJson(
        '/api/v1/me',
        passwordChangeHeaders($otherUserToken)
    )->assertOk();
});

test('password change revokes pending recovery challenges', function () {
    $user = User::factory()->create();

    $recovery = $this->postJson(
        '/api/v1/password/reset/request',
        ['email' => $user->email]
    )->assertOk()->json();

    $token = passwordChangeToken($user);

    $challenge = $this->postJson(
        '/api/v1/password/change/request',
        ['current_password' => 'password'],
        passwordChangeHeaders($token)
    )->assertOk()->json();

    $this->postJson(
        '/api/v1/password/change/verify',
        passwordChangeVerificationPayload(
            $challenge,
            OtpTestHelper::sentCode()
        ),
        passwordChangeHeaders($token)
    )->assertOk();

    $this->postJson(
        '/api/v1/password/change/confirm',
        passwordChangeConfirmationPayload($challenge),
        passwordChangeHeaders($token)
    )->assertOk();

    expect(
        OtpChallenge::query()
            ->findOrFail($recovery['challenge_id'])
            ->revoked_at
    )->not->toBeNull();

    expect(
        OtpChallenge::query()
            ->findOrFail($challenge['challenge_id'])
            ->consumed_at
    )->not->toBeNull();
});
