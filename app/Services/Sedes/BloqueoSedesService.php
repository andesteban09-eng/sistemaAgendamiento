<?php

namespace App\Services\Sedes;

use App\Exceptions\AgendamientoException;
use App\Models\Sede;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class BloqueoSedesService
{
    public function bloquear(array $idsedes): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'El bloqueo de sedes requiere una transacción activa.'
            );
        }

        $identificadores = collect($idsedes)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $sedes = collect();

        foreach ($identificadores as $idsede) {
            $sede = Sede::query()
                ->where('idsede', $idsede)
                ->lockForUpdate()
                ->first();

            if (! $sede) {
                throw new AgendamientoException(
                    'La sede seleccionada ya no existe.',
                    'SEDE_NOT_FOUND'
                );
            }

            $sedes->put($idsede, $sede);
        }

        return $sedes;
    }

    public function verificarActiva(Sede $sede): void
    {
        if ($sede->estadosede !== Sede::ESTADO_ACTIVO) {
            throw new AgendamientoException(
                'La sede seleccionada no está disponible para nuevas reservas.',
                'SEDE_UNAVAILABLE'
            );
        }
    }
}
