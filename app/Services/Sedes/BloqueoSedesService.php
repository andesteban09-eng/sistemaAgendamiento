<?php

namespace App\Services\Sedes;

use App\Models\Sede;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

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
                throw new RuntimeException(
                    'La sede seleccionada ya no existe.'
                );
            }

            $sedes->put($idsede, $sede);
        }

        return $sedes;
    }

    public function verificarActiva(Sede $sede): void
    {
        if ($sede->estadosede !== Sede::ESTADO_ACTIVO) {
            throw new RuntimeException(
                'La sede seleccionada no está disponible para nuevas reservas.'
            );
        }
    }
}
