<?php

namespace App\Services\Sedes;

use App\Models\Cita;
use App\Models\Sede;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Citas\DesactivacionCitasService;
use Illuminate\Support\Facades\DB;

class GestionSedesService
{
    public function __construct(
        private readonly BloqueoSedesService $bloqueoSedes,
        private readonly DesactivacionCitasService $desactivacionCitas
    ) {}

    public function solicitarDesactivacion(Sede $sede): string
    {
        return $this->procesarDesactivacion($sede, true);
    }

    public function activar(Sede $sede): void
    {
        DB::transaction(function () use ($sede) {
            $sedeActual = $this->bloqueoSedes
                ->bloquear([(int) $sede->idsede])
                ->get((int) $sede->idsede);

            $sedeActual->update([
                'estadosede' => Sede::ESTADO_ACTIVO,
            ]);
        }, 3);
    }

    public function procesarDesactivacion(
        Sede $sede,
        bool $solicitudAdministrativa = false
    ): string {
        return DB::transaction(function () use (
            $sede,
            $solicitudAdministrativa
        ) {
            $sedeActual = $this->bloqueoSedes
                ->bloquear([(int) $sede->idsede])
                ->get((int) $sede->idsede);

            if (
                $sedeActual->estadosede
                === Sede::ESTADO_INACTIVO
            ) {
                return Sede::ESTADO_INACTIVO;
            }

            if (
                ! $solicitudAdministrativa
                && $sedeActual->estadosede
                !== Sede::ESTADO_PENDIENTE
            ) {
                return $sedeActual->estadosede;
            }

            $consulta = Cita::query()
                ->whereHas('agenda', function ($query) use (
                    $sedeActual
                ) {
                    $query->where(
                        'idsede',
                        $sedeActual->idsede
                    );
                });

            $puedeDesactivarse = $this->desactivacionCitas
                ->procesar(
                    $consulta,
                    CitaCanceladaNotification::MOTIVO_SEDE
                );

            $estado = $puedeDesactivarse
                ? Sede::ESTADO_INACTIVO
                : Sede::ESTADO_PENDIENTE;

            $sedeActual->update([
                'estadosede' => $estado,
            ]);

            return $estado;
        }, 3);
    }

    public function procesarPendientes(): int
    {
        $total = 0;

        Sede::query()
            ->where(
                'estadosede',
                Sede::ESTADO_PENDIENTE
            )
            ->chunkById(100, function ($sedes) use (&$total) {
                foreach ($sedes as $sede) {
                    if (
                        $this->procesarDesactivacion($sede)
                        === Sede::ESTADO_INACTIVO
                    ) {
                        $total++;
                    }
                }
            }, 'idsede');

        return $total;
    }
}
