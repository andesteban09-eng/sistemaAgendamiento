<?php

use App\Models\OtpChallenge;
use App\Models\User;
use App\Services\Security\OtpCryptography;
use App\Services\Security\OtpService;
use App\Services\Security\PasswordSecurityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(
        Carbon::parse('2026-01-15 12:00:00', 'UTC')
    );

    config([
        'otp.secret' => str_repeat('ab', 32),
        'otp.expiration_minutes' => 5,
        'otp.resend_seconds' => 60,
        'otp.max_requests_per_hour' => 5,
        'otp.max_attempts_per_hour' => 15,

        'session.driver' => 'database',
        'session.connection' => null,
        'session.table' => 'sessions',
    ]);

    Notification::fake();

    $this->service = app(
        PasswordSecurityService::class
    );
});

afterEach(function () {
    $this->travelBack();
});

function crearOtpRevocacionCredenciales(
    User $user,
    string $purpose,
    string $sessionId = 'credential-revocation-session'
): OtpChallenge {
    $otpService = app(OtpService::class);

    $cryptography = app(OtpCryptography::class);

    $challenge = $otpService->issue(
        $user,
        $purpose,
        $sessionId
    );

    $challenge->code_hash = $cryptography->hashCode(
        $challenge->id,
        '123456'
    );

    $challenge->save();

    expect(
        $otpService->verify(
            $user,
            $challenge->id,
            $purpose,
            $sessionId,
            '123456'
        )
    )->toBeTrue();

    return $challenge->refresh();
}

