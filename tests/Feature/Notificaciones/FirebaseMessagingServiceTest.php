
<?php

use App\Exceptions\Notificaciones\FirebaseMessagingException;
use App\Services\Notificaciones\FirebaseMessagingService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->archivoCredenciales = tempnam(
        sys_get_temp_dir(),
        'sigac-fcm-'
    );

    file_put_contents(
        $this->archivoCredenciales,
        '{}'
    );

    config([
        'services.firebase.project_id' => 'sigac-testing',
        'services.firebase.credentials' => $this->archivoCredenciales,
    ]);
    $this->claveCache = 'firebase:oauth:'.hash(
        'sha256',
        'sigac-testing:'.hash_file(
            'sha256',
            $this->archivoCredenciales
        )
    );

    Cache::put(
        $this->claveCache,
        'oauth-token-de-prueba',
        300
    );

    Http::preventStrayRequests();

    $this->firebase = app(FirebaseMessagingService::class);

    $this->urlFirebase =
        'https://fcm.googleapis.com/v1/projects/sigac-testing/messages:send';
});

afterEach(function () {
    if (
        isset($this->archivoCredenciales)
        && is_file($this->archivoCredenciales)
    ) {
        unlink($this->archivoCredenciales);
    }
});

it('sends a notification through fcm http v1', function () {
    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/123',
        ], 200),
    ]);

    $resultado = $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Tienes una nueva notificación.',
        ['tipo' => 'prueba']
    );

    expect($resultado['name'])
        ->toBe('projects/sigac-testing/messages/123');

    Http::assertSent(function (Request $request) {
        return $request->url() === $this->urlFirebase
            && $request->method() === 'POST'
            && $request->hasHeader(
                'Authorization',
                'Bearer oauth-token-de-prueba'
            )
            && $request['message']['token'] === 'fcm-token-de-prueba'
            && $request['message']['notification']['title'] === 'SIGAC'
            && $request['message']['notification']['body']
            === 'Tienes una nueva notificación.'
            && $request['message']['data']['tipo'] === 'prueba'
            && $request['message']['android']['notification']['visibility']
            === 'PRIVATE';
    });

    Http::assertSentCount(1);
});

it('supports notifications without additional data', function () {
    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/456',
        ]),
    ]);

    $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    Http::assertSent(
        fn (Request $request) => ! array_key_exists('data', $request['message'])
    );
});

it('rejects non string fcm data values', function (
    mixed $valor
) {
    Http::fake();

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.',
        ['valor' => $valor]
    ))->toThrow(
        RuntimeException::class,
        'Los datos FCM deben ser cadenas.'
    );

    Http::assertNothingSent();
})->with([
    'integer' => [123],
    'boolean' => [true],
    'array' => [['value']],
    'null' => [null],
]);

it('rejects a missing firebase project configuration', function () {
    Http::fake();

    config(['services.firebase.project_id' => null]);

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(
        RuntimeException::class,
        'El proyecto Firebase no está configurado.'
    );

    Http::assertNothingSent();
});

it('rejects unavailable firebase credentials', function () {
    Http::fake();

    config(['services.firebase.credentials' => null]);

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(
        RuntimeException::class,
        'Las credenciales de Firebase no están disponibles.'
    );

    Http::assertNothingSent();
});

it('handles unsuccessful firebase responses', function (
    int $status,
    string $codigo
) {
    Http::fake([
        $this->urlFirebase => Http::response([
            'error' => [
                'status' => $codigo,
                'message' => 'Información interna simulada.',
            ],
        ], $status),
    ]);

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(
        RuntimeException::class,
        "Firebase rechazó el mensaje: HTTP {$status} ({$codigo})."
    );

    Http::assertSentCount(1);
})->with([
    'invalid argument' => [400, 'INVALID_ARGUMENT'],
    'permission denied' => [403, 'PERMISSION_DENIED'],
    'not found' => [404, 'NOT_FOUND'],
    'quota exceeded' => [429, 'RESOURCE_EXHAUSTED'],
    'internal error' => [500, 'INTERNAL'],
    'unavailable' => [503, 'UNAVAILABLE'],
]);

