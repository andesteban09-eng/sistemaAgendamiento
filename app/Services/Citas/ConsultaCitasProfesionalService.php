<?php

namespace App\Services\Citas;

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaCitasProfesionalService
{
    public function consultaBase(
        ProfesionalSalud $profesional
    ): Builder {
        return Cita::query()
            ->whereHas('agenda', function (Builder $query) use (
                $profesional
            ) {
                $query->where(
                    'idprofesionalsalud',
                    $profesional->idprofesionalsalud
                );
            });
    }

    public function relaciones(): array
    {
        return [
            'servicio',
            'paciente.user',
            'agenda.sede',
        ];
    }

    public function consultar(
        User $usuario,
        CarbonInterface $desde,
        CarbonInterface $hasta
    ): array {
        abort_unless(
            $usuario->rol === 'profesional'
                && $usuario->estado === 'activo',
            403
        );

        $profesional = $usuario->profesional;

        $citas = collect();

        if ($profesional) {
            $inicio = $desde->copy()
                ->startOfDay()
                ->format('Y-m-d H:i:s');

            $fin = $hasta->copy()
                ->addDay()
                ->startOfDay()
                ->format('Y-m-d H:i:s');

            $citas = $this->consultaBase($profesional)
                ->where('fechacita', '>=', $inicio)
                ->where('fechacita', '<', $fin)
                ->with($this->relaciones())
                ->orderBy('fechacita')
                ->orderBy('idcita')
                ->get();
        }

        return [
            'perfilActivo' => $profesional?->estaHabilitado() ?? false,

            'puedeAtender' => $profesional?->puedeFinalizarAtenciones() ?? false,

            'estadoOperativo' => $profesional?->estadoprofesionalsalud,

            'citas' => $citas,
        ];
    }

    public function listar(
        User $usuario,
        array $filtros = []
    ): LengthAwarePaginator {
        abort_unless(
            $usuario->rol === 'profesional'
                && $usuario->estado === 'activo',
            403
        );

        $profesional = $usuario->profesional;

        abort_unless($profesional, 403);

        $consulta = $this->consultaBase($profesional)
            ->with($this->relaciones());

        if (! empty($filtros['estado'])) {
            $consulta->where(
                'estadocita',
                $filtros['estado']
            );
        }

        if (! empty($filtros['desde'])) {
            $desde = Carbon::parse(
                $filtros['desde'],
                'America/Bogota'
            )->startOfDay();

            $consulta->where(
                'fechacita',
                '>=',
                $desde->format('Y-m-d H:i:s')
            );
        }

        if (! empty($filtros['hasta'])) {
            $hasta = Carbon::parse(
                $filtros['hasta'],
                'America/Bogota'
            )->addDay()->startOfDay();

            $consulta->where(
                'fechacita',
                '<',
                $hasta->format('Y-m-d H:i:s')
            );
        }

        return $consulta
            ->orderByDesc('fechacita')
            ->orderByDesc('idcita')
            ->paginate(
                $filtros['per_page'] ?? 15,
                ['*'],
                'page',
                $filtros['page'] ?? 1
            );
    }

    public function obtener(
        User $usuario,
        int $idcita
    ): Cita {
        abort_unless(
            $usuario->rol === 'profesional'
                && $usuario->estado === 'activo',
            403
        );

        $profesional = $usuario->profesional;

        abort_unless($profesional, 403);

        return $this->consultaBase($profesional)
            ->with($this->relaciones())
            ->whereKey($idcita)
            ->firstOrFail();
    }
}
