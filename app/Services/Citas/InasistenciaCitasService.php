<?php

namespace App\Services\Citas;

use App\Models\Cita;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class InasistenciaCitasService
{
    public function haVencido(Cita $cita): bool
    {
        return now('America/Bogota')->gte(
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

            if (
                $citaActual->estadocita
                !== Cita::ESTADO_PENDIENTE
            ) {
                return false;
            }

            if (! $this->haVencido($citaActual)) {
                return false;
            }

            $citaActual->update([
                'estadocita' => Cita::ESTADO_NO_ASISTIO,
            ]);

            return true;
        });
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
