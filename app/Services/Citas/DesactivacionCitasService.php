<?php

namespace App\Services\Citas;

use App\Models\Cita;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class DesactivacionCitasService
{
    public function __construct(
        private readonly NotificacionesCitasService $notificaciones,
        private readonly InasistenciaCitasService $inasistencias
    ) {}

    public function procesar(
        Builder $consulta,
        string $motivo = CitaCanceladaNotification::MOTIVO_DISPONIBILIDAD
    ): bool {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'La desactivación requiere una transacción activa.'
            );
        }

        $citas = $consulta
            ->whereIn('estadocita', [
                Cita::ESTADO_PENDIENTE,
                Cita::ESTADO_CONFIRMADA,
            ])
            ->orderBy('idcita')
            ->lockForUpdate()
            ->get();

        $ahora = now('America/Bogota');

        $limite = $ahora->copy()->addHours(24);

        $existenBloqueantes = false;

        $citasCancelables = [];

        foreach ($citas as $cita) {
            if (
                $cita->estadocita
                === Cita::ESTADO_CONFIRMADA
            ) {
                $existenBloqueantes = true;

                continue;
            }

            $inicio = $cita->fechaHoraInicio();

            if ($this->inasistencias->registrarBloqueada(
                $cita,
                $ahora
            )) {
                continue;
            }

            if ($inicio->lt($limite)) {
                $existenBloqueantes = true;

                continue;
            }

            $citasCancelables[] = $cita;
        }

        if ($existenBloqueantes) {
            return false;
        }

        if ($citasCancelables !== []) {
            $this->notificaciones->verificarInfraestructuraCola();
        }

        foreach ($citasCancelables as $cita) {
            if (! $cita->update([
                'estadocita' => Cita::ESTADO_CANCELADA,
            ])) {
                throw new RuntimeException(
                    'No fue posible cancelar la cita.'
                );
            }

            $this->notificaciones->notificarCancelacion(
                $cita,
                $motivo
            );
        }

        return true;
    }
}
