<?php

namespace App\Jobs;

use App\Models\Cita;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class EnviarNotificacionCitaCancelada implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public readonly string $motivo;

    public readonly string $destinatario;

    public function __construct(
        public readonly int $idcita,
        string $motivo = CitaCanceladaNotification::MOTIVO_DISPONIBILIDAD,
        string $destinatario = 'paciente'
    ) {
        if (! in_array($destinatario, [
            'paciente',
            'profesional',
        ], true)) {
            throw new InvalidArgumentException(
                'El destinatario de la cancelación no es válido.'
            );
        }

        if (! in_array($motivo, [
            CitaCanceladaNotification::MOTIVO_PACIENTE,
            CitaCanceladaNotification::MOTIVO_SEDE,
            CitaCanceladaNotification::MOTIVO_PROFESIONAL,
            CitaCanceladaNotification::MOTIVO_DISPONIBILIDAD,
        ], true)) {
            throw new InvalidArgumentException(
                'El motivo de cancelación no es válido.'
            );
        }

        $this->motivo = $motivo;
        $this->destinatario = $destinatario;
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        $notificaciones = app(
            NotificacionesCitasService::class
        );

        $motivo = $this->motivo
            ?? CitaCanceladaNotification::MOTIVO_DISPONIBILIDAD;

        $destinatario = $this->destinatario
            ?? 'paciente';

        $cita = Cita::query()
            ->with([
                'paciente.user',
                'agenda.profesional.user',
                'agenda.sede',
            ])
            ->find($this->idcita);

        if (
            $cita === null
            || $cita->estadocita !== Cita::ESTADO_CANCELADA
        ) {
            return;
        }

        $usuario = $notificaciones->destinatario(
            $cita,
            $destinatario
        );

        if (
            ! $notificaciones->destinatarioHabilitado(
                $usuario,
                $destinatario
            )
            || ! $notificaciones->correoValido($usuario)
        ) {
            Log::warning(
                'No existe un destinatario habilitado para la cita cancelada.',
                [
                    'idcita' => $this->idcita,
                    'destinatario' => $destinatario,
                ]
            );

            return;
        }

        try {
            Notification::route(
                'mail',
                $usuario->email
            )->notify(
                $notificaciones->cancelada(
                    $cita,
                    $usuario,
                    $motivo
                )
            );
        } catch (Throwable) {
            throw new RuntimeException(
                'No fue posible enviar la notificación de cancelación.'
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error(
            'Se agotaron los intentos de notificación de cancelación.',
            [
                'idcita' => $this->idcita,
                'destinatario' => $this->destinatario ?? 'paciente',
            ]
        );
    }
}
