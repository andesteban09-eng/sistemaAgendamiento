<?php

namespace App\Http\Controllers\Api\V1\Paciente;

use App\Exceptions\AgendamientoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Paciente\ActualizarCitaRequest;
use App\Http\Requests\Api\V1\Paciente\AgendarCitaRequest;
use App\Http\Requests\Api\V1\Paciente\ConsultarCitasRequest;
use App\Http\Resources\Api\V1\CitaResource;
use App\Services\Citas\ConsultaCitasPacienteService;
use App\Services\Citas\GestionCitasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CitaController extends Controller
{
    public function index(
        ConsultarCitasRequest $request,
        ConsultaCitasPacienteService $consulta
    ): JsonResponse {
        $citas = $consulta->listar(
            $request->user(),
            $request->validated()
        );

        return CitaResource::collection($citas)
            ->response()
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function show(
        Request $request,
        ConsultaCitasPacienteService $consulta,
        int $idcita
    ): JsonResponse {
        $cita = $consulta->obtener(
            $request->user(),
            $idcita
        );

        return response()->json([
            'cita' => new CitaResource($cita),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function store(
        AgendarCitaRequest $request,
        GestionCitasService $gestionCitas
    ): JsonResponse {
        $paciente = $request->user()->paciente;

        abort_unless($paciente, 403);

        try {
            $cita = $gestionCitas->agendar(
                $paciente,
                $request->validated()
            );
        } catch (AgendamientoException $e) {
            return $this->conflicto($e);
        }

        $cita->load([
            'servicio',
            'tipoServicio',
            'agenda.profesional.user',
            'agenda.sede',
        ]);

        return response()->json([
            'message' => 'Tu cita fue agendada correctamente.',
            'cita' => new CitaResource($cita),
        ], 201)->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function update(
        ActualizarCitaRequest $request,
        ConsultaCitasPacienteService $consulta,
        GestionCitasService $gestionCitas,
        int $idcita
    ): JsonResponse {
        $usuario = $request->user();

        $cita = $consulta->obtener(
            $usuario,
            $idcita
        );

        try {
            $gestionCitas->actualizar(
                $cita,
                $request->validated(),
                (int) $usuario->paciente->idpaciente
            );
        } catch (AgendamientoException $e) {
            return $this->conflicto($e);
        }

        $cita = $consulta->obtener(
            $usuario,
            $idcita
        );

        return response()->json([
            'message' => 'Tu cita fue actualizada correctamente.',
            'cita' => new CitaResource($cita),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function cancelar(
        Request $request,
        ConsultaCitasPacienteService $consulta,
        GestionCitasService $gestionCitas,
        int $idcita
    ): JsonResponse {
        if ($request->all() !== []) {
            throw ValidationException::withMessages([
                'solicitud' => 'Esta operación no admite atributos adicionales.',
            ]);
        }

        $usuario = $request->user();

        $cita = $consulta->obtener(
            $usuario,
            $idcita
        );

        try {
            $gestionCitas->cancelar(
                $cita,
                (int) $usuario->paciente->idpaciente
            );
        } catch (AgendamientoException $e) {
            return $this->conflicto($e);
        }

        $cita = $consulta->obtener(
            $usuario,
            $idcita
        );

        return response()->json([
            'message' => 'Tu cita fue cancelada correctamente.',
            'cita' => new CitaResource($cita),
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    private function conflicto(
        AgendamientoException $e
    ): JsonResponse {
        return response()->json([
            'message' => $e->getMessage(),
            'code' => $e->errorCode,
        ], 409)->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
