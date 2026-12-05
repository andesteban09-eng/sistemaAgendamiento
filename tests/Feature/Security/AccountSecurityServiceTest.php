<?php

use App\Models\OtpChallenge;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use App\Services\Security\CredentialRevocationService;
use App\Services\Security\OtpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();

    config([
        'session.driver' => 'database',
        'session.connection' => null,
        'session.table' => 'sessions',

        'otp.secret' => str_repeat('ab', 32),
        'otp.expiration_minutes' => 5,
        'otp.resend_seconds' => 60,
        'otp.max_requests_per_hour' => 5,
        'otp.max_attempts_per_hour' => 15,
    ]);

    Notification::fake();

    $this->service = app(AccountSecurityService::class);
});

function crearSesionSeguridadCuenta(
    User $usuario,
    string $id
): void {
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $usuario->id,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test Browser',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);
}

it('deactivates an active account', function () {
    $usuario = User::factory()->create([
        'estado' => 'activo',
    ]);

    $this->service->deactivate($usuario);

    expect($usuario->fresh()->estado)
        ->toBe('inactivo');
});

it('revokes all sessions belonging to the deactivated account', function () {
    $usuario = User::factory()->create();

    crearSesionSeguridadCuenta($usuario, 'session-one');
    crearSesionSeguridadCuenta($usuario, 'session-two');

    $this->service->deactivate($usuario);

    expect(
        DB::table('sessions')
            ->where('user_id', $usuario->id)
            ->count()
    )->toBe(0);
});

it('preserves sessions belonging to other accounts', function () {
    $usuario = User::factory()->create();

    $otroUsuario = User::factory()->create();

    crearSesionSeguridadCuenta($usuario, 'session-one');

    crearSesionSeguridadCuenta(
        $otroUsuario,
        'other-session'
    );

    $this->service->deactivate($usuario);

    $this->assertDatabaseHas('sessions', [
        'id' => 'other-session',
        'user_id' => $otroUsuario->id,
    ]);

    $this->assertDatabaseMissing('sessions', [
        'id' => 'session-one',
    ]);
});

it('revokes all sanctum tokens belonging to the account', function () {
    $usuario = User::factory()->create();

    $usuario->createToken('mobile');
    $usuario->createToken('integration');

    expect($usuario->tokens()->count())->toBe(2);

    $this->service->deactivate($usuario);

    expect($usuario->tokens()->count())->toBe(0);
});

it('preserves sanctum tokens belonging to other accounts', function () {
    $usuario = User::factory()->create();

    $otroUsuario = User::factory()->create();

    $usuario->createToken('mobile');

    $otroUsuario->createToken('other-mobile');

    $this->service->deactivate($usuario);

    expect($usuario->tokens()->count())->toBe(0)
        ->and($otroUsuario->tokens()->count())->toBe(1);
});

it('rotates the remember token during deactivation', function () {
    $usuario = User::factory()->create([
        'remember_token' => str_repeat('a', 60),
    ]);

    $tokenAnterior = $usuario->remember_token;

    $this->service->deactivate($usuario);

    $tokenNuevo = $usuario->fresh()->remember_token;

    expect($tokenNuevo)
        ->not->toBeNull()
        ->not->toBe($tokenAnterior)
        ->toHaveLength(60);
});

it('revokes pending otp challenges during deactivation', function () {
    $usuario = User::factory()->create();

    $challenge = app(OtpService::class)->issue(
        $usuario,
        OtpChallenge::PURPOSE_PASSWORD_RESET,
        'account-security-session'
    );

    expect($challenge->revoked_at)->toBeNull();

    $this->service->deactivate($usuario);

    expect($challenge->fresh()->revoked_at)
        ->not->toBeNull()
        ->and($challenge->fresh()->consumed_at)
        ->toBeNull();
});

it('preserves account identity and email verification', function () {
    $usuario = User::factory()->create();

    $datosOriginales = $usuario->only([
        'name',
        'last_name',
        'email',
        'password',
        'rol',
    ]);

    $verificacion = $usuario->getRawOriginal(
        'email_verified_at'
    );

    $this->service->deactivate($usuario);

    $usuarioActual = $usuario->fresh();

    expect(
        $usuarioActual->only(array_keys($datosOriginales))
    )->toBe($datosOriginales)
        ->and(
            $usuarioActual->getRawOriginal('email_verified_at')
        )->toBe($verificacion);
});

