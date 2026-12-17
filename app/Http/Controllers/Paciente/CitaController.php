<?php

namespace App\Http\Controllers\Paciente;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Paciente;
use App\Services\Citas\DisponibilidadService;
use App\Services\Citas\GestionCitasService;
use App\Services\Servicios\CatalogoServiciosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CitaController extends Controller
{
    public function index(): View
    {
        $paciente = Auth::user()->paciente;

        $citas = $paciente
            ? $paciente->citas()
                ->with([
                    'servicio',
                    'tipoServicio',
                    'agenda.profesional.user',
                    'agenda.sede',
                ])
                ->orderBy('fechacita', 'desc')
                ->get()
            : collect();

        return view(
            'Paciente.citas.index',
            compact('citas')
        );
    }

    public function create(
        CatalogoServiciosService $catalogo
    ): View {
        return view(
            'Paciente.citas.create',
            [
                'tiposServicio' => $catalogo->catalogoCompleto(),
            ]
        );
    }

    public function horarios(
        $idservicio,
        DisponibilidadService $disponibilidad
    ): JsonResponse {
        $paciente = Auth::user()->paciente;

        abort_unless($paciente, 403);

        $horarios = $disponibilidad->consultarHorarios(
            idservicio: (int) $idservicio,
            limite: now('America/Bogota'),
            idpaciente: (int) $paciente->idpaciente
        );

        return response()->json($horarios);
    }

    public function store(
        Request $request,
        GestionCitasService $gestionCitas
    ): RedirectResponse {
        $datos = $request->validate([
            'idtiposervicio' => [
                'required',
                'integer',
            ],

            'idservicio' => [
                'required',
                'integer',
            ],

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

        $paciente = Auth::user()->paciente;

        abort_unless($paciente, 403);

        try {
            $cita = $gestionCitas->agendar(
                $paciente,
                $datos
            );
        } catch (\RuntimeException $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('Paciente.citas.show', $cita)
            ->with(
                'success',
                'Tu cita fue agendada correctamente.'
            );
    }

    public function show(Cita $cita)
    {
        $paciente = Paciente::where('idusuario', Auth::id())
            ->firstOrFail();

        abort_unless(
            (string) $cita->idpaciente === (string) $paciente->idpaciente,
            403
        );

        return view('Paciente.citas.show', compact('cita'));
    }

    public function edit(
        Cita $cita,
        GestionCitasService $gestionCitas,
        DisponibilidadService $disponibilidad
    ): View|RedirectResponse {
        $paciente = Auth::user()->paciente;

        if (
            ! $paciente ||
            (string) $cita->idpaciente !==
            (string) $paciente->idpaciente
        ) {
            abort(403);
        }

        if ($cita->estadocita !== Cita::ESTADO_PENDIENTE) {
            return redirect()
                ->route('Paciente.citas.show', $cita)
                ->with(
                    'error',
                    'Esta cita no puede ser modificada.'
                );
        }

        if (! $gestionCitas->tienePlazoParaModificar($cita)) {
            return redirect()
                ->route('Paciente.citas.show', $cita)
                ->with(
                    'error',
                    'Solo puedes modificar tu cita hasta 24 horas antes de su inicio.'
                );
        }

        $cita->load([
            'servicio',
            'tipoServicio',
            'agenda',
        ]);

        $puedeReprogramar =
            (int) $cita->numreprogramaciones < 3;

        $horarios = $puedeReprogramar
            ? $disponibilidad->consultarHorariosReprogramacion($cita)
            : collect();

        return view(
            'Paciente.citas.edit',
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

        $paciente = Auth::user()->paciente;

        abort_unless($paciente, 403);

        abort_unless(
            (int) $cita->idpaciente
                === (int) $paciente->idpaciente,
            403
        );

        try {
            $gestionCitas->actualizar(
                $cita,
                $datos,
                (int) $paciente->idpaciente
            );
        } catch (\RuntimeException $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('Paciente.citas.show', $cita)
            ->with(
                'success',
                'Tu cita fue actualizada correctamente.'
            );
    }

    public function cancelar(
        Cita $cita,
        GestionCitasService $gestionCitas
    ): RedirectResponse {
        $paciente = Auth::user()->paciente;

        if (
            ! $paciente ||
            (string) $cita->idpaciente !== (string) $paciente->idpaciente
        ) {
            abort(403);
        }

        try {
            $gestionCitas->cancelar($cita, (int) $paciente->idpaciente);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            'La cita fue cancelada correctamente.'
        );
    }
}
