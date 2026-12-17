<?php

namespace App\Http\Controllers\Api\V1\Profesional;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profesional\ConsultarCitasRequest;
use App\Http\Resources\Api\V1\Profesional\CitaResource;
use App\Services\Citas\ConsultaCitasProfesionalService;
use App\Services\Citas\GestionAtencionesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CitaController extends Controller
{
    public function __construct(
        private readonly ConsultaCitasProfesionalService $consultaCitas,
        private readonly GestionAtencionesService $gestionAtenciones
    ) {}

    public function index(
        ConsultarCitasRequest $request
    ): JsonResponse {
        $citas = $this->consultaCitas->listar(
            $request->user(),
            $request->validated()
        );

        return CitaResource::collection($citas)
            ->response()
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function show(
        Request $request,
        int $idcita
    ): JsonResponse {
        $cita = $this->consultaCitas->obtener(
            $request->user(),
            $idcita
        );

        return response()->json([
            'cita' => new CitaResource($cita),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function realizar(
        Request $request,
        int $idcita
    ): JsonResponse {
        // La operación no admite parámetros de modificación.
        // El servidor determina el nuevo estado.

        if ($request->all() !== []) {
            throw ValidationException::withMessages([
                'solicitud' => [
                    'Esta operación no admite parámetros adicionales.',
                ],
            ]);
        }

        $cita = $this->gestionAtenciones->realizar(
            $request->user(),
            $idcita
        );

        if (! $cita) {
            return response()->json([
                'message' => 'Solo se pueden finalizar citas confirmadas.',

                'code' => 'INVALID_APPOINTMENT_STATE',
            ], 409)->header(
                'Cache-Control',
                'no-store, private'
            );
        }

        $cita->load(
            $this->consultaCitas->relaciones()
        );

        return response()->json([
            'message' => 'La atención fue registrada correctamente.',

            'cita' => new CitaResource($cita),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
