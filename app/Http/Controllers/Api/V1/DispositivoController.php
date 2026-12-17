<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegistrarDispositivoRequest;
use App\Services\Notificaciones\GestionDispositivosService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class DispositivoController extends Controller
{
    public function __construct(
        private readonly GestionDispositivosService $dispositivos
    ) {}

    public function update(
        RegistrarDispositivoRequest $request
    ): Response {
        $datos = $request->validated();

        $this->dispositivos->registrar(
            $request->user(),
            $this->obtenerToken($request),
            $datos['fcm_token'],
            $datos['plataforma']
        );

        return response()
            ->noContent()
            ->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request): Response
    {
        $this->dispositivos->desvincular(
            $request->user(),
            $this->obtenerToken($request)
        );

        return response()
            ->noContent()
            ->header('Cache-Control', 'no-store, private');
    }

    private function obtenerToken(
        Request $request
    ): PersonalAccessToken {
        $token = $request->user()->currentAccessToken();

        if (
            ! $request->bearerToken()
            || ! ($token instanceof PersonalAccessToken)
        ) {
            throw new AuthenticationException(
                'Se requiere un token de acceso válido.'
            );
        }

        return $token;
    }
}
