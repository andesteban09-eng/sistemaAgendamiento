<?php

namespace App\Services\Citas;

use App\Exceptions\AgendamientoException;
use App\Jobs\EnviarNotificacionCitaAgendada;
use App\Jobs\EnviarNotificacionCitaReprogramada;
use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Notificaciones\NotificacionesCitasService;
use App\Services\Pacientes\BloqueoPacientesService;
use App\Services\Profesionales\BloqueoProfesionalesService;
use App\Services\Sedes\BloqueoSedesService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class GestionCitasService
{
    public function __construct(
        private readonly DisponibilidadService $disponibilidad,
        private readonly BloqueoSedesService $bloqueoSedes,
        private readonly BloqueoProfesionalesService $bloqueoProfesionales,
        private readonly BloqueoPacientesService $bloqueoPacientes,
        private readonly NotificacionesCitasService $notificaciones
    ) {}

    public function agendar(
        Paciente $paciente,
        array $datos
    ): Cita {
        return DB::transaction(
            function () use (
                $paciente,
                $datos
            ) {
                // Bloquear paciente.

                $this->bloqueoPacientes->bloquear(
                    (int) $paciente->idpaciente
                );

                // Continuar con la implementación existente.

                $servicio = $this->disponibilidad
                    ->obtenerServicioActivo(
                        (int) $datos['idservicio']
                    );

                if (! $servicio) {
                    throw new AgendamientoException(
                        'El servicio seleccionado no está disponible.',
                        'SERVICE_UNAVAILABLE'
                    );
                }

                if (
                    (int) $servicio->idtiposervicio
                    !== (int) $datos['idtiposervicio']
                ) {
                    throw new AgendamientoException(
                        'El servicio no pertenece al tipo de servicio seleccionado.',
                        'SERVICE_TYPE_MISMATCH'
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
                    throw new AgendamientoException(
                        'El horario seleccionado ya ha vencido.',
                        'SCHEDULE_EXPIRED'
                    );
                }

                $this->disponibilidad->verificarDisponibilidadPaciente(
                    (int) $paciente->idpaciente,
                    $fechacita
                );

                $this->notificaciones->verificarInfraestructuraCola();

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

                $this->registrarNotificacionesAgendamiento($cita);

                return $cita;
            }
        );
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
            // Bloquear paciente.

            $this->bloqueoPacientes->bloquear(
                (int) $referenciaCita->idpaciente
            );

            $agendaOriginal = $this->obtenerAgenda(
                (int) $referenciaCita->idhorariodispo
            );

            $nuevoIdHorario = (int) (
                $datos['idhorariodispo']
                ?? $referenciaCita->idhorariodispo
            );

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
                throw new AgendamientoException(
                    'La cita fue modificada simultáneamente. '
                        .'Actualiza la información e inténtalo nuevamente.',
                    'APPOINTMENT_CHANGED'
                );
            }

            if (
                $citaActual->estadocita
                !== Cita::ESTADO_PENDIENTE
            ) {
                throw new AgendamientoException(
                    'Esta cita ya no puede ser modificada.',
                    'INVALID_APPOINTMENT_STATE'
                );
            }

            if (! $this->tienePlazoParaModificar($citaActual)) {
                throw new AgendamientoException(
                    'Solo se puede modificar una cita hasta '
                        .'24 horas antes de su inicio.',
                    'APPOINTMENT_DEADLINE_EXCEEDED'
                );
            }

            $detalle = array_key_exists('detalle', $datos)
                ? $this->normalizarDetalle($datos['detalle'])
                : $citaActual->detalle;
            // Modificar únicamente las observaciones.

            if (! $reprogramar) {
                $citaActual->update([
                    'detalle' => $detalle,
                ]);

                return;
            }

            // Verificar límite de reprogramaciones.

            if (
                (int) $citaActual->numreprogramaciones
                >= self::MAX_REPROGRAMACIONES
            ) {
                throw new AgendamientoException(
                    'La cita alcanzó el máximo de 3 reprogramaciones.',
                    'RESCHEDULE_LIMIT_REACHED'
                );
            }

            // Verificar servicio original.

            $servicio = $this->disponibilidad
                ->obtenerServicioActivo(
                    (int) $citaActual->idservicio
                );

            if (! $servicio) {
                throw new AgendamientoException(
                    'El servicio de la cita ya no está disponible.',
                    'SERVICE_UNAVAILABLE'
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
                ! $this->tienePlazoParaModificar($citaActual)
                || $fechacita->lt(
                    now('America/Bogota')->addHours(24)
                )
            ) {
                throw new AgendamientoException(
                    'No se cumple el plazo mínimo de 24 horas.',
                    'APPOINTMENT_DEADLINE_EXCEEDED'
                );
            }
            $this->disponibilidad->verificarDisponibilidadPaciente(
                (int) $citaActual->idpaciente,
                $fechacita,
                (int) $citaActual->idcita
            );

            $this->notificaciones->verificarInfraestructuraCola();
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
                'numreprogramaciones' => (int) $citaActual->numreprogramaciones + 1,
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
            $this->registrarNotificacionesReprogramacion(
                cita: $citaActual,
                anterior: $anterior,
                idAnterior: $idAnterior,
                idNuevo: $idNuevo
            );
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
                throw new AgendamientoException(
                    'Esta cita ya no puede ser cancelada.',
                    'INVALID_APPOINTMENT_STATE'
                );
            }

            if (! $this->tienePlazoParaModificar($citaActual)) {
                throw new AgendamientoException(
                    'Solo se puede cancelar una cita hasta '
                        .'24 horas antes de su inicio.',
                    'APPOINTMENT_DEADLINE_EXCEEDED'
                );
            }

            $this->notificaciones->verificarInfraestructuraCola();

            $citaActual->update([
                'estadocita' => Cita::ESTADO_CANCELADA,
            ]);

            $this->notificaciones->notificarCancelacion(
                $citaActual,
                CitaCanceladaNotification::MOTIVO_PACIENTE
            );
        }, 3);
    }

    public function tienePlazoParaModificar(
        Cita $cita
    ): bool {
        return now('America/Bogota')->lte(
            $cita->fechaHoraInicio()->subHours(24)
        );
    }

    public const MAX_REPROGRAMACIONES = 3;

    public function puedeModificar(Cita $cita): bool
    {
        return $cita->estadocita === Cita::ESTADO_PENDIENTE
            && $this->tienePlazoParaModificar($cita);
    }

    public function puedeCancelar(Cita $cita): bool
    {
        return $this->puedeModificar($cita);
    }

    public function puedeReprogramar(Cita $cita): bool
    {
        return $this->puedeModificar($cita)
            && (int) $cita->numreprogramaciones
            < self::MAX_REPROGRAMACIONES;
    }

    public function reprogramacionesRestantes(Cita $cita): int
    {
        return max(
            0,
            self::MAX_REPROGRAMACIONES
                - (int) $cita->numreprogramaciones
        );
    }

    private function encolarNotificacionesAgendamiento(Cita $cita): void
    {
        foreach (
            [
                EnviarNotificacionCitaAgendada::DESTINATARIO_PACIENTE,
                EnviarNotificacionCitaAgendada::DESTINATARIO_PROFESIONAL,
            ] as $destinatario
        ) {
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

    private function registrarNotificacionesReprogramacion(
        Cita $cita,
        array $anterior,
        int $idAnterior,
        int $idNuevo
    ): void {
        $cita->load([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
            'servicio',
        ]);

        $cambioProfesional = $idAnterior !== $idNuevo;

        $destinatarios = [
            'paciente' => $this->notificaciones
                ->destinatario($cita, 'paciente'),

            'profesional' => $this->notificaciones
                ->destinatario($cita, 'profesional'),
        ];

        if ($cambioProfesional) {
            $destinatarios['retirada'] = ProfesionalSalud::query()
                ->with('user')
                ->find($idAnterior)?->user;
        }

        foreach ($destinatarios as $tipo => $usuario) {
            $rol = $tipo === 'paciente'
                ? 'paciente'
                : 'profesional';

            if (! $this->notificaciones
                ->destinatarioHabilitado($usuario, $rol)) {
                continue;
            }

            $usuario->notify(
                $this->notificaciones->reprogramada(
                    cita: $cita,
                    usuario: $usuario,
                    tipo: $tipo,
                    version: (int) $cita->numreprogramaciones,
                    anterior: $anterior,
                    cambioProfesional: $cambioProfesional
                )
            );
        }
    }

    private function obtenerAgenda(
        int $idhorariodispo
    ): Agenda {
        $agenda = Agenda::query()
            ->whereKey($idhorariodispo)
            ->first();

        if (! $agenda) {
            throw new AgendamientoException(
                'El horario seleccionado ya no está disponible.',
                'SCHEDULE_UNAVAILABLE'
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
            throw new AgendamientoException(
                'El horario fue modificado simultáneamente. '
                    .'Selecciona nuevamente la disponibilidad.',
                'SCHEDULE_CHANGED'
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

    private function registrarNotificacionesAgendamiento(
        Cita $cita
    ): void {
        $cita->loadMissing([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
            'servicio',
        ]);

        foreach (['paciente', 'profesional'] as $rol) {
            $usuario = $this->notificaciones
                ->destinatario($cita, $rol);

            if (! $this->notificaciones
                ->destinatarioHabilitado($usuario, $rol)) {
                continue;
            }

            $usuario->notify(
                $this->notificaciones->agendada(
                    $cita,
                    $usuario
                )
            );
        }
    }
}
