
<?php

use App\Exceptions\Notificaciones\FirebaseMessagingException;
use App\Jobs\EnviarNotificacionPush;
use App\Models\Dispositivo;
use App\Models\User;
use App\Services\Notificaciones\FirebaseMessagingService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Http\Client\ConnectionException;

beforeEach(function () {
    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->sesion = $this->usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    );

    $this->dispositivo = $this->usuario->dispositivos()->create([
        'personal_access_token_id' => $this->sesion->accessToken->id,
        'fcm_token' => 'fcm-token-de-prueba',
        'token_hash' => hash('sha256', 'fcm-token-de-prueba'),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    $this->trabajo = new EnviarNotificacionPush(
        (int) $this->dispositivo->id,
        (int) $this->usuario->id,
        $this->dispositivo->token_hash,
        [
            'tipo' => 'prueba',
            'titulo' => 'Prueba SIGAC',
            'mensaje' => 'Este es un mensaje de prueba.',
        ]
    );

    $this->trabajo->withFakeQueueInteractions();

    $this->firebase = Mockery::mock(
        FirebaseMessagingService::class
    );
});

it('sends a notification to a valid device', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->with(
            'fcm-token-de-prueba',
            'Prueba SIGAC',
            'Este es un mensaje de prueba.',
            ['tipo' => 'prueba']
        )
        ->andReturn([
            'name' => 'projects/sigac-testing/messages/123',
        ]);
    $this->trabajo->handle($this->firebase);

    $this->trabajo->assertNotFailed();
    $this->trabajo->assertNotReleased();

    expect(Dispositivo::count())->toBe(1);
});

it('does not send to a deleted device', function () {
    $this->dispositivo->delete();

    $this->firebase->shouldNotReceive('enviar');

    $this->trabajo->handle($this->firebase);
});

it('does not send to a revoked session', function () {
    $this->sesion->accessToken->delete();

    $this->firebase->shouldNotReceive('enviar');

    $this->trabajo->handle($this->firebase);
});

it('does not send to an expired session', function () {
    $this->sesion->accessToken->update([
        'expires_at' => now()->subMinute(),
    ]);

    $this->firebase->shouldNotReceive('enviar');

    $this->trabajo->handle($this->firebase);
});

it('does not send to inactive or unverified accounts', function (
    array $attributes
) {
    $this->usuario->forceFill($attributes)->save();

    $this->firebase->shouldNotReceive('enviar');

    $this->trabajo->handle($this->firebase);
})->with([
    'inactive' => [['estado' => 'inactivo']],
    'unverified' => [['email_verified_at' => null]],
]);

it('discards jobs targeting an outdated fcm token', function () {
    $this->dispositivo->update([
        'fcm_token' => 'renewed-token',
        'token_hash' => hash('sha256', 'renewed-token'),
    ]);

    $this->firebase->shouldNotReceive('enviar');

    $this->trabajo->handle($this->firebase);

    expect($this->dispositivo->fresh()->fcm_token)
        ->toBe('renewed-token');
});

it('removes an unregistered fcm device', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow(new FirebaseMessagingException(
            httpStatus: 404,
            firebaseStatus: 'NOT_FOUND',
            fcmErrorCode: 'UNREGISTERED'
        ));

    $this->trabajo->handle($this->firebase);

    expect(Dispositivo::count())->toBe(0);

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $this->sesion->accessToken->id,
    ]);

    $this->trabajo->assertNotFailed();
    $this->trabajo->assertNotReleased();
});

it('preserves a renewed token when the previous token becomes invalid', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andReturnUsing(function () {
            $this->dispositivo->update([
                'fcm_token' => 'renewed-token',
                'token_hash' => hash('sha256', 'renewed-token'),
            ]);

            throw new FirebaseMessagingException(
                httpStatus: 404,
                firebaseStatus: 'NOT_FOUND',
                fcmErrorCode: 'UNREGISTERED'
            );
        });

    $this->trabajo->handle($this->firebase);

    expect(Dispositivo::count())->toBe(1)
        ->and($this->dispositivo->fresh()->fcm_token)
        ->toBe('renewed-token');
});

it('preserves devices when firebase rejects the request', function (
    int $status,
    string $codigo
) {
    $exception = new FirebaseMessagingException(
        httpStatus: $status,
        firebaseStatus: $codigo
    );

    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow($exception);

    $this->trabajo->handle($this->firebase);

    expect(Dispositivo::count())->toBe(1);

    $this->trabajo->assertFailedWith($exception);
    $this->trabajo->assertNotReleased();
})->with([
    [400, 'INVALID_ARGUMENT'],
    [403, 'PERMISSION_DENIED'],
    [404, 'NOT_FOUND'],
]);

it('releases jobs when firebase errors are retryable', function (
    int $status,
    string $codigo
) {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow(new FirebaseMessagingException(
            httpStatus: $status,
            firebaseStatus: $codigo
        ));

    $this->trabajo->handle($this->firebase);

    $this->trabajo->assertReleased(60);
    $this->trabajo->assertNotFailed();

    expect(Dispositivo::count())->toBe(1);
})->with([
    [429, 'RESOURCE_EXHAUSTED'],
    [500, 'INTERNAL'],
    [503, 'UNAVAILABLE'],
]);

it('respects firebase retry after delays', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow(new FirebaseMessagingException(
            httpStatus: 503,
            firebaseStatus: 'UNAVAILABLE',
            retryAfter: '120'
        ));

    $this->trabajo->handle($this->firebase);

    $this->trabajo->assertReleased(120);
});

it('preserves the minimum retry delay', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow(new FirebaseMessagingException(
            httpStatus: 429,
            firebaseStatus: 'RESOURCE_EXHAUSTED',
            retryAfter: '10'
        ));

    $this->trabajo->handle($this->firebase);

    $this->trabajo->assertReleased(60);
});

it('handles connection failures without deleting devices', function () {
    $this->firebase->shouldReceive('enviar')
        ->once()
        ->andThrow(new ConnectionException(
            'Connection failed'
        ));

    expect(fn() => $this->trabajo->handle($this->firebase))
        ->toThrow(
            RuntimeException::class,
            'No fue posible establecer comunicación con Firebase.'
        );

    expect(Dispositivo::count())->toBe(1);
});

it('encrypts queued push jobs', function () {
    expect($this->trabajo)
        ->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('does not serialize plaintext fcm tokens', function () {
    expect(serialize($this->trabajo))
        ->not->toContain('fcm-token-de-prueba');
});

it('defines bounded retry attempts and timeouts', function () {
    expect($this->trabajo->tries)->toBe(3)
        ->and($this->trabajo->timeout)->toBe(45)
        ->and($this->trabajo->backoff())->toBe([60, 300]);
});
