<?php

namespace App\Http\Resources\Api\V1;

use App\Services\Citas\GestionCitasService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CitaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $agenda = $this->agenda;
        $profesional = $agenda?->profesional;
        $usuarioProfesional = $profesional?->user;
        $sede = $agenda?->sede;
        $gestionCitas = app(GestionCitasService::class);
        $cita = $this->resource;

        return [
            'idcita' => (int) $this->idcita,

            'fechacita' => $this->fechaHoraInicio()
                ->toIso8601String(),

            'estadocita' => $this->estadocita,
            'idhorariodispo' => (int) $this->idhorariodispo,

            'detalle' => $this->detalle,

            'numreprogramaciones' => (int) $this->numreprogramaciones,

            'reprogramaciones_restantes' => $gestionCitas->reprogramacionesRestantes($cita),

            'puede_reprogramar' => $gestionCitas->puedeReprogramar($cita),

            'puede_cancelar' => $gestionCitas->puedeCancelar($cita),

            'puede_editar_detalle' => $gestionCitas->puedeModificar($cita),

            'servicio' => $this->servicio ? [
                'idservicio' => (int) $this->servicio->idservicio,

                'nombre' => $this->servicio->nombre,
            ] : null,

            'tipo_servicio' => $this->tipoServicio ? [
                'idtiposervicio' => (int) $this->tipoServicio->idtiposervicio,

                'nombre' => $this->tipoServicio->nombre,
            ] : null,

            'profesional' => $profesional ? [
                'idprofesionalsalud' => (int) $profesional->idprofesionalsalud,

                'nombre' => trim(
                    ($usuarioProfesional?->name ?? '')
                        .' '
                        .($usuarioProfesional?->last_name ?? '')
                ),
            ] : null,

            'sede' => $sede ? [
                'idsede' => (int) $sede->idsede,
                'nombre' => $sede->nombre,
            ] : null,

            'consultorio' => $agenda?->consultorio,
        ];
    }
}
