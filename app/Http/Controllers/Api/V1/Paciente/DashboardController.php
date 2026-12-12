<?php

namespace App\Http\Controllers\Api\V1\Paciente;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CitaResource;
use App\Services\Dashboards\PacienteDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        PacienteDashboardService $dashboard
    ): JsonResponse {
        $datos = $dashboard->consultar(
            $request->user()
        );

        return response()->json([
            'perfil_completo' =>
            $datos['paciente'] !== null,

            'metricas' => [
                'pendientes' =>
                $datos['totalPendientes'],
            ],

            'proxima_cita' => $datos['proximaCita']
                ? new CitaResource($datos['proximaCita'])
                : null,

        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
