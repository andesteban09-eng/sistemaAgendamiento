<?php

namespace App\Http\Resources\Api\V1\Paciente;

use App\Services\Citas\DisponibilidadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HorarioDisponibleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fechaHora = app(DisponibilidadService::class)
            ->obtenerFechaHora($this->resource);

        $profesional = $this->profesional;

        $usuario = $profesional->user;

        $sede = $this->sede;

        return [
            'idhorariodispo' => (int) $this->idhorariodispo,

            'fecha' => $fechaHora->toDateString(),

            'fechahora' => $fechaHora->toIso8601String(),

            'profesional' => [
                'idprofesionalsalud' => (int) $profesional->idprofesionalsalud,

                'nombre' => trim(
                    $usuario->name.' '.$usuario->last_name
                ),
            ],

            'sede' => [
                'idsede' => (int) $sede->idsede,
                'nombre' => $sede->nombre,
                'ciudad' => $sede->ciudad,
                'direccion' => $sede->direccion,
            ],

            'consultorio' => $this->consultorio,
        ];
    }
}
