<?php

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

function crearNotificacionApi(
    User $usuario,
    array $atributos = []
): DatabaseNotification {
    return $usuario->notifications()->create(
        array_replace([
            'id' => (string) Str::uuid(),
            'type' => 'App\Notifications\CitaAgendadaNotification',
            'data' => [
                'tipo' => 'cita_agendada',
                'titulo' => 'Cita agendada exitosamente',
                'mensaje' => 'Tu cita fue agendada.',
                'idcita' => 100,
                'fecha' => '18/12/2026',
                'hora' => '8:00 AM',
                'sede' => 'Sede principal',
                'servicio' => 'Medicina General',
            ],
            'read_at' => null,
        ], $atributos)
    );
}

beforeEach(function () {
    $this->endpoint = '/api/v1/notificaciones';

    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->otroUsuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->sesion = $this->usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    );
});

it('requires authentication for notification operations', function (
    string $metodo,
    string $ruta
) {
    $this->json(
        $metodo,
        $this->endpoint.$ruta
    )->assertUnauthorized();
})->with([
    'history' => ['GET', ''],
    'unread count' => ['GET', '/no-leidas'],
    'mark all' => ['PATCH', '/leer-todas'],
    'mark one' => [
        'PATCH',
        '/8f4ac810-cd3e-4b12-9b62-7f8bb20cc331/leer',
    ],
]);

it('allows supported roles without requiring a complete profile', function (
    string $rol
) {
    $this->usuario->update([
        'rol' => $rol,
    ]);

    crearNotificacionApi($this->usuario);

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data');
})->with([
    'paciente',
    'profesional',
]);

it('rejects unsupported notification roles', function (
    string $rol
) {
    $this->usuario->update([
        'rol' => $rol,
    ]);

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
]);

it('rejects inactive or unverified notification accounts', function (
    array $atributos
) {
    $this->usuario->forceFill($atributos)->save();

    $respuesta = $this
        ->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint);

    expect($respuesta->status())
        ->toBeIn([401, 403]);
})->with([
    'inactive' => [
        ['estado' => 'inactivo'],
    ],
    'unverified' => [
        ['email_verified_at' => null],
    ],
]);

it('rejects expired notification access tokens', function () {
    $this->sesion->accessToken->update([
        'expires_at' => now()->subMinute(),
    ]);

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('rejects revoked notification access tokens', function () {
    $this->sesion->accessToken->delete();

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('rejects notification access through a web session alone', function () {
    $this->actingAs($this->usuario, 'web')
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('only returns notifications belonging to the authenticated user', function () {
    $propia = crearNotificacionApi(
        $this->usuario
    );

    $ajena = crearNotificacionApi(
        $this->otroUsuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $propia->id)
        ->assertJsonMissing([
            'id' => $ajena->id,
        ]);
});

it('returns the notification resource without exposing internal attributes', function () {
    $notificacion = crearNotificacionApi(
        $this->usuario,
        [
            'data' => [
                'tipo' => 'cita_recordatorio',
                'titulo' => 'Recordatorio de cita',
                'mensaje' => 'Tienes una próxima cita.',
                'idcita' => 148,
                'version' => 0,
                'anticipacion' => 1440,
                'fecha' => '18/12/2026',
                'hora' => '8:00 AM',
                'sede' => 'Sede principal',
                'servicio' => 'Medicina General',
                'atributo_interno' => 'no debe exponerse',
            ],
        ]
    );

    $respuesta = $this
        ->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.id', $notificacion->id)
        ->assertJsonPath('data.0.tipo', 'cita_recordatorio')
        ->assertJsonPath('data.0.idcita', 148)
        ->assertJsonPath('data.0.leida', false)
        ->assertJsonPath('data.0.leida_en', null)
        ->assertJsonPath('data.0.datos.anticipacion', 1440)
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'tipo',
                    'titulo',
                    'mensaje',
                    'idcita',
                    'leida',
                    'leida_en',
                    'creada_en',
                    'datos',
                ],
            ],
            'links',
            'meta',
        ]);

    expect($respuesta->json('data.0'))
        ->not->toHaveKeys([
            'type',
            'notifiable_type',
            'notifiable_id',
            'read_at',
            'updated_at',
        ]);

    expect($respuesta->json('data.0.datos'))
        ->not->toHaveKey('atributo_interno');
});

it('returns an empty paginated notification history', function () {
    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});
it('orders notifications from newest to oldest', function () {
    $this->travelTo(
        now()->startOfSecond()
    );

    $primera = crearNotificacionApi(
        $this->usuario
    );

    $this->travel(1)->minutes();

    $segunda = crearNotificacionApi(
        $this->usuario
    );

    $this->travel(1)->minutes();

    $tercera = crearNotificacionApi(
        $this->usuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.id', $tercera->id)
        ->assertJsonPath('data.1.id', $segunda->id)
        ->assertJsonPath('data.2.id', $primera->id);
});

it('paginates notification history', function () {
    for ($i = 0; $i < 18; $i++) {
        crearNotificacionApi($this->usuario);
    }

    crearNotificacionApi($this->otroUsuario);

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.total', 18)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.last_page', 2);

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint.'?page=2')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.current_page', 2);
});

it('uses a deterministic order for notifications created at the same time', function () {
    $this->travelTo(
        now()->startOfSecond()
    );

    $primera = crearNotificacionApi(
        $this->usuario,
        [
            'id' => '00000000-0000-4000-8000-000000000001',
        ]
    );

    $segunda = crearNotificacionApi(
        $this->usuario,
        [
            'id' => '00000000-0000-4000-8000-000000000002',
        ]
    );

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.id', $segunda->id)
        ->assertJsonPath('data.1.id', $primera->id);
});

it('filters notifications by their read status', function (
    string $filtro,
    bool $leida
) {
    $pendiente = crearNotificacionApi(
        $this->usuario
    );

    $leidaAnteriormente = crearNotificacionApi(
        $this->usuario,
        [
            'read_at' => now()->subMinute(),
        ]
    );

    $esperada = $leida
        ? $leidaAnteriormente
        : $pendiente;

    $this->withToken($this->sesion->plainTextToken)
        ->getJson(
            $this->endpoint.'?leida='.$filtro
        )
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $esperada->id)
        ->assertJsonPath('data.0.leida', $leida);
})->with([
    'unread' => ['0', false],
    'read' => ['1', true],
]);

