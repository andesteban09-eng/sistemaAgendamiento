
<?php

use App\Models\Dispositivo;
use App\Models\User;
use App\Services\Security\CredentialRevocationService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

function crearSesionDispositivo(User $user): NewAccessToken
{
    return $user->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    );
}

function datosDispositivo(
    string $token = 'fcm-token-de-prueba',
    string $plataforma = 'android'
): array {
    return [
        'fcm_token' => $token,
        'plataforma' => $plataforma,
    ];
}

beforeEach(function () {
    $this->endpoint = '/api/v1/dispositivos/actual';

    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->sesion = crearSesionDispositivo($this->usuario);
});

it('requires authentication for device operations', function (
    string $method
) {
    $this->json($method, $this->endpoint)
        ->assertUnauthorized();
})->with(['PUT', 'DELETE']);

it('registers devices for supported roles', function (
    string $rol
) {
    $this->usuario->update(['rol' => $rol]);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertNoContent();

    $this->assertDatabaseHas('dispositivos', [
        'user_id' => $this->usuario->id,
        'personal_access_token_id' => $this->sesion->accessToken->id,
        'plataforma' => 'android',
    ]);
})->with(['paciente', 'profesional']);

it('rejects unsupported roles', function (
    string $rol
) {
    $this->usuario->update(['rol' => $rol]);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertForbidden();

    expect(Dispositivo::count())->toBe(0);
})->with(['administrador', 'auxiliar']);

it('rejects inactive or unverified accounts', function (
    array $attributes
) {
    $this->usuario->forceFill($attributes)->save();

    $response = $this->withToken(
        $this->sesion->plainTextToken
    )->putJson($this->endpoint, datosDispositivo());

    expect($response->status())->toBeIn([401, 403]);

    expect(Dispositivo::count())->toBe(0);
})->with([
    'inactive' => [['estado' => 'inactivo']],
    'unverified' => [['email_verified_at' => null]],
]);

it('rejects expired access tokens', function () {
    $this->sesion->accessToken->update([
        'expires_at' => now()->subMinute(),
    ]);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertUnauthorized();

    expect(Dispositivo::count())->toBe(0);
});

it('rejects revoked access tokens', function () {
    $this->sesion->accessToken->delete();

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertUnauthorized();

    expect(Dispositivo::count())->toBe(0);
});

it('rejects authentication through a web session alone', function () {
    $this->actingAs($this->usuario, 'web')
        ->putJson($this->endpoint, datosDispositivo())
        ->assertUnauthorized();

    expect(Dispositivo::count())->toBe(0);
});

it('validates device registration attributes', function (
    array $datos,
    string $campo
) {
    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Dispositivo::count())->toBe(0);
})->with([
    'missing token' => [
        ['plataforma' => 'android'],
        'fcm_token',
    ],
    'empty token' => [
        ['fcm_token' => '', 'plataforma' => 'android'],
        'fcm_token',
    ],
    'invalid token type' => [
        ['fcm_token' => 123, 'plataforma' => 'android'],
        'fcm_token',
    ],
    'token with spaces' => [
        ['fcm_token' => 'invalid token', 'plataforma' => 'android'],
        'fcm_token',
    ],
    'oversized token' => [
        ['fcm_token' => str_repeat('a', 4097), 'plataforma' => 'android'],
        'fcm_token',
    ],
    'missing platform' => [
        ['fcm_token' => 'valid-token'],
        'plataforma',
    ],
    'invalid platform' => [
        ['fcm_token' => 'valid-token', 'plataforma' => 'windows'],
        'plataforma',
    ],
]);

it('rejects protected device attributes', function (
    string $campo
) {
    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, [
            ...datosDispositivo(),
            $campo => 999,
        ])
        ->assertUnprocessable();

    expect(Dispositivo::count())->toBe(0);
})->with([
    'id',
    'user_id',
    'personal_access_token_id',
    'token_hash',
    'ultima_actividad',
]);

it('encrypts the fcm token and preserves its hash', function () {
    $datos = datosDispositivo();

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, $datos)
        ->assertNoContent();

    $dispositivo = Dispositivo::firstOrFail();

    expect($dispositivo->fcm_token)
        ->toBe($datos['fcm_token'])
        ->and($dispositivo->getRawOriginal('fcm_token'))
        ->not->toBe($datos['fcm_token'])
        ->and($dispositivo->token_hash)
        ->toBe(hash('sha256', $datos['fcm_token']));

    expect($dispositivo->toArray())
        ->not->toHaveKeys(['fcm_token', 'token_hash']);
});

