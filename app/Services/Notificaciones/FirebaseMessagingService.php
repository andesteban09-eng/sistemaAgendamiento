<?php

namespace App\Services\Notificaciones;

use App\Exceptions\Notificaciones\FirebaseMessagingException;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseMessagingService
{
    private const SCOPE =
        'https://www.googleapis.com/auth/firebase.messaging';

    public function enviar(
        string $token,
        string $titulo,
        string $mensaje,
        array $datos = []
    ): array {
        $projectId = config('services.firebase.project_id');

        if (! is_string($projectId) || $projectId === '') {
            throw new RuntimeException(
                'El proyecto Firebase no está configurado.'
            );
        }

        $payload = [
            'token' => $token,
            'notification' => [
                'title' => $titulo,
                'body' => $mensaje,
            ],
            'android' => [
                'priority' => 'high',
                'notification' => [
                    'visibility' => 'PRIVATE',
                ],
            ],
        ];

        if ($datos !== []) {
            foreach ($datos as $valor) {
                if (! is_string($valor)) {
                    throw new RuntimeException(
                        'Los datos FCM deben ser cadenas.'
                    );
                }
            }

            $payload['data'] = $datos;
        }

        $accessToken = $this->obtenerAccessToken();

        $response = $this->enviarSolicitud(
            $projectId,
            $payload,
            $accessToken
        );

        if (! $response->successful()) {
            $exception = $this->construirExcepcion($response);

            if (! $exception->requiereRenovarCredenciales()) {
                throw $exception;
            }

            $this->invalidarAccessToken($accessToken);

            $accessToken = $this->obtenerAccessToken();

            $response = $this->enviarSolicitud(
                $projectId,
                $payload,
                $accessToken
            );

            if (! $response->successful()) {
                $exception = $this->construirExcepcion($response);

                if ($exception->requiereRenovarCredenciales()) {
                    $this->invalidarAccessToken($accessToken);
                }

                throw $exception;
            }
        }
        $resultado = $response->json();

        if (
            ! is_array($resultado)
            || ! isset($resultado['name'])
        ) {
            throw new RuntimeException(
                'Firebase devolvió una respuesta inesperada.'
            );
        }

        return $resultado;
    }

    private function obtenerAccessToken(): string
    {
        $claveCache = $this->claveCacheAccessToken();

        $token = Cache::get($claveCache);

        if (is_string($token) && $token !== '') {
            return $token;
        }

        $resultado = $this->solicitarCredencialesOAuth(
            $this->rutaCredenciales()
        );

        $token = $resultado['access_token'] ?? null;
        $expiracion = (int) ($resultado['expires_in'] ?? 0);

        if (! is_string($token) || $token === '') {
            throw new RuntimeException(
                'No fue posible autenticar SIGAC ante Google.'
            );
        }

        if ($expiracion > 60) {
            Cache::put(
                $claveCache,
                $token,
                $expiracion - 60
            );
        }

        return $token;
    }

    private function construirExcepcion(
        Response $response
    ): FirebaseMessagingException {
        $estado = $response->json('error.status');

        $detalles = $response->json('error.details', []);

        $codigoFcm = null;

        if (is_array($detalles)) {
            foreach ($detalles as $detalle) {
                if (! is_array($detalle)) {
                    continue;
                }

                if (
                    ($detalle['@type'] ?? null) !==
                    'type.googleapis.com/google.firebase.fcm.v1.FcmError'
                ) {
                    continue;
                }

                $codigo = $detalle['errorCode'] ?? null;

                if (is_string($codigo)) {
                    $codigoFcm = $codigo;

                    break;
                }
            }
        }

        return new FirebaseMessagingException(
            httpStatus: $response->status(),
            firebaseStatus: is_string($estado)
                ? $estado
                : 'UNKNOWN',
            fcmErrorCode: $codigoFcm,
            retryAfter: $response->header('Retry-After') ?: null,
        );
    }

    private function enviarSolicitud(
        string $projectId,
        array $payload,
        string $accessToken
    ): Response {
        return Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->post(
                "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                ['message' => $payload]
            );
    }

    private function claveCacheAccessToken(): string
    {
        $ruta = $this->rutaCredenciales();

        $projectId = config('services.firebase.project_id');

        return 'firebase:oauth:'.hash(
            'sha256',
            $projectId.':'.hash_file('sha256', $ruta)
        );
    }

    private function invalidarAccessToken(
        string $accessToken
    ): void {
        $claveCache = $this->claveCacheAccessToken();

        if (Cache::get($claveCache) === $accessToken) {
            Cache::forget($claveCache);
        }
    }

    protected function solicitarCredencialesOAuth(
        string $ruta
    ): array {
        $credentials = new ServiceAccountCredentials(
            [self::SCOPE],
            $ruta
        );

        $client = new Client([
            'connect_timeout' => 3,
            'timeout' => 5,
        ]);

        return $credentials->fetchAuthToken(
            HttpHandlerFactory::build($client)
        );
    }

    private function rutaCredenciales(): string
    {
        $ruta = config('services.firebase.credentials');

        if (
            ! is_string($ruta)
            || ! is_file($ruta)
            || ! is_readable($ruta)
        ) {
            throw new RuntimeException(
                'Las credenciales de Firebase no están disponibles.'
            );
        }

        return $ruta;
    }
}
