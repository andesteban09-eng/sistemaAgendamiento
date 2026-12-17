
<?php

use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Support\OtpTestHelper;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();

    OtpTestHelper::configure();
});

function emailVerificationPayload(
    User $user,
    array $overrides = []
): array {
    return array_replace([
        'email' => $user->email,
        'password' => 'password',
    ], $overrides);
}

test('an active unverified user can request an email verification code', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    );

    $response
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'challenge_id',
            'verification_token',
            'expires_at',
            'resend_after_seconds',
        ])
        ->assertJsonPath(
            'resend_after_seconds',
            (int) config('otp.resend_seconds')
        );

    expect($response->json('verification_token'))
        ->toMatch('/\A[a-f0-9]{64}\z/');

    $challenge = OtpChallenge::query()
        ->findOrFail($response->json('challenge_id'));

    expect((string) $challenge->user_id)
        ->toBe((string) $user->getKey())
        ->and($challenge->purpose)
        ->toBe(OtpChallenge::PURPOSE_EMAIL_VERIFICATION)
        ->and($challenge->verified_at)
        ->toBeNull()
        ->and($challenge->consumed_at)
        ->toBeNull()
        ->and($user->tokens()->exists())
        ->toBeFalse();

    OtpTestHelper::sentCode();
});

test('email verification response does not expose sensitive data', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    );

    $response
        ->assertOk()
        ->assertJsonMissingPath('otp')
        ->assertJsonMissingPath('code')
        ->assertJsonMissingPath('code_hash')
        ->assertJsonMissingPath('session_hash')
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('access_token');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $response->headers->hasCacheControlDirective('private')
    )->toBeTrue();
});

test('invalid credentials cannot request email verification', function () {
    $user = User::factory()->unverified()->create();

    $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user, [
            'password' => 'wrong-password',
        ])
    )->assertUnauthorized();

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
});

test('an unknown user cannot request email verification', function () {
    $this->postJson(
        '/api/v1/email/verification/request',
        [
            'email' => 'unknown@example.com',
            'password' => 'password',
        ]
    )->assertUnauthorized();

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
});

test('an inactive user cannot request email verification', function () {
    $user = User::factory()->unverified()->create([
        'estado' => 'inactivo',
    ]);

    $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertUnauthorized();

    Notification::assertNothingSent();

    $this->assertDatabaseCount('otp_challenges', 0);
});

test('a verified user cannot request another email verification', function () {
    $user = User::factory()->create();

    $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    Notification::assertNothingSent();
});

test('a valid otp verifies the email and allows authentication', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $response = $this->postJson(
        '/api/v1/email/verification/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'verification_token' => $challenge['verification_token'],
            'otp' => $code,
        ]
    );

    $response
        ->assertOk()
        ->assertJsonPath('email_verified', true)
        ->assertJsonMissingPath('access_token');

    expect(
        $response->headers->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeTrue();

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->verified_at)
        ->not->toBeNull()
        ->and($storedChallenge->consumed_at)
        ->not->toBeNull()
        ->and($user->tokens()->exists())
        ->toBeFalse();

    $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'SIGAC Android',
    ])->assertCreated();
});

test('an incorrect otp increments failed attempts', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $invalidCode = OtpTestHelper::invalidCode(
        OtpTestHelper::sentCode()
    );

    $this->postJson(
        '/api/v1/email/verification/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'verification_token' => $challenge['verification_token'],
            'otp' => $invalidCode,
        ]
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
        ->toBeNull()
        ->and($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();
});

test('an incorrect verification token cannot verify an email', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $wrongToken = bin2hex(random_bytes(32));

    $this->postJson(
        '/api/v1/email/verification/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'verification_token' => $wrongToken,
            'otp' => OtpTestHelper::sentCode(),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();

    $storedChallenge = OtpChallenge::query()
        ->findOrFail($challenge['challenge_id']);

    expect($storedChallenge->attempts)
        ->toBe(0)
        ->and($storedChallenge->consumed_at)
        ->toBeNull();
});

test('an expired otp cannot verify an email', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $code = OtpTestHelper::sentCode();

    $this->travel(
        (int) config('otp.expiration_minutes')
    )->minutes();

    $this->postJson(
        '/api/v1/email/verification/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'verification_token' => $challenge['verification_token'],
            'otp' => $code,
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();
});

test('a consumed email verification challenge cannot be reused', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $payload = [
        'challenge_id' => $challenge['challenge_id'],
        'verification_token' => $challenge['verification_token'],
        'otp' => OtpTestHelper::sentCode(),
    ];

    $this->postJson(
        '/api/v1/email/verification/verify',
        $payload
    )->assertOk();

    $this->postJson(
        '/api/v1/email/verification/verify',
        $payload
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');
});

test('a deactivated account cannot complete email verification', function () {
    $user = User::factory()->unverified()->create();

    $challenge = $this->postJson(
        '/api/v1/email/verification/request',
        emailVerificationPayload($user)
    )->assertOk()->json();

    $user->update([
        'estado' => 'inactivo',
    ]);

    $this->postJson(
        '/api/v1/email/verification/verify',
        [
            'challenge_id' => $challenge['challenge_id'],
            'verification_token' => $challenge['verification_token'],
            'otp' => OtpTestHelper::sentCode(),
        ]
    )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('otp');

    expect($user->fresh()->hasVerifiedEmail())
        ->toBeFalse();
});
