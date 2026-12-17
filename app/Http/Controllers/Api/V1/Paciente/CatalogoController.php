<?php

namespace App\Http\Controllers\Api\V1\Paciente;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Paciente\ServicioResource;
use App\Http\Resources\Api\V1\Paciente\TipoServicioResource;
use App\Services\Servicios\CatalogoServiciosService;
use Illuminate\Http\JsonResponse;

class CatalogoController extends Controller
{
    public function tipos(
        CatalogoServiciosService $catalogo
    ): JsonResponse {
        return response()->json([
            'tipos_servicio' => TipoServicioResource::collection(
                $catalogo->tiposActivos()
            ),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function servicios(
        int $idtiposervicio,
        CatalogoServiciosService $catalogo
    ): JsonResponse {
        return response()->json([
            'servicios' => ServicioResource::collection(
                $catalogo->serviciosActivos(
                    $idtiposervicio
                )
            ),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
