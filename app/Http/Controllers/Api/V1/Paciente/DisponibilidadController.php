<?php

namespace App\Http\Controllers\Api\V1\Paciente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Paciente\ConsultarDisponibilidadRequest;
use App\Http\Resources\Api\V1\Paciente\HorarioDisponibleResource;
use App\Models\Cita;
use App\Services\Citas\ConsultaCitasPacienteService;
use App\Services\Citas\DisponibilidadService;
use App\Services\Citas\GestionCitasService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class DisponibilidadController extends Controller
{
    public function index(
        ConsultarDisponibilidadRequest $request,
        DisponibilidadService $disponibilidad,
        int $idservicio
    ): JsonResponse {
        abort_unless(
            $disponibilidad->obtenerServicioActivo($idservicio),
            404,
            'El servicio seleccionado no está disponible.'
        );

        $datos = $request->validated();

        $desde = Carbon::parse(
            $datos['desde'],
            'America/Bogota'
        )->startOfDay();

        $hasta = Carbon::parse(
            $datos['hasta'],
            'America/Bogota'
        )->endOfDay();

        $ahora = now('America/Bogota');

        $esFechaFutura = $desde->gt($ahora);

        $limite = $esFechaFutura
            ? $desde
            : $ahora;

        $paciente = $request->user()->paciente;

        abort_unless($paciente, 403);

        $horarios = $disponibilidad->consultarHorarios(
            idservicio: $idservicio,
            limite: $limite,
            inclusivo: $esFechaFutura,
            hasta: $hasta,
            idsede: isset($datos['idsede'])
                ? (int) $datos['idsede']
                : null,
            idpaciente: (int) $paciente->idpaciente
        );

        $fechasDisponibles = $horarios
            ->map(
                fn ($horario) => $horario->fecha->toDateString()
            )
            ->unique()
            ->values();

        return response()->json([
            'idservicio' => $idservicio,

            'desde' => $desde->toDateString(),

            'hasta' => $hasta->toDateString(),

            'zona_horaria' => 'America/Bogota',

            'fechas_disponibles' => $fechasDisponibles,

            'horarios' => HorarioDisponibleResource::collection($horarios),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function reprogramacion(
        ConsultarDisponibilidadRequest $request,
        ConsultaCitasPacienteService $consulta,
        GestionCitasService $gestionCitas,
        DisponibilidadService $disponibilidad,
        int $idcita
    ): JsonResponse {
        $cita = $consulta->obtener(
            $request->user(),
            $idcita
        );

        if (! $gestionCitas->puedeReprogramar($cita)) {
            [$mensaje, $codigo] = match (true) {
                $cita->estadocita !== Cita::ESTADO_PENDIENTE => [
                    'Esta cita ya no puede ser modificada.',
                    'INVALID_APPOINTMENT_STATE',
                ],

                ! $gestionCitas->tienePlazoParaModificar($cita) => [
                    'No se cumple el plazo mínimo de 24 horas.',
                    'APPOINTMENT_DEADLINE_EXCEEDED',
                ],

                default => [
                    'La cita alcanzó el máximo de 3 reprogramaciones.',
                    'RESCHEDULE_LIMIT_REACHED',
                ],
            };

            return response()->json([
                'message' => $mensaje,
                'code' => $codigo,
            ], 409)->header(
                'Cache-Control',
                'no-store, private'
            );
        }

        $datos = $request->validated();

        $desde = Carbon::parse(
            $datos['desde'],
            'America/Bogota'
        )->startOfDay();

        $hasta = Carbon::parse(
            $datos['hasta'],
            'America/Bogota'
        )->endOfDay();

        $limiteMinimo = now('America/Bogota')
            ->addHours(24);

        $limite = $desde->gt($limiteMinimo)
            ? $desde
            : $limiteMinimo;

        $horarios = $disponibilidad->consultarHorarios(
            idservicio: (int) $cita->idservicio,
            limite: $limite,
            inclusivo: true,
            hasta: $hasta,
            idsede: isset($datos['idsede'])
                ? (int) $datos['idsede']
                : null,
            idpaciente: (int) $cita->idpaciente,
            idcitaExcluir: (int) $cita->idcita
        );

        $horarios = $horarios->reject(
            fn ($horario) => (int) $horario->idhorariodispo
                === (int) $cita->idhorariodispo
        )->values();

        $fechasDisponibles = $horarios
            ->map(
                fn ($horario) => $horario->fecha->toDateString()
            )
            ->unique()
            ->values();

        return response()->json([
            'idcita' => (int) $cita->idcita,
            'idservicio' => (int) $cita->idservicio,
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'zona_horaria' => 'America/Bogota',
            'fechas_disponibles' => $fechasDisponibles,
            'horarios' => HorarioDisponibleResource::collection($horarios),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