it('counts only unread notifications of the authenticated user', function () {
    crearNotificacionApi($this->usuario);
    crearNotificacionApi($this->usuario);

    crearNotificacionApi(
        $this->usuario,
        ['read_at' => now()]
    );

    crearNotificacionApi($this->otroUsuario);

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint.'/no-leidas')
        ->assertOk()
        ->assertExactJson([
            'no_leidas' => 2,
        ]);
});

it('returns zero when there are no unread notifications', function () {
    crearNotificacionApi(
        $this->usuario,
        ['read_at' => now()]
    );

    $this->withToken($this->sesion->plainTextToken)
        ->getJson($this->endpoint.'/no-leidas')
        ->assertOk()
        ->assertExactJson([
            'no_leidas' => 0,
        ]);
});

it('marks an owned notification as read', function () {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $otra = crearNotificacionApi(
        $this->usuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson(
            $this->endpoint.'/'.$notificacion->id.'/leer'
        )
        ->assertNoContent();

    expect($notificacion->fresh()->read_at)
        ->not->toBeNull()
        ->and($otra->fresh()->read_at)
        ->toBeNull();
});

it('preserves the original notification read timestamp', function () {
    $this->travelTo(
        now()->startOfSecond()
    );

    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $ruta = $this->endpoint.'/'.$notificacion->id.'/leer';

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson($ruta)
        ->assertNoContent();

    $fechaOriginal = $notificacion
        ->fresh()
        ->read_at
        ->toIso8601String();

    $this->travel(10)->minutes();

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson($ruta)
        ->assertNoContent();

    expect(
        $notificacion->fresh()->read_at->toIso8601String()
    )->toBe($fechaOriginal);
});

it('cannot mark another users notification as read', function () {
    $notificacion = crearNotificacionApi(
        $this->otroUsuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson(
            $this->endpoint.'/'.$notificacion->id.'/leer'
        )
        ->assertNotFound();

    expect($notificacion->fresh()->read_at)
        ->toBeNull();
});
it('returns not found for unknown or malformed notification identifiers', function (
    string $id
) {
    $this->withToken($this->sesion->plainTextToken)
        ->patchJson(
            $this->endpoint.'/'.$id.'/leer'
        )
        ->assertNotFound();
})->with([
    'unknown uuid' => [
        '8f4ac810-cd3e-4b12-9b62-7f8bb20cc331',
    ],
    'invalid uuid' => [
        'invalid-id',
    ],
    'numeric identifier' => [
        '100',
    ],
]);

it('marks all owned notifications as read without affecting other users', function () {
    crearNotificacionApi($this->usuario);
    crearNotificacionApi($this->usuario);

    $anterior = crearNotificacionApi(
        $this->usuario,
        [
            'read_at' => now()->subDay(),
        ]
    );

    $fechaOriginal = $anterior
        ->fresh()
        ->read_at
        ->toIso8601String();

    $ajena = crearNotificacionApi(
        $this->otroUsuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson($this->endpoint.'/leer-todas')
        ->assertNoContent();

    expect(
        $this->usuario->unreadNotifications()->count()
    )->toBe(0)
        ->and($ajena->fresh()->read_at)
        ->toBeNull()
        ->and($anterior->fresh()->read_at->toIso8601String())
        ->toBe($fechaOriginal)
        ->and($this->usuario->notifications()->count())
        ->toBe(3);
});

it('marks all notifications as read idempotently', function () {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson($this->endpoint.'/leer-todas')
        ->assertNoContent();

    $fechaOriginal = $notificacion
        ->fresh()
        ->read_at
        ->toIso8601String();

    $this->travel(10)->minutes();

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson($this->endpoint.'/leer-todas')
        ->assertNoContent();

    expect(
        $notificacion->fresh()->read_at->toIso8601String()
    )->toBe($fechaOriginal);
});

it('updates the unread count after notification read operations', function () {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    crearNotificacionApi($this->usuario);

    $token = $this->sesion->plainTextToken;

    $this->withToken($token)
        ->getJson($this->endpoint.'/no-leidas')
        ->assertJsonPath('no_leidas', 2);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->patchJson(
            $this->endpoint.'/'.$notificacion->id.'/leer'
        )
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson($this->endpoint.'/no-leidas')
        ->assertJsonPath('no_leidas', 1);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->patchJson($this->endpoint.'/leer-todas')
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->getJson($this->endpoint.'/no-leidas')
        ->assertJsonPath('no_leidas', 0);
});
it('validates notification history query parameters', function (
    string $consulta,
    string $campo
) {
    $this->withToken($this->sesion->plainTextToken)
        ->getJson(
            $this->endpoint.'?'.$consulta
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'zero page' => ['page=0', 'page'],
    'negative page' => ['page=-1', 'page'],
    'invalid page' => ['page=abc', 'page'],
    'zero page size' => ['per_page=0', 'per_page'],
    'oversized page' => ['per_page=51', 'per_page'],
    'invalid page size' => ['per_page=abc', 'per_page'],
    'invalid read filter' => ['leida=2', 'leida'],
    'invalid boolean' => ['leida=abc', 'leida'],
    'unknown user filter' => ['user_id=999', 'user_id'],
    'unknown order' => ['order=asc', 'order'],
    'unknown notification type' => ['type=general', 'type'],
]);

it('rejects additional attributes when marking a notification as read', function (
    string $campo
) {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson(
            $this->endpoint.'/'.$notificacion->id.'/leer',
            [
                $campo => 'valor-no-permitido',
            ]
        )
        ->assertUnprocessable();

    expect($notificacion->fresh()->read_at)
        ->toBeNull();
})->with([
    'id',
    'user_id',
    'notifiable_id',
    'notifiable_type',
    'data',
    'read_at',
    'created_at',
]);

it('rejects additional parameters for the unread count', function () {
    $this->withToken($this->sesion->plainTextToken)
        ->getJson(
            $this->endpoint.'/no-leidas?user_id=999'
        )
        ->assertUnprocessable();
});

it('rejects additional parameters when marking all notifications as read', function () {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $this->withToken($this->sesion->plainTextToken)
        ->patchJson(
            $this->endpoint.'/leer-todas',
            [
                'user_id' => $this->otroUsuario->id,
            ]
        )
        ->assertUnprocessable();

    expect($notificacion->fresh()->read_at)
        ->toBeNull();
});

it('prevents caching notification responses', function (
    string $metodo,
    string $ruta
) {
    $notificacion = crearNotificacionApi(
        $this->usuario
    );

    $ruta = str_replace(
        '{id}',
        $notificacion->id,
        $ruta
    );

    $respuesta = $this
        ->withToken($this->sesion->plainTextToken)
        ->json(
            $metodo,
            $this->endpoint.$ruta
        );

    expect($respuesta->status())
        ->toBeIn([200, 204]);

    expect(
        $respuesta->headers->get('Cache-Control')
    )->toContain('no-store')
        ->toContain('private');
})->with([
    'history' => ['GET', ''],
    'unread count' => ['GET', '/no-leidas'],
    'mark one' => ['PATCH', '/{id}/leer'],
    'mark all' => ['PATCH', '/leer-todas'],
]);
