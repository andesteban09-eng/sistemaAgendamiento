<?php

namespace App\Services\Citas;

use App\Jobs\EnviarNotificacionCitaAgendada;
use App\Jobs\EnviarNotificacionCitaReprogramada;
use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Paciente;
use App\Services\Sedes\BloqueoSedesService;
use App\Services\Profesionales\BloqueoProfesionalesService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class GestionCitasService
{
    public function __construct(
        private readonly DisponibilidadService $disponibilidad,
        private readonly BloqueoSedesService $bloqueoSedes,
        private readonly BloqueoProfesionalesService $bloqueoProfesionales
    ) {}

    public function agendar(
        Paciente $paciente,
        array $datos
    ): Cita {
        return DB::transaction(function () use (
            $paciente,
            $datos
        ) {
            $servicio = $this->disponibilidad
                ->obtenerServicioActivo(
                    (int) $datos['idservicio']
                );

            if (!$servicio) {
                throw new RuntimeException(
                    'El servicio seleccionado no está disponible.'
                );
            }

            if (
                (int) $servicio->idtiposervicio
                !== (int) $datos['idtiposervicio']
            ) {
                throw new RuntimeException(
                    'El servicio no pertenece al tipo de servicio seleccionado.'
                );
            }

            $referencia = $this->obtenerAgenda(
                (int) $datos['idhorariodispo']
            );

            $idsede = (int) $referencia->idsede;

            $idprofesional =
                (int) $referencia->idprofesionalsalud;

            // Bloquear sede.

            $sedes = $this->bloqueoSedes->bloquear([
                $idsede,
            ]);

            $this->bloqueoSedes->verificarActiva(
                $sedes->get($idsede)
            );

            // Bloquear profesional.

            $profesionales = $this->bloqueoProfesionales
                ->bloquear([$idprofesional]);

            $this->bloqueoProfesionales->verificarActivo(
                $profesionales->get($idprofesional)
            );

            // Bloquear horario.

            $agenda = $this->disponibilidad
                ->bloquearHorarioDisponible(
                    idhorariodispo: (int) $datos['idhorariodispo'],
                    idsede: $idsede,
                    idservicio: (int) $servicio->idservicio,
                    limite: now('America/Bogota')
                );

            $this->verificarReferenciaAgenda(
                $referencia,
                $agenda
            );

            $fechacita = $this->disponibilidad
                ->obtenerFechaHora($agenda);

            if ($fechacita->lte(now('America/Bogota'))) {
                throw new RuntimeException(
                    'El horario seleccionado ya ha vencido.'
                );
            }

            $this->verificarInfraestructuraCola();

            $cita = Cita::create([
                'idpaciente' => $paciente->idpaciente,
                'idtiposervicio' => $servicio->idtiposervicio,
                'idhorariodispo' => $agenda->idhorariodispo,
                'idservicio' => $servicio->idservicio,
                'fechacita' => $fechacita,
                'detalle' => $this->normalizarDetalle(
                    $datos['detalle'] ?? null
                ),
                'estadocita' => Cita::ESTADO_PENDIENTE,
                'numreprogramaciones' => 0,
            ]);

            $this->encolarNotificacionesAgendamiento($cita);

            return $cita;
        }, 3);
    }

    public function actualizar(
        Cita $cita,
        array $datos,
        ?int $idpaciente = null
    ): void {
        DB::transaction(function () use (
            $cita,
            $datos,
            $idpaciente
        ) {
            // Obtener referencias iniciales.

            $referenciaCita = Cita::query()
                ->whereKey($cita->getKey())
                ->firstOrFail();

            $this->verificarPropietario(
                $referenciaCita,
                $idpaciente
            );

            $agendaOriginal = $this->obtenerAgenda(
                (int) $referenciaCita->idhorariodispo
            );

            $nuevoIdHorario =
                (int) $datos['idhorariodispo'];

            $reprogramar =
                $nuevoIdHorario
                !== (int) $agendaOriginal->idhorariodispo;

            $agendaDestino = $reprogramar
                ? $this->obtenerAgenda($nuevoIdHorario)
                : $agendaOriginal;

            // Bloquear sedes en orden ascendente.

            $sedes = $this->bloqueoSedes->bloquear([
                (int) $agendaOriginal->idsede,
                (int) $agendaDestino->idsede,
            ]);

            // Bloquear profesionales en orden ascendente.

            $profesionales = $this->bloqueoProfesionales
                ->bloquear([
                    (int) $agendaOriginal->idprofesionalsalud,
                    (int) $agendaDestino->idprofesionalsalud,
                ]);

            // Bloquear la cita.

            $citaActual = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->verificarPropietario(
                $citaActual,
                $idpaciente
            );

            // Detectar una reprogramación concurrente.

            if (
                (int) $citaActual->idhorariodispo
                !== (int) $agendaOriginal->idhorariodispo
            ) {
                throw new RuntimeException(
                    'La cita fue modificada simultáneamente. '
                        . 'Actualiza la página e inténtalo nuevamente.'
                );
            }

            if (
                $citaActual->estadocita
                !== Cita::ESTADO_PENDIENTE
            ) {
                throw new RuntimeException(
                    'Esta cita ya no puede ser modificada.'
                );
            }

            if (!$this->tienePlazoParaModificar($citaActual)) {
                throw new RuntimeException(
                    'Solo se puede modificar una cita hasta '
                        . '24 horas antes de su inicio.'
                );
            }

            $detalle = $this->normalizarDetalle(
                $datos['detalle'] ?? null
            );

            // Modificar únicamente las observaciones.

            if (!$reprogramar) {
                $citaActual->update([
                    'detalle' => $detalle,
                ]);

                return;
            }

            // Verificar límite de reprogramaciones.

            if ((int) $citaActual->numreprogramaciones >= 3) {
                throw new RuntimeException(
                    'La cita alcanzó el máximo de 3 reprogramaciones.'
                );
            }

            // Verificar servicio original.

            $servicio = $this->disponibilidad
                ->obtenerServicioActivo(
                    (int) $citaActual->idservicio
                );

            if (!$servicio) {
                throw new RuntimeException(
                    'El servicio de la cita ya no está disponible.'
                );
            }

            // Solo el destino debe estar habilitado.

            $this->bloqueoSedes->verificarActiva(
                $sedes->get(
                    (int) $agendaDestino->idsede
                )
            );

            $this->bloqueoProfesionales->verificarActivo(
                $profesionales->get(
                    (int) $agendaDestino->idprofesionalsalud
                )
            );

            $limite = now('America/Bogota')->addHours(24);

            // Bloquear y verificar horario de destino.

            $agenda = $this->disponibilidad
                ->bloquearHorarioDisponible(
                    idhorariodispo: $nuevoIdHorario,
                    idsede: (int) $agendaDestino->idsede,
                    idservicio: (int) $servicio->idservicio,
                    limite: $limite,
                    inclusivo: true,
                    idcitaExcluir: (int) $citaActual->idcita
                );

            $this->verificarReferenciaAgenda(
                $agendaDestino,
                $agenda
            );

            $fechacita = $this->disponibilidad
                ->obtenerFechaHora($agenda);

            // Validación temporal final.

            if (
                !$this->tienePlazoParaModificar($citaActual)
                || $fechacita->lt(
                    now('America/Bogota')->addHours(24)
                )
            ) {
                throw new RuntimeException(
                    'No se cumple el plazo mínimo de 24 horas.'
                );
            }

            $this->verificarInfraestructuraCola();
            $anterior = [
                'fecha' => $citaActual->fechaHoraInicio()->format('d/m/Y'),
                'hora' => $citaActual->fechaHoraInicio()->format('g:i A'),
                'sede' => $sedes->get((int) $agendaOriginal->idsede)?->nombre ?? 'Sede no disponible',
            ];
            $idAnterior = (int) $agendaOriginal->idprofesionalsalud;
            $idNuevo = (int) $agenda->idprofesionalsalud;

            $citaActual->update([
                'idhorariodispo' => $agenda->idhorariodispo,
                'fechacita' => $fechacita,
                'detalle' => $detalle,
                'numreprogramaciones' =>
                (int) $citaActual->numreprogramaciones + 1,
            ]);

            $destinatarios = ['paciente' => null, 'profesional' => $idNuevo];
            if ($idAnterior !== $idNuevo) {
                $destinatarios['retirada'] = $idAnterior;
            }

            foreach ($destinatarios as $tipo => $idprofesional) {
                Bus::dispatch((new EnviarNotificacionCitaReprogramada(
                    (int) $citaActual->idcita,
                    (int) $agenda->idhorariodispo,
                    (int) $citaActual->numreprogramaciones,
                    $tipo,
                    $idprofesional,
                    $anterior,
                    $idAnterior !== $idNuevo
                ))->onConnection('database')->onQueue('notificaciones')->beforeCommit());
            }
        }, 3);
    }

    public function cancelar(
        Cita $cita,
        ?int $idpaciente = null
    ): void {
        DB::transaction(function () use (
            $cita,
            $idpaciente
        ) {
            $citaActual = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->verificarPropietario(
                $citaActual,
                $idpaciente
            );

            if (
                $citaActual->estadocita
                !== Cita::ESTADO_PENDIENTE
            ) {
                throw new RuntimeException(
                    'Esta cita ya no puede ser cancelada.'
                );
            }

            if (!$this->tienePlazoParaModificar($citaActual)) {
                throw new RuntimeException(
                    'Solo se puede cancelar una cita hasta '
                        . '24 horas antes de su inicio.'
                );
            }

            $citaActual->update([
                'estadocita' => Cita::ESTADO_CANCELADA,
            ]);
        }, 3);
    }

    public function tienePlazoParaModificar(
        Cita $cita
    ): bool {
        return now('America/Bogota')->lte(
            $cita->fechaHoraInicio()->subHours(24)
        );
    }

    private function verificarInfraestructuraCola(): void
    {
        $conexionPredeterminada = DB::getDefaultConnection();
        $conexionCola = config('queue.connections.database.connection')
            ?: $conexionPredeterminada;

        if (
            DB::transactionLevel() === 0
            || config('queue.connections.database.driver') !== 'database'
            || $conexionCola !== $conexionPredeterminada
        ) {
            throw new LogicException(
                'La cola de notificaciones debe utilizar la misma '
                    . 'conexión de base de datos que el agendamiento.'
            );
        }
    }

    private function encolarNotificacionesAgendamiento(Cita $cita): void
    {
        foreach ([
            EnviarNotificacionCitaAgendada::DESTINATARIO_PACIENTE,
            EnviarNotificacionCitaAgendada::DESTINATARIO_PROFESIONAL,
        ] as $destinatario) {
            $job = new EnviarNotificacionCitaAgendada(
                (int) $cita->idcita,
                (int) $cita->idhorariodispo,
                $destinatario
            );

            Bus::dispatch(
                $job->onConnection('database')
                    ->onQueue('notificaciones')
                    ->beforeCommit()
            );
        }
    }

    private function obtenerAgenda(
        int $idhorariodispo
    ): Agenda {
        $agenda = Agenda::query()
            ->whereKey($idhorariodispo)
            ->first();

        if (!$agenda) {
            throw new RuntimeException(
                'El horario seleccionado ya no está disponible.'
            );
        }

        return $agenda;
    }

    private function verificarReferenciaAgenda(
        Agenda $referencia,
        Agenda $agenda
    ): void {
        if (
            (int) $referencia->idsede
            !== (int) $agenda->idsede
            || (int) $referencia->idprofesionalsalud
            !== (int) $agenda->idprofesionalsalud
        ) {
            throw new RuntimeException(
                'El horario fue modificado simultáneamente. '
                    . 'Selecciona nuevamente la disponibilidad.'
            );
        }
    }

    private function verificarPropietario(
        Cita $cita,
        ?int $idpaciente
    ): void {
        if ($idpaciente !== null) {
            abort_unless(
                (int) $cita->idpaciente === $idpaciente,
                403
            );
        }
    }

    private function normalizarDetalle(
        ?string $detalle
    ): string {
        $detalle = trim($detalle ?? '');

        return $detalle === ''
            ? 'Sin observaciones'
            : $detalle;
    }
}
