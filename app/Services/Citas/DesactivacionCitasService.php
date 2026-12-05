<?php

namespace App\Services\Citas;

use App\Jobs\EnviarNotificacionCitaCancelada;
use App\Models\Cita;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class DesactivacionCitasService
{
    public function procesar(Builder $consulta): bool
    {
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

            if ($inicio->lte($ahora)) {
                if (!$cita->update([
                    'estadocita' => Cita::ESTADO_NO_ASISTIO,
                ])) {
                    throw new RuntimeException(
                        'No fue posible registrar la inasistencia.'
                    );
                }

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
            $this->verificarInfraestructuraCola();
        }

        foreach ($citasCancelables as $cita) {
            if (!$cita->update([
                'estadocita' => Cita::ESTADO_CANCELADA,
            ])) {
                throw new RuntimeException(
                    'No fue posible cancelar la cita.'
                );
            }

            $this->encolarNotificacion($cita);
        }

        return true;
    }

    private function verificarInfraestructuraCola(): void
    {
        $conexionPredeterminada = DB::getDefaultConnection();

        $conexionCola = config(
            'queue.connections.database.connection'
        ) ?: $conexionPredeterminada;

        if (
            config('queue.connections.database.driver')
            !== 'database'
            || $conexionCola !== $conexionPredeterminada
        ) {
            throw new LogicException(
                'La cola de notificaciones debe utilizar '
                    . 'la misma conexión de base de datos '
                    . 'que la transacción de cancelación.'
            );
        }
    }

    private function encolarNotificacion(Cita $cita): void
    {
        $job = new EnviarNotificacionCitaCancelada(
            (int) $cita->idcita
        );

        $job->onConnection('database')
            ->onQueue('notificaciones')
            ->beforeCommit();

        Bus::dispatch($job);
    }
}
