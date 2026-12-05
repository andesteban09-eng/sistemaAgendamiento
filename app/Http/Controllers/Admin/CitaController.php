<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Models\Agenda;
use App\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use App\Services\Citas\GestionCitasService;
use App\Services\Citas\DisponibilidadService;

class CitaController extends Controller
{
    public function index(Request $request): View
    {
        $datos = $request->validate([
            'estado' => [
                'nullable',
                'in:Pendiente,Confirmada,Realizada,Cancelada,NoAsistio',
            ],
            'fecha' => [
                'nullable',
                'date_format:Y-m-d',
            ],
        ]);

        $citas = Cita::query()
            ->with([
                'paciente.user',
                'servicio',
                'tipoServicio',
                'agenda.profesional.user',
                'agenda.sede',
            ])
            ->when(
                $datos['estado'] ?? null,
                fn($query, $estado) =>
                $query->where('estadocita', $estado)
            )
            ->when(
                $datos['fecha'] ?? null,
                fn($query, $fecha) =>
                $query->whereDate('fechacita', $fecha)
            )
            ->orderBy('fechacita', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('admin.citas.index', compact('citas'));
    }

    public function show(Cita $cita): View
    {
        $cita->load([
            'paciente.user',
            'servicio',
            'tipoServicio',
            'agenda.profesional.user',
            'agenda.sede',
        ]);

        return view('admin.citas.show', compact('cita'));
    }
    public function edit(
        Cita $cita,
        GestionCitasService $gestionCitas,
        DisponibilidadService $disponibilidad
    ): View|RedirectResponse {
        if ($cita->estadocita !== Cita::ESTADO_PENDIENTE) {
            return redirect()
                ->route('admin.citas.show', $cita)
                ->with(
                    'error',
                    'Esta cita no puede ser modificada.'
                );
        }

        if (! $gestionCitas->tienePlazoParaModificar($cita)) {
            return redirect()
                ->route('admin.citas.show', $cita)
                ->with(
                    'error',
                    'La cita debe estar al menos a 24 horas de su inicio.'
                );
        }

        $cita->load([
            'paciente.user',
            'servicio',
            'tipoServicio',
            'agenda.profesional.user',
            'agenda.sede',
        ]);

        $puedeReprogramar =
            (int) $cita->numreprogramaciones < 3;

        $horarios = $puedeReprogramar
            ? $disponibilidad->consultarHorariosReprogramacion($cita)
            : collect();

        return view(
            'admin.citas.edit',
            compact(
                'cita',
                'horarios',
                'puedeReprogramar'
            )
        );
    }

    public function update(
        Request $request,
        Cita $cita,
        GestionCitasService $gestionCitas
    ): RedirectResponse {
        $datos = $request->validate([
            'idhorariodispo' => [
                'required',
                'integer',
            ],
            'detalle' => [
                'nullable',
                'string',
                'max:100',
            ],
        ]);

        try {
            $gestionCitas->actualizar(
                $cita,
                $datos
            );
        } catch (\RuntimeException $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.citas.show', $cita)
            ->with(
                'success',
                'La cita fue actualizada correctamente.'
            );
    }

    public function cancelar(
        Cita $cita,
        GestionCitasService $gestionCitas
    ): RedirectResponse {
        try {
            $gestionCitas->cancelar($cita);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.citas.show', $cita)
            ->with('success', 'La cita fue cancelada correctamente.');
    }
}
