<?php

namespace App\Http\Resources\Api\V1\Profesional;

use App\Services\Dashboards\ProfesionalDashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CitaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $paciente = $this->paciente;

        $usuarioPaciente = $paciente?->user;

        $servicio = $this->servicio;

        $agenda = $this->agenda;

        $sede = $agenda?->sede;

        $profesional = $request->user()?->profesional;

        $puedeAtender =
            $profesional?->puedeFinalizarAtenciones() ?? false;

        $puedeRealizar = app(
            ProfesionalDashboardService::class
        )->puedeRealizar(
            $this->resource,
            $puedeAtender
        );

        return [
            'idcita' => (int) $this->idcita,

            'fechacita' => $this->fechaHoraInicio()
                ->toIso8601String(),

            'estadocita' => $this->estadocita,

            'paciente' => $paciente ? [
                'idpaciente' => (int) $paciente->idpaciente,

                'nombre' => trim(
                    ($usuarioPaciente?->name ?? '').' '.
                        ($usuarioPaciente?->last_name ?? '')
                ),
            ] : null,

            'servicio' => $servicio ? [
                'idservicio' => (int) $servicio->idservicio,

                'nombre' => $servicio->nombre,
            ] : null,

            'sede' => $sede ? [
                'idsede' => (int) $sede->idsede,

                'nombre' => $sede->nombre,
            ] : null,

            'consultorio' => $agenda?->consultorio,

            'puede_realizar' => $puedeRealizar,
        ];
    }
}
