<?php

namespace App\Services\Pacientes;

use App\Exceptions\AgendamientoException;
use App\Models\Paciente;
use Illuminate\Support\Facades\DB;
use LogicException;

class BloqueoPacientesService
{
    public function bloquear(int $idpaciente): Paciente
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'El bloqueo de pacientes requiere una transacción activa.'
            );
        }

        $paciente = Paciente::query()
            ->whereKey($idpaciente)
            ->lockForUpdate()
            ->first();

        if (! $paciente) {
            throw new AgendamientoException(
                'El paciente seleccionado ya no existe.',
                'PATIENT_NOT_FOUND'
            );
        }

        return $paciente;
    }
}
