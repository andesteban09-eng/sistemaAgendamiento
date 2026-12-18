<?php

namespace App\Services\Notificaciones;

use App\Jobs\EnviarNotificacionCitaCancelada;
use App\Jobs\EnviarRecordatorioCita;
use App\Models\Cita;
use App\Models\User;
use App\Notifications\CitaAgendadaNotification;
use App\Notifications\CitaCanceladaNotification;
use App\Notifications\CitaEstadoNotification;
use App\Notifications\CitaRecordatorioNotification;
use App\Notifications\CitaReprogramadaNotification;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class NotificacionesCitasService
{
    public function destinatario(
        Cita $cita,
        string $rol
    ): ?User {
        return match ($rol) {
            'paciente' => $cita->paciente?->user,
            'profesional' => $cita->agenda?->profesional?->user,
            default => throw new InvalidArgumentException(
                'El rol del destinatario no es válido.'
            ),
        };
    }

    public function destinatarioHabilitado(
        ?User $usuario,
        string $rol
    ): bool {
        return $usuario !== null
            && $usuario->estado === 'activo'
            && $usuario->rol === $rol
            && $usuario->hasVerifiedEmail();
    }

    public function correoValido(?User $usuario): bool
    {
        return $usuario !== null
            && $usuario->hasVerifiedEmail()
            && filter_var(
                $usuario->email,
                FILTER_VALIDATE_EMAIL
            ) !== false;
    }

    public function programacion(Cita $cita): array
    {
        $fechaHora = $cita->fechaHoraInicio();

        return [
            'fecha' => $fechaHora->format('d/m/Y'),
            'hora' => $fechaHora->format('g:i A'),
            'sede' => $cita->agenda?->sede?->nombre
                ?? 'Sede no disponible',
        ];
    }

    public function agendada(
        Cita $cita,
        User $usuario
    ): CitaAgendadaNotification {
        $programacion = $this->programacion($cita);

        return new CitaAgendadaNotification(
            idcita: (int) $cita->idcita,
            nombre: $usuario->name,
            fecha: $programacion['fecha'],
            hora: $programacion['hora'],
            sede: $programacion['sede'],
            servicio: $cita->servicio?->nombre
                ?? 'Servicio no disponible',
            esProfesional: $usuario->rol === 'profesional'
        );
    }

    public function reprogramada(
        Cita $cita,
        User $usuario,
        string $tipo,
        int $version,
        array $anterior,
        bool $cambioProfesional
    ): CitaReprogramadaNotification {
        return new CitaReprogramadaNotification(
            idcita: (int) $cita->idcita,
            nombre: $usuario->name,
            servicio: $cita->servicio?->nombre
                ?? 'Servicio no disponible',
            tipo: $tipo,
            version: $version,
            anterior: $anterior,
            nueva: $tipo === 'retirada'
                ? []
                : $this->programacion($cita),
            cambioProfesional: $cambioProfesional
        );
    }


    public function cancelada(
        Cita $cita,
        User $usuario,
        string $motivo = CitaCanceladaNotification::MOTIVO_DISPONIBILIDAD
    ): CitaCanceladaNotification {
        $programacion = $this->programacion($cita);

        return new CitaCanceladaNotification(
            idcita: (int) $cita->idcita,
            nombre: $usuario->name,
            fecha: $programacion['fecha'],
            hora: $programacion['hora'],
            sede: $programacion['sede'],
            servicio: $cita->servicio?->nombre
                ?? 'Servicio no disponible',
            motivo: $motivo,
            esProfesional: $usuario->rol === 'profesional'
        );
    }

    public function verificarInfraestructuraCola(): void
    {
        $conexionPredeterminada = DB::getDefaultConnection();

        $conexionCola = config(
            'queue.connections.database.connection'
        ) ?: $conexionPredeterminada;

        if (
            DB::transactionLevel() === 0
            || config('queue.connections.database.driver') !== 'database'
            || $conexionCola !== $conexionPredeterminada
        ) {
            throw new LogicException(
                'La cola de notificaciones debe utilizar la misma '
                    . 'conexión de base de datos que la transacción.'
            );
        }
    }

    public function notificarCancelacion(
        Cita $cita,
        string $motivo
    ): void {
        $this->verificarInfraestructuraCola();

        if ($cita->estadocita !== Cita::ESTADO_CANCELADA) {
            throw new LogicException(
                'La cita debe estar cancelada antes de generar notificaciones.'
            );
        }

        $cita->loadMissing([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
        ]);

        foreach (['paciente', 'profesional'] as $rol) {
            Bus::dispatch(
                (new EnviarNotificacionCitaCancelada(
                    idcita: (int) $cita->idcita,
                    motivo: $motivo,
                    destinatario: $rol
                ))
                    ->onConnection('database')
                    ->onQueue('notificaciones')
                    ->beforeCommit()
            );

            $usuario = $this->destinatario($cita, $rol);

            if (! $this->destinatarioHabilitado($usuario, $rol)) {
                continue;
            }

            $usuario->notify(
                $this->cancelada(
                    $cita,
                    $usuario,
                    $motivo
                )
            );
        }
    }

    public function cambioEstado(
        Cita $cita,
        User $usuario
    ): CitaEstadoNotification {
        return new CitaEstadoNotification(
            idcita: (int) $cita->idcita,
            estado: $cita->estadocita,
            programacion: $this->programacion($cita),
            servicio: $cita->servicio?->nombre
                ?? 'Servicio no disponible',
            esProfesional: $usuario->rol === 'profesional'
        );
    }

    public function notificarCambioEstado(Cita $cita): void
    {
        $this->verificarInfraestructuraCola();

        $roles = match ($cita->estadocita) {
            Cita::ESTADO_CONFIRMADA => [
                'paciente',
                'profesional',
            ],

            Cita::ESTADO_REALIZADA,
            Cita::ESTADO_NO_ASISTIO => [
                'paciente',
            ],

            default => throw new LogicException(
                'El estado de la cita no admite esta notificación.'
            ),
        };

        $cita->loadMissing([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
            'servicio',
        ]);

        foreach ($roles as $rol) {
            $usuario = $this->destinatario($cita, $rol);

            if (! $this->destinatarioHabilitado($usuario, $rol)) {
                continue;
            }

            $usuario->notify(
                $this->cambioEstado($cita, $usuario)
            );
        }
    }

    public function recordatorio(
        Cita $cita,
        User $usuario,
        int $anticipacion
    ): CitaRecordatorioNotification {
        return new CitaRecordatorioNotification(
            idcita: (int) $cita->idcita,
            version: (int) $cita->numreprogramaciones,
            anticipacion: $anticipacion,
            programacion: $this->programacion($cita),
            servicio: $cita->servicio?->nombre
                ?? 'Servicio no disponible',
            esProfesional: $usuario->rol === 'profesional'
        );
    }

    public function notificarRecordatorio(
        Cita $cita,
        int $anticipacion
    ): void {
        $this->verificarInfraestructuraCola();

        $roles = match ($anticipacion) {
            CitaRecordatorioNotification::ANTICIPACION_24_HORAS => ['paciente'],

            CitaRecordatorioNotification::ANTICIPACION_2_HORAS => ['paciente', 'profesional'],

            default => throw new InvalidArgumentException(
                'Anticipación de recordatorio no válida.'
            ),
        };

        $cita->loadMissing([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
            'servicio',
        ]);

        foreach ($roles as $rol) {
            $usuario = $this->destinatario($cita, $rol);

            if (! $this->destinatarioHabilitado($usuario, $rol)) {
                continue;
            }

            $usuario->notify(
                $this->recordatorio(
                    $cita,
                    $usuario,
                    $anticipacion
                )
            );

            if (
                $rol === 'paciente'
                && $anticipacion ===
                CitaRecordatorioNotification::ANTICIPACION_24_HORAS
                && $this->correoValido($usuario)
            ) {
                Bus::dispatch(
                    (new EnviarRecordatorioCita(
                        idcita: (int) $cita->idcita,
                        version: (int) $cita->numreprogramaciones,
                        idUsuario: (int) $usuario->id
                    ))
                        ->onConnection('database')
                        ->onQueue('notificaciones')
                        ->beforeCommit()
                );
            }
        }
    }
}
