<?php

namespace App\Http\Controllers\Api\V1\Profesional;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Profesional\CitaResource;
use App\Services\Dashboards\ProfesionalDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        ProfesionalDashboardService $dashboard
    ): JsonResponse {
        $datos = $dashboard->consultar(
            $request->user()
        );

        return response()->json([
            'perfil_activo' => $datos['perfilActivo'],

            'puede_atender' => $datos['puedeAtender'],

            'estado_operativo' => $datos['estadoOperativo'],

            'metricas' => [
                'hoy' => $datos['citasHoy'],

                'pendientes' => $datos['citasPendientes'],

                'confirmadas' => $datos['citasConfirmadas'],

                'realizadas' => $datos['citasRealizadas'],

                'canceladas' => $datos['citasCanceladas'],

                'no_asistio' => $datos['citasNoAsistio'],
            ],

            'proxima_cita' => $datos['proximaCita']
                ? new CitaResource($datos['proximaCita'])
                : null,

            'citas_por_atender' => CitaResource::collection(
                $datos['citasPorAtender']
            ),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
