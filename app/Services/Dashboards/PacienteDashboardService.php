<?php

namespace App\Services\Dashboards;

use App\Models\Cita;
use App\Models\User;

class PacienteDashboardService
{
    public function consultar(User $usuario): array
    {
        $paciente = $usuario->paciente;

        $totalPendientes = 0;
        $proximaCita = null;

        if ($paciente) {
            $ahora = now('America/Bogota')
                ->format('Y-m-d H:i:s');

            $consulta = $paciente->citas()
                ->where(
                    'estadocita',
                    Cita::ESTADO_PENDIENTE
                )
                ->where('fechacita', '>', $ahora);

            $totalPendientes = (clone $consulta)
                ->count();

            $proximaCita = (clone $consulta)
                ->with([
                    'servicio',
                    'tipoServicio',
                    'agenda.profesional.user',
                    'agenda.sede',
                ])
                ->orderBy('fechacita')
                ->orderBy('idcita')
                ->first();
        }

        return [
            'paciente' => $paciente,
            'totalPendientes' => $totalPendientes,
            'proximaCita' => $proximaCita,
        ];
    }
}
