<?php

namespace App\Services\Citas;

use App\Models\Cita;
use App\Services\Notificaciones\NotificacionesCitasService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class InasistenciaCitasService
{
    public function __construct(
        private readonly NotificacionesCitasService $notificaciones
    ) {}

    public function haVencido(
        Cita $cita,
        ?CarbonInterface $ahora = null
    ): bool {
        return ($ahora ?? now('America/Bogota'))->gte(
            $cita->fechaHoraInicio()
        );
    }

    public function registrar(Cita $cita): bool
    {
        return DB::transaction(function () use ($cita) {
            $citaActual = Cita::query()
                ->where('idcita', $cita->idcita)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->registrarBloqueada(
                $citaActual
            );
        }, 3);
    }

    /**
     * Registra la inasistencia de una cita previamente
     * bloqueada mediante lockForUpdate por el llamador.
     */
    public function registrarBloqueada(
        Cita $cita,
        ?CarbonInterface $ahora = null
    ): bool {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'El registro de inasistencia requiere '
                    .'una transacción activa.'
            );
        }

        if ($cita->estadocita !== Cita::ESTADO_PENDIENTE) {
            return false;
        }

        if (! $this->haVencido($cita, $ahora)) {
            return false;
        }

        if (! $cita->update([
            'estadocita' => Cita::ESTADO_NO_ASISTIO,
        ])) {
            throw new RuntimeException(
                'No fue posible registrar la inasistencia.'
            );
        }

        $this->notificaciones->notificarCambioEstado(
            $cita
        );

        return true;
    }

    public function procesarVencidas(): int
    {
        $total = 0;

        Cita::query()
            ->where('estadocita', Cita::ESTADO_PENDIENTE)
            ->where(
                'fechacita',
                '<=',
                now('America/Bogota')
            )
            ->chunkById(100, function ($citas) use (&$total) {
                foreach ($citas as $cita) {
                    if ($this->registrar($cita)) {
                        $total++;
                    }
                }
            }, 'idcita');

        return $total;
    }
}
