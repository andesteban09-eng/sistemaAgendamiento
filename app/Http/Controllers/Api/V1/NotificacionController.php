<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConsultarNotificacionesRequest;
use App\Http\Resources\Api\V1\NotificacionResource;
use App\Services\Notificaciones\GestionNotificacionesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class NotificacionController extends Controller
{
    public function __construct(
        private readonly GestionNotificacionesService $gestion
    ) {}

    public function index(
        ConsultarNotificacionesRequest $request
    ): JsonResponse {
        $notificaciones = $this->gestion->listar(
            $request->user(),
            $request->validated()
        );

        $notificaciones->appends(
            $request->validated()
        );

        return NotificacionResource::collection(
            $notificaciones
        )
            ->response()
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function noLeidas(
        Request $request
    ): JsonResponse {
        $this->validarSolicitudVacia($request);

        return response()->json([
            'no_leidas' => $this->gestion
                ->contarNoLeidas($request->user()),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function leer(
        Request $request,
        string $id
    ): Response {
        $this->validarSolicitudVacia($request);

        $this->gestion->marcarComoLeida(
            $request->user(),
            $id
        );

        return response()
            ->noContent()
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function leerTodas(
        Request $request
    ): Response {
        $this->validarSolicitudVacia($request);

        $this->gestion->marcarTodasComoLeidas(
            $request->user()
        );

        return response()
            ->noContent()
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    private function validarSolicitudVacia(
        Request $request
    ): void {
        if ($request->all() !== []) {
            throw ValidationException::withMessages([
                'solicitud' => [
                    'Esta operación no admite parámetros adicionales.',
                ],
            ]);
        }
    }
}