it('reactivates an inactive account', function () {
    $usuario = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    $this->service->activate($usuario);

    expect($usuario->fresh()->estado)
        ->toBe('activo');
});

it('does not restore revoked credentials after reactivation', function () {
    $usuario = User::factory()->create();

    crearSesionSeguridadCuenta($usuario, 'old-session');

    $usuario->createToken('old-token');

    $challenge = app(OtpService::class)->issue(
        $usuario,
        OtpChallenge::PURPOSE_PASSWORD_RESET,
        'account-security-session'
    );

    $this->service->deactivate($usuario);

    $tokenRevocado = $usuario->fresh()->remember_token;

    $this->service->activate($usuario);

    expect($usuario->fresh()->estado)->toBe('activo')
        ->and($usuario->tokens()->count())->toBe(0)
        ->and($challenge->fresh()->revoked_at)
        ->not->toBeNull()
        ->and($usuario->fresh()->remember_token)
        ->toBe($tokenRevocado);

    $this->assertDatabaseMissing('sessions', [
        'id' => 'old-session',
    ]);
});

it('toggles account state using the persisted state', function () {
    $usuario = User::factory()->create([
        'estado' => 'activo',
    ]);

    expect($this->service->toggle($usuario))
        ->toBe('inactivo');

    expect($this->service->toggle($usuario))
        ->toBe('activo');

    expect($usuario->fresh()->estado)
        ->toBe('activo');
});

it('preserves the account when deactivation fails', function () {
    $usuario = User::factory()->create([
        'estado' => 'activo',
    ]);

    crearSesionSeguridadCuenta(
        $usuario,
        'rollback-session'
    );

    $usuario->createToken('rollback-token');

    $tokenAnterior = $usuario->remember_token;

    // Simular una infraestructura incompatible.

    config([
        'session.driver' => 'array',
    ]);

    expect(
        fn() => $this->service->deactivate($usuario)
    )->toThrow(RuntimeException::class);

    expect($usuario->fresh()->estado)->toBe('activo')
        ->and($usuario->tokens()->count())->toBe(1)
        ->and($usuario->fresh()->remember_token)
        ->toBe($tokenAnterior);

    $this->assertDatabaseHas('sessions', [
        'id' => 'rollback-session',
        'user_id' => $usuario->id,
    ]);
});

it('rolls back credential changes when revocation fails', function () {
    $usuario = User::factory()->create();

    crearSesionSeguridadCuenta(
        $usuario,
        'transaction-session'
    );

    $usuario->createToken('transaction-token');

    $tokenAnterior = $usuario->remember_token;

    $credentials = Mockery::mock(
        CredentialRevocationService::class
    );

    $credentials->shouldReceive('revoke')
        ->once()
        ->andReturnUsing(function (User $usuarioBloqueado) {
            DB::table('sessions')
                ->where('user_id', $usuarioBloqueado->id)
                ->delete();

            $usuarioBloqueado->tokens()->delete();

            $usuarioBloqueado->setRememberToken(
                str_repeat('b', 60)
            );

            $usuarioBloqueado->save();

            throw new RuntimeException(
                'Simulated revocation failure.'
            );
        });

    $service = new AccountSecurityService($credentials);

    expect(
        fn() => $service->deactivate($usuario)
    )->toThrow(RuntimeException::class);

    expect($usuario->fresh()->estado)->toBe('activo')
        ->and($usuario->tokens()->count())->toBe(1)
        ->and($usuario->fresh()->remember_token)
        ->toBe($tokenAnterior);

    $this->assertDatabaseHas('sessions', [
        'id' => 'transaction-session',
        'user_id' => $usuario->id,
    ]);
});

it('handles repeated account deactivation safely', function () {
    $usuario = User::factory()->create();

    $usuario->createToken('mobile');

    $this->service->deactivate($usuario);

    $this->service->deactivate($usuario);

    expect($usuario->fresh()->estado)->toBe('inactivo')
        ->and($usuario->tokens()->count())->toBe(0);
});
