<?php

namespace App\Services\Citas;

use App\Models\Cita;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaCitasPacienteService
{
    private function consultaBase(User $usuario): Builder
    {
        abort_unless(
            $usuario->rol === 'paciente'
                && $usuario->estado === 'activo',
            403
        );

        $paciente = $usuario->paciente;

        abort_unless($paciente, 403);

        return Cita::query()
            ->where(
                'idpaciente',
                $paciente->idpaciente
            )
            ->with([
                'servicio',
                'tipoServicio',
                'agenda.profesional.user',
                'agenda.sede',
            ]);
    }

    public function listar(
        User $usuario,
        array $filtros
    ): LengthAwarePaginator {
        return $this->consultaBase($usuario)
            ->when(
                isset($filtros['estado']),
                fn ($query) => $query->where(
                    'estadocita',
                    $filtros['estado']
                )
            )
            ->when(
                isset($filtros['desde']),
                fn ($query) => $query->where(
                    'fechacita',
                    '>=',
                    Carbon::parse(
                        $filtros['desde'],
                        'America/Bogota'
                    )->startOfDay()->format('Y-m-d H:i:s')
                )
            )
            ->when(
                isset($filtros['hasta']),
                fn ($query) => $query->where(
                    'fechacita',
                    '<',
                    Carbon::parse(
                        $filtros['hasta'],
                        'America/Bogota'
                    )->addDay()->startOfDay()
                        ->format('Y-m-d H:i:s')
                )
            )
            ->orderByDesc('fechacita')
            ->orderByDesc('idcita')
            ->paginate(
                perPage: (int) ($filtros['per_page'] ?? 15),
                page: (int) ($filtros['page'] ?? 1)
            )
            ->appends($filtros);
    }

    public function obtener(
        User $usuario,
        int $idcita
    ): Cita {
        return $this->consultaBase($usuario)
            ->whereKey($idcita)
            ->firstOrFail();
    }
}
