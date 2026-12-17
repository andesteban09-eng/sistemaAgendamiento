<?php

namespace App\Services\Dashboards;

use App\Models\Cita;
use App\Models\User;
use App\Services\Citas\ConsultaCitasProfesionalService;
use App\Services\Citas\GestionAtencionesService;

class ProfesionalDashboardService
{
    public function __construct(
        private readonly ConsultaCitasProfesionalService $consultaCitas,
        private readonly GestionAtencionesService $gestionAtenciones
    ) {}

    public function consultar(
        User $usuario,
        bool $incluirCalendario = false
    ): array {
        abort_unless(
            $usuario->rol === 'profesional'
                && $usuario->estado === 'activo',
            403
        );

        $profesional = $usuario->profesional;

        $perfilActivo =
            $profesional?->estaHabilitado() ?? false;

        $puedeAtender =
            $profesional?->puedeFinalizarAtenciones() ?? false;

        $estadoOperativo =
            $profesional?->estadoprofesionalsalud;

        $citasRaw = collect();
        $citasJornada = collect();
        $citasPorAtender = collect();
        $proximaCita = null;

        if ($profesional) {
            $ahora = now('America/Bogota');

            $inicioJornada = $ahora->copy()
                ->startOfDay()
                ->format('Y-m-d H:i:s');

            $finJornada = $ahora->copy()
                ->addDay()
                ->startOfDay()
                ->format('Y-m-d H:i:s');

            $consulta = $this->consultaCitas
                ->consultaBase($profesional);

            $relaciones = $this->consultaCitas
                ->relaciones();

            // Citas correspondientes a la jornada actual.

            $citasJornada = (clone $consulta)
                ->where('fechacita', '>=', $inicioJornada)
                ->where('fechacita', '<', $finJornada)
                ->with($relaciones)
                ->orderBy('fechacita')
                ->orderBy('idcita')
                ->get();

            // Próxima cita programada.

            $proximaCita = (clone $consulta)
                ->where(
                    'fechacita',
                    '>=',
                    $ahora->format('Y-m-d H:i:s')
                )
                ->whereIn('estadocita', [
                    Cita::ESTADO_PENDIENTE,
                    Cita::ESTADO_CONFIRMADA,
                ])
                ->with($relaciones)
                ->orderBy('fechacita')
                ->orderBy('idcita')
                ->first();

            // Pacientes confirmados durante la jornada.

            $citasPorAtender = $citasJornada
                ->where(
                    'estadocita',
                    Cita::ESTADO_CONFIRMADA
                )
                ->values();

            // FullCalendar solamente cuando la web lo requiere.

            if ($incluirCalendario) {
                $citasRaw = (clone $consulta)
                    ->with($relaciones)
                    ->orderBy('fechacita')
                    ->orderBy('idcita')
                    ->get();
            }
        }

        return [
            'perfilActivo' => $perfilActivo,

            'puedeAtender' => $puedeAtender,

            'estadoOperativo' => $estadoOperativo,

            'citasHoy' => $citasJornada->count(),

            'citasPendientes' => $citasJornada
                ->where(
                    'estadocita',
                    Cita::ESTADO_PENDIENTE
                )
                ->count(),

            'citasConfirmadas' => $citasJornada
                ->where(
                    'estadocita',
                    Cita::ESTADO_CONFIRMADA
                )
                ->count(),

            'citasRealizadas' => $citasJornada
                ->whereIn('estadocita', [
                    Cita::ESTADO_REALIZADA,
                    'Atendida',
                ])
                ->count(),

            'citasCanceladas' => $citasJornada
                ->where(
                    'estadocita',
                    Cita::ESTADO_CANCELADA
                )
                ->count(),

            'citasNoAsistio' => $citasJornada
                ->where(
                    'estadocita',
                    Cita::ESTADO_NO_ASISTIO
                )
                ->count(),

            'proximaCita' => $proximaCita,

            'citasPorAtender' => $citasPorAtender,

            'citasRaw' => $citasRaw,
        ];
    }

    public function puedeRealizar(
        Cita $cita,
        bool $puedeAtender
    ): bool {
        return $this->gestionAtenciones->puedeRealizar(
            $cita,
            $puedeAtender
        );
    }
}
