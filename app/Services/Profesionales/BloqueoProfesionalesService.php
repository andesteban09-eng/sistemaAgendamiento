<?php

namespace App\Services\Profesionales;

use App\Exceptions\AgendamientoException;
use App\Models\ProfesionalSalud;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class BloqueoProfesionalesService
{
    public function bloquear(array $identificadores): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'El bloqueo de profesionales requiere una transacción activa.'
            );
        }

        $identificadores = collect($identificadores)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $profesionales = collect();

        foreach ($identificadores as $idprofesional) {
            $profesional = ProfesionalSalud::query()
                ->whereKey($idprofesional)
                ->lockForUpdate()
                ->first();

            if (! $profesional) {
                throw new AgendamientoException(
                    'El profesional seleccionado ya no existe.',
                    'PROFESSIONAL_NOT_FOUND'
                );
            }

            $profesionales->put(
                $idprofesional,
                $profesional
            );
        }

        return $profesionales;
    }

    public function verificarActivo(
        ProfesionalSalud $profesional
    ): void {
        if (
            $profesional->estadoprofesionalsalud
            !== ProfesionalSalud::ESTADO_ACTIVO
            || $profesional->user?->estado !== 'activo'
        ) {
            throw new AgendamientoException(
                'El profesional no está habilitado para recibir nuevas reservas.',
                'PROFESSIONAL_UNAVAILABLE'
            );
        }
    }
}