function crearSesionRevocacionCredenciales(
    User $user,
    string $sessionId
): void {
    DB::table('sessions')->insert([
        'id' => $sessionId,
        'user_id' => $user->id,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test Browser',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);
}

it('revokes only the affected user tokens after password reset', function () {
    $user = User::factory()->create();

    $otherUser = User::factory()->create();

    $user->createToken('mobile');

    $user->createToken('external-client');

    $otherUser->createToken('other-mobile');

    $challenge = crearOtpRevocacionCredenciales(
        $user,
        OtpChallenge::PURPOSE_PASSWORD_RESET
    );

    expect(
        $this->service->resetPassword(
            $user,
            $challenge->id,
            'credential-revocation-session',
            'NuevaSegura123*',
            'NuevaSegura123*'
        )
    )->toBeTrue();

    expect($user->tokens()->count())
        ->toBe(0)
        ->and($otherUser->tokens()->count())
        ->toBe(1)
        ->and($challenge->fresh()->consumed_at)
        ->not->toBeNull()
        ->and($challenge->fresh()->revoked_at)
        ->toBeNull();
});

it('revokes credentials after an authenticated password change', function () {
    $user = User::factory()->create([
        'password' => Hash::make('Anterior123*'),
    ]);

    $otherUser = User::factory()->create();

    $originalRememberToken = $user->remember_token;

    $originalVerifiedAt = $user->email_verified_at;

    $user->createToken('mobile');

    $otherUser->createToken('other-mobile');

    crearSesionRevocacionCredenciales(
        $user,
        'password-change-session'
    );

    crearSesionRevocacionCredenciales(
        $otherUser,
        'other-user-session'
    );

    $otherChallenge = crearOtpRevocacionCredenciales(
        $user,
        OtpChallenge::PURPOSE_PASSWORD_RESET
    );

    $challenge = crearOtpRevocacionCredenciales(
        $user,
        OtpChallenge::PURPOSE_PASSWORD_CHANGE
    );

    expect(
        $this->service->changePassword(
            $user,
            $challenge->id,
            'credential-revocation-session',
            'Anterior123*',
            'NuevaSegura123*',
            'NuevaSegura123*'
        )
    )->toBeTrue();

    $updatedUser = $user->fresh();

    expect(
        Hash::check(
            'NuevaSegura123*',
            $updatedUser->password
        )
    )->toBeTrue();

    expect($updatedUser->remember_token)
        ->not->toBe($originalRememberToken)
        ->and(strlen($updatedUser->remember_token))
        ->toBe(60)
        ->and($updatedUser->tokens()->count())
        ->toBe(0)
        ->and($otherUser->tokens()->count())
        ->toBe(1)
        ->and($updatedUser->estado)
        ->toBe('activo');

    expect(
        $updatedUser->email_verified_at->equalTo(
            $originalVerifiedAt
        )
    )->toBeTrue();

    expect($challenge->fresh()->consumed_at)
        ->not->toBeNull()
        ->and($challenge->fresh()->revoked_at)
        ->toBeNull()
        ->and($otherChallenge->fresh()->revoked_at)
        ->not->toBeNull()
        ->and($otherChallenge->fresh()->consumed_at)
        ->toBeNull();

    $this->assertDatabaseMissing('sessions', [
        'id' => 'password-change-session',
    ]);

    $this->assertDatabaseHas('sessions', [
        'id' => 'other-user-session',
    ]);
});

it('preserves credentials when the current password is incorrect', function () {
    $user = User::factory()->create([
        'password' => Hash::make('Anterior123*'),
    ]);

    $originalHash = $user->password;

    $originalRememberToken = $user->remember_token;

    $user->createToken('mobile');

    crearSesionRevocacionCredenciales(
        $user,
        'incorrect-password-session'
    );

    $challenge = crearOtpRevocacionCredenciales(
        $user,
        OtpChallenge::PURPOSE_PASSWORD_CHANGE
    );

    expect(
        fn() => $this->service->changePassword(
            $user,
            $challenge->id,
            'credential-revocation-session',
            'Incorrecta123*',
            'NuevaSegura123*',
            'NuevaSegura123*'
        )
    )->toThrow(ValidationException::class);

    $updatedUser = $user->fresh();

    expect($updatedUser->password)
        ->toBe($originalHash)
        ->and($updatedUser->remember_token)
        ->toBe($originalRememberToken)
        ->and($updatedUser->tokens()->count())
        ->toBe(1)
        ->and($challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($challenge->fresh()->revoked_at)
        ->toBeNull();

    $this->assertDatabaseHas('sessions', [
        'id' => 'incorrect-password-session',
    ]);
});

it('rolls back password operations when credential revocation fails', function (
    string $purpose
) {
    $user = User::factory()->create([
        'password' => Hash::make('Anterior123*'),
    ]);

    $originalHash = $user->password;

    $originalRememberToken = $user->remember_token;

    $user->createToken('mobile');

    crearSesionRevocacionCredenciales(
        $user,
        'rollback-session'
    );

    $otherPurpose =
        $purpose === OtpChallenge::PURPOSE_PASSWORD_RESET
        ? OtpChallenge::PURPOSE_PASSWORD_CHANGE
        : OtpChallenge::PURPOSE_PASSWORD_RESET;

    $otherChallenge = crearOtpRevocacionCredenciales(
        $user,
        $otherPurpose
    );

    $challenge = crearOtpRevocacionCredenciales(
        $user,
        $purpose
    );

    // Forzar una infraestructura incompatible
    // con la revocación transaccional.

    config([
        'session.driver' => 'array',
    ]);

    $operation = function () use (
        $user,
        $challenge,
        $purpose
    ) {
        if ($purpose === OtpChallenge::PURPOSE_PASSWORD_RESET) {
            return $this->service->resetPassword(
                $user,
                $challenge->id,
                'credential-revocation-session',
                'NuevaSegura123*',
                'NuevaSegura123*'
            );
        }

        return $this->service->changePassword(
            $user,
            $challenge->id,
            'credential-revocation-session',
            'Anterior123*',
            'NuevaSegura123*',
            'NuevaSegura123*'
        );
    };

    expect($operation)->toThrow(
        RuntimeException::class,
        'La infraestructura de sesiones no permite una revocación transaccional.'
    );

    $updatedUser = $user->fresh();

    expect($updatedUser->password)
        ->toBe($originalHash)
        ->and($updatedUser->remember_token)
        ->toBe($originalRememberToken)
        ->and($updatedUser->tokens()->count())
        ->toBe(1)
        ->and($updatedUser->estado)
        ->toBe('activo');

    expect($challenge->fresh()->consumed_at)
        ->toBeNull()
        ->and($challenge->fresh()->revoked_at)
        ->toBeNull()
        ->and($otherChallenge->fresh()->revoked_at)
        ->toBeNull()
        ->and($otherChallenge->fresh()->consumed_at)
        ->toBeNull();

    $this->assertDatabaseHas('sessions', [
        'id' => 'rollback-session',
    ]);

    // Restablecer la infraestructura y comprobar
    // que el OTP puede utilizarse nuevamente.

    config([
        'session.driver' => 'database',
    ]);

    expect($operation())->toBeTrue();

    expect(
        Hash::check(
            'NuevaSegura123*',
            $user->fresh()->password
        )
    )->toBeTrue();

    expect($challenge->fresh()->consumed_at)
        ->not->toBeNull()
        ->and($user->tokens()->count())
        ->toBe(0);
})->with([
    OtpChallenge::PURPOSE_PASSWORD_RESET,
    OtpChallenge::PURPOSE_PASSWORD_CHANGE,
]);

it('preserves existing credentials during email verification', function () {
    $user = User::factory()->unverified()->create();

    $originalRememberToken = $user->remember_token;

    $originalHash = $user->password;

    // Token creado directamente como fixture.
    // La API no permite emitir tokens a usuarios sin verificar.

    $user->createToken('test-token');

    crearSesionRevocacionCredenciales(
        $user,
        'email-verification-session'
    );

    $challenge = crearOtpRevocacionCredenciales(
        $user,
        OtpChallenge::PURPOSE_EMAIL_VERIFICATION
    );

    expect(
        $this->service->verifyEmail(
            $user,
            $challenge->id,
            'credential-revocation-session'
        )
    )->toBeTrue();

    $updatedUser = $user->fresh();

    expect($updatedUser->hasVerifiedEmail())
        ->toBeTrue()
        ->and($updatedUser->password)
        ->toBe($originalHash)
        ->and($updatedUser->remember_token)
        ->toBe($originalRememberToken)
        ->and($updatedUser->tokens()->count())
        ->toBe(1)
        ->and($challenge->fresh()->consumed_at)
        ->not->toBeNull()
        ->and($challenge->fresh()->revoked_at)
        ->toBeNull();

    $this->assertDatabaseHas('sessions', [
        'id' => 'email-verification-session',
    ]);
});
