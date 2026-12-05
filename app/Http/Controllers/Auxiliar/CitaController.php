<?php

namespace App\Http\Controllers\Auxiliar;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use App\Services\Citas\InasistenciaCitasService;
use Illuminate\Validation\Rule;

class CitaController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'documento' => ['nullable', 'string', 'max:100'],
          'estado' => [
    'nullable',
    Rule::in([
        Cita::ESTADO_PENDIENTE,
        Cita::ESTADO_CONFIRMADA,
        Cita::ESTADO_REALIZADA,
        Cita::ESTADO_CANCELADA,
        Cita::ESTADO_NO_ASISTIO,
    ]),
],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $documento = trim($filtros['documento'] ?? '');

        $citas = Cita::with([
            'paciente.user',
            'servicio',
            'tipoServicio',
            'agenda.profesional.user',
            'agenda.sede',
        ])
            ->when(
                $documento !== '',
                fn($query) => $query->whereHas(
                    'paciente',
                    fn($paciente) => $paciente->where('numdoc', $documento)
                )
            )
            ->when(
                $request->filled('estado'),
                fn($query) => $query->where('estadocita', $request->estado)
            )
            ->when(
                $request->filled('fecha'),
                fn($query) => $query->whereDate('fechacita', $request->fecha)
            )
            ->orderBy('fechacita')
            ->orderBy('idcita')
            ->paginate(15)
            ->withQueryString();

        return view('auxiliar.citas.index', compact('citas'));
    }

    public function confirmar(
        Cita $cita,
        InasistenciaCitasService $inasistencias
    ): RedirectResponse {
        try {
            $confirmada = DB::transaction(
                function () use ($cita, $inasistencias) {
                    $citaActual = Cita::query()
                        ->where('idcita', $cita->idcita)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        $citaActual->estadocita
                        !== Cita::ESTADO_PENDIENTE
                    ) {
                        throw new \RuntimeException(
                            'Solo se puede confirmar la llegada de una cita pendiente.'
                        );
                    }

                    if ($inasistencias->haVencido($citaActual)) {
                        $citaActual->update([
                            'estadocita' => Cita::ESTADO_NO_ASISTIO,
                        ]);

                        return false;
                    }

                    $citaActual->update([
                        'estadocita' => Cita::ESTADO_CONFIRMADA,
                    ]);

                    return true;
                }
            );

            if (! $confirmada) {
                return back()->with(
                    'error',
                    'El plazo para confirmar la llegada ha vencido. '
                        . 'La cita fue registrada como inasistencia.'
                );
            }

            return redirect()
                ->route('auxiliar.citas.index')
                ->with(
                    'success',
                    'La llegada del paciente fue confirmada correctamente.'
                );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
