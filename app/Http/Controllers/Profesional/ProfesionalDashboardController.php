<?php

namespace App\Http\Controllers\Profesional;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Services\Citas\GestionAtencionesService;
use App\Services\Dashboards\ProfesionalDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfesionalDashboardController extends Controller
{
    public function index(): View
    {
        $usuario = Auth::user();

        $dashboard = app(ProfesionalDashboardService::class);

        $datos = $dashboard->consultar(
            $usuario,
            incluirCalendario: true
        );

        $puedeAtender = $datos['puedeAtender'];

        // Transformación exclusiva de FullCalendar.

        $transformarCita = function (Cita $cita) use (
            $dashboard,
            $puedeAtender
        ) {
            $color = match ($cita->estadocita) {
                Cita::ESTADO_PENDIENTE => '#a16207',
                Cita::ESTADO_CONFIRMADA => '#087e98',
                Cita::ESTADO_REALIZADA, 'Atendida' => '#15803d',
                Cita::ESTADO_CANCELADA => '#b91c1c',
                default => '#64748b',
            };

            $usuarioPaciente = $cita->paciente?->user;

            $pacienteNombre = trim(
                ($usuarioPaciente?->name ?? '').' '.
                    ($usuarioPaciente?->last_name ?? '')
            );

            $pacienteNombre =
                $pacienteNombre ?: 'Paciente no asignado';

            $servicioNombre =
                $cita->servicio?->nombre ?? 'Sin servicio';

            $puedeRealizar = $dashboard->puedeRealizar(
                $cita,
                $puedeAtender
            );

            $fechaHora = $cita->fechaHoraInicio();

            return [
                'id' => (string) $cita->idcita,

                'title' => "{$pacienteNombre} - {$servicioNombre}",

                'start' => $fechaHora->format('Y-m-d\TH:i:s'),

                'color' => $color,

                'paciente' => $pacienteNombre,

                'servicio' => $servicioNombre,

                'estadoCita' => $cita->estadocita,

                'observacion' => $cita->detalle,

                'fecha' => $fechaHora->format('d/m/Y'),

                'hora' => $fechaHora->format('g:i A'),

                'sede' => $cita->agenda?->sede?->nombre,

                'consultorio' => $cita->agenda?->consultorio,

                'puedeRealizar' => $puedeRealizar,

                'urlRealizar' => $puedeRealizar
                    ? route('profesional.citas.realizar', $cita)
                    : null,
            ];
        };

        $datos['citas'] = $datos['citasRaw']
            ->map($transformarCita)
            ->values();

        $datos['proximaCita'] = $datos['proximaCita']
            ? $transformarCita($datos['proximaCita'])
            : null;

        $datos['citasPorAtender'] = $datos['citasPorAtender']
            ->map($transformarCita)
            ->values();

        unset($datos['citasRaw']);

        return view(
            'profesional.dashboardProfesional',
            $datos
        );
    }

    public function realizar(
        Cita $cita,
        GestionAtencionesService $gestionAtenciones
    ): RedirectResponse {
        $realizada = $gestionAtenciones->realizar(
            Auth::user(),
            (int) $cita->idcita
        );

        if (! $realizada) {
            return redirect()
                ->route('dashboard')
                ->with(
                    'error',
                    'Solo se pueden finalizar citas confirmadas.'
                );
        }

        return redirect()
            ->route('dashboard')
            ->with(
                'success',
                'La atención fue registrada correctamente.'
            );
    }
}