it('rejects unexpected successful responses', function () {
    Http::fake([
        $this->urlFirebase => Http::response([], 200),
    ]);

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(
        RuntimeException::class,
        'Firebase devolvió una respuesta inesperada.'
    );
});

it('identifies unregistered fcm tokens', function () {
    Http::fake([
        $this->urlFirebase => Http::response([
            'error' => [
                'status' => 'NOT_FOUND',
                'details' => [
                    [
                        '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                        'errorCode' => 'UNREGISTERED',
                    ],
                ],
            ],
        ], 404),
    ]);

    try {
        $this->firebase->enviar(
            'fcm-token-de-prueba',
            'SIGAC',
            'Nueva notificación.'
        );

        $this->fail('Se esperaba una excepción de Firebase.');
    } catch (FirebaseMessagingException $exception) {
        expect($exception->httpStatus)->toBe(404)
            ->and($exception->fcmErrorCode)->toBe('UNREGISTERED')
            ->and($exception->tokenNoRegistrado())->toBeTrue()
            ->and($exception->esReintentable())->toBeFalse();
    }
});

it('does not classify generic errors as unregistered tokens', function (
    int $status,
    string $codigo
) {
    Http::fake([
        $this->urlFirebase => Http::response([
            'error' => ['status' => $codigo],
        ], $status),
    ]);

    try {
        $this->firebase->enviar(
            'fcm-token-de-prueba',
            'SIGAC',
            'Nueva notificación.'
        );

        $this->fail('Se esperaba una excepción de Firebase.');
    } catch (FirebaseMessagingException $exception) {
        expect($exception->tokenNoRegistrado())->toBeFalse();
    }
})->with([
    [404, 'NOT_FOUND'],
    [400, 'INVALID_ARGUMENT'],
    [403, 'PERMISSION_DENIED'],
]);

it('classifies retryable firebase errors', function (
    int $status,
    bool $reintentable
) {
    $exception = new FirebaseMessagingException(
        httpStatus: $status,
        firebaseStatus: 'TEST',
    );

    expect($exception->esReintentable())
        ->toBe($reintentable);
})->with([
    [400, false],
    [401, false],
    [403, false],
    [404, false],
    [429, true],
    [500, true],
    [502, true],
    [503, true],
    [504, true],
]);

it('preserves the firebase retry after header', function () {
    Http::fake([
        $this->urlFirebase => Http::response([
            'error' => [
                'status' => 'UNAVAILABLE',
            ],
        ], 503, [
            'Retry-After' => '120',
        ]),
    ]);

    try {
        $this->firebase->enviar(
            'fcm-token-de-prueba',
            'SIGAC',
            'Nueva notificación.'
        );

        $this->fail('Se esperaba una excepción de Firebase.');
    } catch (FirebaseMessagingException $exception) {
        expect($exception->retryAfter)->toBe('120')
            ->and($exception->esReintentable())->toBeTrue();
    }
});

it('identifies expired oauth authentication', function () {
    $exception = new FirebaseMessagingException(
        httpStatus: 401,
        firebaseStatus: 'UNAUTHENTICATED',
    );

    expect($exception->requiereRenovarCredenciales())
        ->toBeTrue();
});

it('does not confuse third party authentication with oauth expiration', function () {
    $exception = new FirebaseMessagingException(
        httpStatus: 401,
        firebaseStatus: 'UNAUTHENTICATED',
        fcmErrorCode: 'THIRD_PARTY_AUTH_ERROR',
    );

    expect($exception->requiereRenovarCredenciales())
        ->toBeFalse();
});

it('renews oauth credentials after an authentication error', function () {
    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->with($this->archivoCredenciales)
        ->andReturn([
            'access_token' => 'oauth-token-renovado',
            'expires_in' => 3600,
        ]);

    Http::fake([
        $this->urlFirebase => Http::sequence()
            ->push([
                'error' => [
                    'status' => 'UNAUTHENTICATED',
                ],
            ], 401)
            ->push([
                'name' => 'projects/sigac-testing/messages/789',
            ], 200),
    ]);

    $resultado = $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    expect($resultado['name'])
        ->toBe('projects/sigac-testing/messages/789')
        ->and(Cache::get($this->claveCache))
        ->toBe('oauth-token-renovado');

    Http::assertSentCount(2);

    $peticiones = Http::recorded();

    expect($peticiones[0][0]->hasHeader(
        'Authorization',
        'Bearer oauth-token-de-prueba'
    ))->toBeTrue();

    expect($peticiones[1][0]->hasHeader(
        'Authorization',
        'Bearer oauth-token-renovado'
    ))->toBeTrue();

    expect($peticiones[0][0]->data())
        ->toBe($peticiones[1][0]->data());
});

