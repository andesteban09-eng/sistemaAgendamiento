<?php

namespace App\Services\Citas;

use App\Models\Cita;
use App\Notifications\CitaRecordatorioNotification;
use App\Services\Notificaciones\NotificacionesCitasService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RecordatoriosCitasService
{
    public function __construct(
        private readonly NotificacionesCitasService $notificaciones
    ) {}

    public function anticipacionAplicable(
        Cita $cita,
        ?CarbonInterface $ahora = null
    ): ?int {
        if ($cita->estadocita !== Cita::ESTADO_PENDIENTE) {
            return null;
        }

        $ahora ??= now('America/Bogota');

        $inicio = $cita->fechaHoraInicio();

        if ($inicio->lte($ahora)) {
            return null;
        }

        if ($inicio->lte($ahora->copy()->addHours(2))) {
            return CitaRecordatorioNotification::ANTICIPACION_2_HORAS;
        }

        if ($inicio->lte($ahora->copy()->addHours(24))) {
            return CitaRecordatorioNotification::ANTICIPACION_24_HORAS;
        }

        return null;
    }

    public function sigueVigente(
        Cita $cita,
        int $version,
        int $anticipacion
    ): bool {
        return (int) $cita->numreprogramaciones === $version
            && $this->anticipacionAplicable($cita) === $anticipacion;
    }

    public function procesar(Cita $cita): bool
    {
        return DB::transaction(function () use ($cita) {
            $citaActual = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->first();

            if (! $citaActual) {
                return false;
            }

            $ahora = now('America/Bogota');

            $anticipacion = $this->anticipacionAplicable(
                $citaActual,
                $ahora
            );

            if ($anticipacion === null) {
                return false;
            }

            $version = (int) $citaActual->numreprogramaciones;

            $existe = $citaActual->recordatorios()
                ->where('version', $version)
                ->where('anticipacion', $anticipacion)
                ->exists();

            if ($existe) {
                return false;
            }

            $this->notificaciones->verificarInfraestructuraCola();

            $citaActual->recordatorios()->create([
                'version' => $version,
                'anticipacion' => $anticipacion,
                'procesado_en' => $ahora,
            ]);

            $this->notificaciones->notificarRecordatorio(
                $citaActual,
                $anticipacion
            );

            return true;
        }, 3);
    }

    public function procesarProximas(): int
    {
        $total = 0;

        $ahora = now('America/Bogota');

        Cita::query()
            ->where('estadocita', Cita::ESTADO_PENDIENTE)
            ->where('fechacita', '>', $ahora)
            ->where(
                'fechacita',
                '<=',
                $ahora->copy()->addHours(24)
            )
            ->chunkById(100, function ($citas) use (&$total) {
                foreach ($citas as $cita) {
                    if ($this->procesar($cita)) {
                        $total++;
                    }
                }
            }, 'idcita');

        return $total;
    }
}
