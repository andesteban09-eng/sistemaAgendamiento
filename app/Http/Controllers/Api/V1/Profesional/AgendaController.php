<?php

namespace App\Http\Controllers\Api\V1\Profesional;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profesional\ConsultarAgendaRequest;
use App\Http\Resources\Api\V1\Profesional\CitaResource;
use App\Services\Citas\ConsultaCitasProfesionalService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class AgendaController extends Controller
{
    public function index(
        ConsultarAgendaRequest $request,
        ConsultaCitasProfesionalService $consultaCitas
    ): JsonResponse {
        $validated = $request->validated();

        $desde = Carbon::parse(
            $validated['desde'],
            'America/Bogota'
        )->startOfDay();

        $hasta = Carbon::parse(
            $validated['hasta'],
            'America/Bogota'
        )->startOfDay();

        $datos = $consultaCitas->consultar(
            $request->user(),
            $desde,
            $hasta
        );

        return response()->json([
            'desde' => $desde->toDateString(),

            'hasta' => $hasta->toDateString(),

            'zona_horaria' => 'America/Bogota',

            'perfil_activo' => $datos['perfilActivo'],

            'puede_atender' => $datos['puedeAtender'],

            'estado_operativo' => $datos['estadoOperativo'],

            'citas' => CitaResource::collection(
                $datos['citas']
            ),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
