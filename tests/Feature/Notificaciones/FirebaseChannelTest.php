
<?php

use App\Jobs\EnviarNotificacionPush;
use App\Models\Dispositivo;
use App\Models\User;
use App\Notifications\Channels\FirebaseChannel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Queue;

function crearDispositivoParaCanal(
    User $usuario,
    string $token,
    bool $expirado = false
): Dispositivo {
    $sesion = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        $expirado ? now()->subMinute() : now()->addDays(7)
    );

    return $usuario->dispositivos()->create([
        'personal_access_token_id' => $sesion->accessToken->id,
        'fcm_token' => $token,
        'token_hash' => hash('sha256', $token),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);
}

beforeEach(function () {
    Queue::fake();

    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->canal = app(FirebaseChannel::class);

    $this->notificacion = new class extends Notification
    {
        public function via(object $notifiable): array
        {
            return [FirebaseChannel::class];
        }

        public function toFirebase(object $notifiable): array
        {
            return ['tipo' => 'prueba'];
        }
    };
});

it('queues a push job for each active device', function () {
    $primero = crearDispositivoParaCanal(
        $this->usuario,
        'device-one'
    );

    $segundo = crearDispositivoParaCanal(
        $this->usuario,
        'device-two'
    );

    $this->usuario->notify($this->notificacion);

    Queue::assertPushed(EnviarNotificacionPush::class, 2);

    foreach ([$primero, $segundo] as $dispositivo) {
        Queue::assertPushed(
            EnviarNotificacionPush::class,
            function ($job) use ($dispositivo) {
                return $job->idDispositivo === (int) $dispositivo->id
                    && $job->idUsuario === (int) $this->usuario->id
                    && $job->tokenHash === $dispositivo->token_hash
                    && $job->datos === ['tipo' => 'prueba']
                    && $job->connection === 'database'
                    && $job->queue === 'notificaciones'
                    && $job->afterCommit === false;
            }
        );
    }
});

it('does not queue notifications for expired sessions', function () {
    crearDispositivoParaCanal(
        $this->usuario,
        'expired-device',
        true
    );

    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});

it('does not queue notifications for revoked sessions', function () {
    $dispositivo = crearDispositivoParaCanal(
        $this->usuario,
        'revoked-device'
    );

    $dispositivo->accessToken()->delete();

    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});

it('does not notify inactive or unverified accounts', function (
    array $attributes
) {
    crearDispositivoParaCanal(
        $this->usuario,
        'device-one'
    );

    $this->usuario->forceFill($attributes)->save();

    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
})->with([
    'inactive' => [['estado' => 'inactivo']],
    'unverified' => [['email_verified_at' => null]],
]);

it('does not notify devices belonging to another user', function () {
    $otroUsuario = User::factory()->create();

    crearDispositivoParaCanal(
        $otroUsuario,
        'another-device'
    );

    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});

it('supports users without registered devices', function () {
    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});

it('rejects notifications without firebase content', function () {
    $notificacion = new class extends Notification {};

    expect(fn () => $this->canal->send(
        $this->usuario,
        $notificacion
    ))->toThrow(LogicException::class);

    Queue::assertNothingPushed();
});

it('rejects anonymous recipients', function () {
    $destinatario = new AnonymousNotifiable;

    expect(fn () => $this->canal->send(
        $destinatario,
        $this->notificacion
    ))->toThrow(LogicException::class);

    Queue::assertNothingPushed();
});

it('excludes devices with inconsistent session ownership', function () {
    $dispositivo = crearDispositivoParaCanal(
        $this->usuario,
        'device-one'
    );

    $otroUsuario = User::factory()->create();

    $dispositivo->update([
        'user_id' => $otroUsuario->id,
    ]);

    $otroUsuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});

it('excludes sessions exceeding sanctum global expiration', function () {
    config(['sanctum.expiration' => 60]);

    $dispositivo = crearDispositivoParaCanal(
        $this->usuario,
        'device-one'
    );

    $dispositivo->accessToken()->update([
        'created_at' => now()->subMinutes(61),
    ]);

    $this->usuario->notify($this->notificacion);

    Queue::assertNothingPushed();
});
