<?php

namespace App\Http\Controllers\Auxiliar;

use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Services\Profesionales\BloqueoProfesionalesService;
use App\Services\Sedes\BloqueoSedesService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class AgendaController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => [
                'nullable',
                'string',
                'max:100',
            ],
            'fecha' => [
                'nullable',
                'date_format:Y-m-d',
            ],
        ]);

        $buscar = trim($filtros['buscar'] ?? '');

        $fecha = $filtros['fecha'] ?? null;

        $agendas = Agenda::query()
            ->with([
                'profesional.user',
                'sede',
            ])
            ->withCount('cita')
            ->when($buscar !== '', function ($query) use ($buscar) {
                $termino = '%' . mb_strtolower($buscar) . '%';

                $query->where(function ($query) use ($termino) {
                    $query->whereRaw(
                        'LOWER(consultorio) LIKE ?',
                        [$termino]
                    )
                        ->orWhereHas(
                            'profesional',
                            function ($query) use ($termino) {
                                $query->where(
                                    'numdoc',
                                    'like',
                                    $termino
                                );
                            }
                        )
                        ->orWhereHas(
                            'profesional.user',
                            function ($query) use ($termino) {
                                $query->whereRaw(
                                    "LOWER(name || ' ' || last_name) LIKE ?",
                                    [$termino]
                                );
                            }
                        )
                        ->orWhereHas(
                            'sede',
                            function ($query) use ($termino) {
                                $query->whereRaw(
                                    'LOWER(nombre) LIKE ?',
                                    [$termino]
                                );
                            }
                        );
                });
            })
            ->when(
                $fecha !== null,
                fn($query) => $query->whereDate(
                    'fecha',
                    $fecha
                )
            )
            ->orderBy('fecha')
            ->orderBy('horainicio')
            ->orderBy('idhorariodispo')
            ->paginate(15)
            ->withQueryString();

        return view(
            'auxiliar.agenda.index',
            compact('agendas', 'buscar', 'fecha')
        );
    }

    public function create(): View
    {
        $profesionales = ProfesionalSalud::query()
            ->with([
                'user',
                'perfilesServicio.servicio.tipoServicio',
                'perfilesServicio.tipoServicio',
            ])
            ->where(
                'estadoprofesionalsalud',
                ProfesionalSalud::ESTADO_ACTIVO
            )
            ->whereHas('user', function ($query) {
                $query->where('estado', 'activo');
            })
            ->whereHas('perfilesServicio', function ($query) {
                $query->where('estadoperfil', 'Activo')
                    ->whereHas('servicio', function ($query) {
                        $query->where('estadoservicio', 'Activo')
                            ->whereHas(
                                'tipoServicio',
                                function ($query) {
                                    $query->where(
                                        'estadotiposervicio',
                                        'Activo'
                                    );
                                }
                            );
                    });
            })
            ->get();

        $sedes = Sede::query()
            ->where(
                'estadosede',
                Sede::ESTADO_ACTIVO
            )
            ->orderBy('nombre')
            ->get();

        return view(
            'auxiliar.agenda.create',
            compact('profesionales', 'sedes')
        );
    }

    public function store(
        Request $request,
        BloqueoSedesService $bloqueoSedes,
        BloqueoProfesionalesService $bloqueoProfesionales
    ): RedirectResponse {
        $datos = $request->validate([
            'IDPROFESIONALSALUD' => [
                'required',
                'integer',
                'exists:PROFESIONALSALUD,IDPROFESIONALSALUD',
            ],
            'IDSEDE' => [
                'required',
                'integer',
                'exists:SEDE,IDSEDE',
            ],
            'FECHA' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . now('America/Bogota')->toDateString(),
            ],
            'HORAINICIO' => [
                'required',
                'date_format:H:i',
            ],
            'CONSULTORIO' => [
                'required',
                'string',
                'max:45',
            ],
        ]);

        try {
            DB::transaction(function () use (
                $datos,
                $bloqueoSedes,
                $bloqueoProfesionales
            ) {
                $idsede = (int) $datos['IDSEDE'];

                $idprofesional =
                    (int) $datos['IDPROFESIONALSALUD'];

                // Bloquear sede.

                $sedes = $bloqueoSedes->bloquear([
                    $idsede,
                ]);

                $sede = $sedes->get($idsede);

                if (
                    $sede->estadosede
                    !== Sede::ESTADO_ACTIVO
                ) {
                    throw ValidationException::withMessages([
                        'IDSEDE' =>
                        'La sede seleccionada no está activa.',
                    ]);
                }

                // Bloquear profesional.

                $profesionales = $bloqueoProfesionales
                    ->bloquear([$idprofesional]);

                $profesional = $profesionales
                    ->get($idprofesional);

                if (
                    !$profesional->estaHabilitado()
                    || $profesional->user?->estado !== 'activo'
                ) {
                    throw ValidationException::withMessages([
                        'IDPROFESIONALSALUD' =>
                        'El profesional no está habilitado '
                            . 'para recibir nuevas disponibilidades.',
                    ]);
                }

                // Verificar servicios asignados.

                $tieneServicio = $profesional
                    ->perfilesServicio()
                    ->where('estadoperfil', 'Activo')
                    ->whereHas('servicio', function ($query) {
                        $query->where('estadoservicio', 'Activo')
                            ->whereHas(
                                'tipoServicio',
                                function ($query) {
                                    $query->where(
                                        'estadotiposervicio',
                                        'Activo'
                                    );
                                }
                            );
                    })
                    ->exists();

                if (!$tieneServicio) {
                    throw ValidationException::withMessages([
                        'IDPROFESIONALSALUD' =>
                        'El profesional no tiene servicios '
                            . 'activos asignados.',
                    ]);
                }

                // Verificar fecha y hora.

                $inicio = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $datos['FECHA']
                        . ' '
                        . $datos['HORAINICIO']
                        . ':00',
                    'America/Bogota'
                );

                if ($inicio->lte(now('America/Bogota'))) {
                    throw ValidationException::withMessages([
                        'HORAINICIO' =>
                        'No se pueden registrar disponibilidades '
                            . 'en horarios vencidos.',
                    ]);
                }

                // Evitar duplicidades entre todas las sedes.

                $hora = $datos['HORAINICIO'];

                $minutos =
                    ((int) substr($hora, 0, 2) * 60)
                    + (int) substr($hora, 3, 2);

                $existe = Agenda::query()
                    ->where(
                        'idprofesionalsalud',
                        $idprofesional
                    )
                    ->whereDate(
                        'fecha',
                        $datos['FECHA']
                    )
                    ->whereRaw(
                        "horainicio = NUMTODSINTERVAL(?, 'MINUTE')",
                        [$minutos]
                    )
                    ->exists();

                if ($existe) {
                    throw ValidationException::withMessages([
                        'HORAINICIO' =>
                        'El profesional ya tiene una disponibilidad '
                            . 'registrada para esa fecha y hora.',
                    ]);
                }

                // Registrar disponibilidad.

                Agenda::create([
                    'idprofesionalsalud' => $idprofesional,
                    'idsede' => $idsede,
                    'fecha' => $datos['FECHA'],
                    'horainicio' => '0 ' . $hora . ':00',
                    'consultorio' => $datos['CONSULTORIO'],
                ]);
            }, 3);
        } catch (RuntimeException $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'HORAINICIO' =>
                    'No fue posible registrar la disponibilidad. '
                        . 'Inténtalo nuevamente.',
                ]);
        }

        return redirect()
            ->route('auxiliar.agenda.index')
            ->with(
                'success',
                'Disponibilidad registrada correctamente.'
            );
    }

    public function destroy(
        Agenda $agenda,
        BloqueoSedesService $bloqueoSedes,
        BloqueoProfesionalesService $bloqueoProfesionales
    ): RedirectResponse {
        try {
            DB::transaction(function () use (
                $agenda,
                $bloqueoSedes,
                $bloqueoProfesionales
            ) {
                $idsede = (int) $agenda->idsede;

                $idprofesional =
                    (int) $agenda->idprofesionalsalud;

                // Respetar el orden global de bloqueos.

                $bloqueoSedes->bloquear([
                    $idsede,
                ]);

                $bloqueoProfesionales->bloquear([
                    $idprofesional,
                ]);

                $agendaActual = Agenda::query()
                    ->whereKey($agenda->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    (int) $agendaActual->idsede !== $idsede
                    || (int) $agendaActual->idprofesionalsalud
                    !== $idprofesional
                ) {
                    throw ValidationException::withMessages([
                        'agenda' =>
                        'La disponibilidad fue modificada '
                            . 'simultáneamente.',
                    ]);
                }

                // Cualquier cita impide eliminar el horario.

                $tieneCita = Cita::query()
                    ->where(
                        'idhorariodispo',
                        $agendaActual->idhorariodispo
                    )
                    ->exists();

                if ($tieneCita) {
                    throw ValidationException::withMessages([
                        'agenda' =>
                        'No se puede eliminar esta disponibilidad '
                            . 'porque tiene citas asociadas.',
                    ]);
                }

                $agendaActual->delete();
            }, 3);
        } catch (ValidationException $e) {
            return redirect()
                ->route('auxiliar.agenda.index')
                ->with(
                    'error',
                    $e->validator->errors()->first()
                );
        } catch (RuntimeException $e) {
            report($e);

            return redirect()
                ->route('auxiliar.agenda.index')
                ->with(
                    'error',
                    'No fue posible eliminar la disponibilidad.'
                );
        }

        return redirect()
            ->route('auxiliar.agenda.index')
            ->with(
                'success',
                'Disponibilidad eliminada correctamente.'
            );
    }
}