it('does not retry indefinitely when renewed credentials are rejected', function () {
    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->andReturn([
            'access_token' => 'oauth-token-renovado',
            'expires_in' => 3600,
        ]);

    Http::fake([
        $this->urlFirebase => Http::sequence()
            ->push([
                'error' => ['status' => 'UNAUTHENTICATED'],
            ], 401)
            ->push([
                'error' => ['status' => 'UNAUTHENTICATED'],
            ], 401),
    ]);

    expect(fn () => $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(FirebaseMessagingException::class);

    Http::assertSentCount(2);

    expect(Cache::has($this->claveCache))->toBeFalse();
});
it('does not renew oauth credentials for third party authentication errors', function () {
    Http::fake([
        $this->urlFirebase => Http::response([
            'error' => [
                'status' => 'UNAUTHENTICATED',
                'details' => [
                    [
                        '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                        'errorCode' => 'THIRD_PARTY_AUTH_ERROR',
                    ],
                ],
            ],
        ], 401),
    ]);

    expect(fn () => $this->firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(FirebaseMessagingException::class);

    Http::assertSentCount(1);

    expect(Cache::get($this->claveCache))
        ->toBe('oauth-token-de-prueba');
});
it('obtains oauth credentials when the cache is empty', function () {
    Cache::forget($this->claveCache);

    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->andReturn([
            'access_token' => 'oauth-token-nuevo',
            'expires_in' => 3600,
        ]);

    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/123',
        ]),
    ]);

    $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    expect(Cache::get($this->claveCache))
        ->toBe('oauth-token-nuevo');

    Http::assertSent(
        fn (Request $request) => $request->hasHeader(
            'Authorization',
            'Bearer oauth-token-nuevo'
        )
    );

    Http::assertSentCount(1);
});

it('reuses cached oauth credentials without requesting new ones', function () {
    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldNotReceive('solicitarCredencialesOAuth');

    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/123',
        ]),
    ]);

    $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Otra notificación.'
    );

    Http::assertSentCount(2);
});

it('rejects invalid oauth authentication responses', function () {
    Cache::forget($this->claveCache);

    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->andReturn([]);

    Http::fake();

    expect(fn () => $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    ))->toThrow(
        RuntimeException::class,
        'No fue posible autenticar SIGAC ante Google.'
    );

    Http::assertNothingSent();

    expect(Cache::has($this->claveCache))->toBeFalse();
});

it('does not cache oauth credentials close to expiration', function () {
    Cache::forget($this->claveCache);

    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->andReturn([
            'access_token' => 'oauth-token-temporal',
            'expires_in' => 30,
        ]);

    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/123',
        ]),
    ]);

    $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    expect(Cache::has($this->claveCache))->toBeFalse();

    Http::assertSentCount(1);
});

it('expires cached oauth credentials before their actual expiration', function () {
    Cache::forget($this->claveCache);

    $firebase = Mockery::mock(FirebaseMessagingService::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $firebase->shouldReceive('solicitarCredencialesOAuth')
        ->once()
        ->andReturn([
            'access_token' => 'oauth-token-nuevo',
            'expires_in' => 3600,
        ]);

    Http::fake([
        $this->urlFirebase => Http::response([
            'name' => 'projects/sigac-testing/messages/123',
        ]),
    ]);

    $firebase->enviar(
        'fcm-token-de-prueba',
        'SIGAC',
        'Nueva notificación.'
    );

    $this->travel(3539)->seconds();

    expect(Cache::has($this->claveCache))->toBeTrue();

    $this->travel(2)->seconds();

    expect(Cache::has($this->claveCache))->toBeFalse();

    $this->travelBack();
});