it('registers the same device idempotently', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->app['auth']->forgetGuards();

        $this->withToken($this->sesion->plainTextToken)
            ->putJson($this->endpoint, datosDispositivo())
            ->assertNoContent();
    }

    expect(Dispositivo::count())->toBe(1);
});

it('updates a renewed fcm token', function () {
    $this->withToken($this->sesion->plainTextToken)
        ->putJson(
            $this->endpoint,
            datosDispositivo('original-token')
        )
        ->assertNoContent();

    $id = Dispositivo::firstOrFail()->id;

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->putJson(
            $this->endpoint,
            datosDispositivo('renewed-token')
        )
        ->assertNoContent();

    expect(Dispositivo::count())->toBe(1)
        ->and(Dispositivo::findOrFail($id)->fcm_token)
        ->toBe('renewed-token');
});

it('supports multiple devices for the same user', function () {
    $otraSesion = crearSesionDispositivo($this->usuario);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-one'))
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($otraSesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-two'))
        ->assertNoContent();

    expect($this->usuario->dispositivos()->count())->toBe(2);
});

it('transfers a device when another account registers it', function () {
    $otroUsuario = User::factory()->create([
        'rol' => 'profesional',
    ]);

    $otraSesion = crearSesionDispositivo($otroUsuario);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($otraSesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertNoContent();

    expect(Dispositivo::count())->toBe(1)
        ->and($this->usuario->dispositivos()->count())->toBe(0)
        ->and($otroUsuario->dispositivos()->count())->toBe(1);

    $this->assertDatabaseHas('dispositivos', [
        'user_id' => $otroUsuario->id,
        'personal_access_token_id' => $otraSesion->accessToken->id,
    ]);
});

it('unlinks only the current device without revoking its session', function () {
    $otraSesion = crearSesionDispositivo($this->usuario);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-one'))
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($otraSesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-two'))
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->deleteJson($this->endpoint)
        ->assertNoContent();

    $this->assertDatabaseMissing('dispositivos', [
        'personal_access_token_id' => $this->sesion->accessToken->id,
    ]);

    $this->assertDatabaseHas('dispositivos', [
        'personal_access_token_id' => $otraSesion->accessToken->id,
    ]);

    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $this->sesion->accessToken->id,
    ]);
});

it('unlinks a device idempotently', function () {
    for ($i = 0; $i < 2; $i++) {
        $this->app['auth']->forgetGuards();

        $this->withToken($this->sesion->plainTextToken)
            ->deleteJson($this->endpoint)
            ->assertNoContent();
    }

    expect(Dispositivo::count())->toBe(0);
});

it('removes the current device when its session is revoked', function () {
    $otraSesion = crearSesionDispositivo($this->usuario);

    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-one'))
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($otraSesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-two'))
        ->assertNoContent();

    $this->app['auth']->forgetGuards();

    $this->withToken($this->sesion->plainTextToken)
        ->deleteJson('/api/v1/tokens/current')
        ->assertNoContent();

    $this->assertDatabaseMissing('dispositivos', [
        'personal_access_token_id' => $this->sesion->accessToken->id,
    ]);

    $this->assertDatabaseHas('dispositivos', [
        'personal_access_token_id' => $otraSesion->accessToken->id,
    ]);
});

it('removes devices when all user credentials are revoked', function () {
    $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-one'))
        ->assertNoContent();

    $otroUsuario = User::factory()->create();
    $otraSesion = crearSesionDispositivo($otroUsuario);

    $this->app['auth']->forgetGuards();

    $this->withToken($otraSesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo('device-two'))
        ->assertNoContent();

    DB::transaction(function () {
        app(CredentialRevocationService::class)
            ->revoke($this->usuario);
    });

    expect($this->usuario->dispositivos()->count())->toBe(0)
        ->and($otroUsuario->dispositivos()->count())->toBe(1);
});

it('prevents caching device registration responses', function () {
    $response = $this->withToken($this->sesion->plainTextToken)
        ->putJson($this->endpoint, datosDispositivo())
        ->assertNoContent();

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private');
});
