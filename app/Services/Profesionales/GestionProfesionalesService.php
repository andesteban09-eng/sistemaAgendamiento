<?php

namespace App\Services\Profesionales;

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Citas\DesactivacionCitasService;
use Illuminate\Support\Facades\DB;

class GestionProfesionalesService
{
    public function __construct(
        private readonly BloqueoProfesionalesService $bloqueoProfesionales,
        private readonly DesactivacionCitasService $desactivacionCitas
    ) {}

    public function solicitarDesactivacion(
        ProfesionalSalud $profesional
    ): string {
        return $this->procesarDesactivacion(
            $profesional,
            true
        );
    }

    public function activar(
        ProfesionalSalud $profesional
    ): void {
        DB::transaction(function () use ($profesional) {

            $idprofesional =
                (int) $profesional->idprofesionalsalud;

            $profesionalActual = $this->bloqueoProfesionales
                ->bloquear([$idprofesional])
                ->get($idprofesional);

            $profesionalActual->update([
                'estadoprofesionalsalud' => ProfesionalSalud::ESTADO_ACTIVO,
            ]);
        }, 3);
    }

    public function procesarDesactivacion(
        ProfesionalSalud $profesional,
        bool $solicitudAdministrativa = false
    ): string {
        return DB::transaction(function () use (
            $profesional,
            $solicitudAdministrativa
        ) {

            $idprofesional =
                (int) $profesional->idprofesionalsalud;

            $profesionalActual = $this->bloqueoProfesionales
                ->bloquear([$idprofesional])
                ->get($idprofesional);

            if (
                $profesionalActual->estadoprofesionalsalud
                === ProfesionalSalud::ESTADO_INACTIVO
            ) {
                return ProfesionalSalud::ESTADO_INACTIVO;
            }

            if (
                ! $solicitudAdministrativa
                && $profesionalActual->estadoprofesionalsalud
                !== ProfesionalSalud::ESTADO_PENDIENTE
            ) {
                return $profesionalActual->estadoprofesionalsalud;
            }

            $consulta = Cita::query()
                ->whereHas('agenda', function ($query) use (
                    $idprofesional
                ) {
                    $query->where(
                        'idprofesionalsalud',
                        $idprofesional
                    );
                });

            $puedeDesactivarse = $this->desactivacionCitas
                ->procesar(
                    $consulta,
                    CitaCanceladaNotification::MOTIVO_PROFESIONAL
                );

            $estado = $puedeDesactivarse
                ? ProfesionalSalud::ESTADO_INACTIVO
                : ProfesionalSalud::ESTADO_PENDIENTE;

            $profesionalActual->update([
                'estadoprofesionalsalud' => $estado,
            ]);

            return $estado;
        }, 3);
    }

    public function procesarPendientes(): int
    {
        $total = 0;

        ProfesionalSalud::query()
            ->where(
                'estadoprofesionalsalud',
                ProfesionalSalud::ESTADO_PENDIENTE
            )
            ->chunkById(
                100,
                function ($profesionales) use (&$total) {

                    foreach ($profesionales as $profesional) {

                        if (
                            $this->procesarDesactivacion(
                                $profesional
                            )
                            === ProfesionalSalud::ESTADO_INACTIVO
                        ) {
                            $total++;
                        }
                    }
                },
                'idprofesionalsalud'
            );

        return $total;
    }
}
