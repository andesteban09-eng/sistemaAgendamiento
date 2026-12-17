<?php

namespace App\Jobs;

use App\Models\Cita;
use App\Notifications\CitaRecordatorioNotification;
use App\Services\Citas\RecordatoriosCitasService;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

class EnviarRecordatorioCita implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $idcita,
        public readonly int $version,
        public readonly int $idUsuario
    ) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        $notificaciones = app(
            NotificacionesCitasService::class
        );

        $recordatorios = app(
            RecordatoriosCitasService::class
        );

        $anticipacion =
            CitaRecordatorioNotification::ANTICIPACION_24_HORAS;

        $cita = Cita::query()
            ->with([
                'paciente.user',
                'agenda.sede',
                'servicio',
            ])
            ->find($this->idcita);

        if (
            ! $cita
            || ! $recordatorios->sigueVigente(
                $cita,
                $this->version,
                $anticipacion
            )
        ) {
            return;
        }

        $usuario = $notificaciones->destinatario(
            $cita,
            'paciente'
        );

        if (
            ! $notificaciones->destinatarioHabilitado(
                $usuario,
                'paciente'
            )
            || (int) $usuario->id !== $this->idUsuario
            || ! $notificaciones->correoValido($usuario)
        ) {
            return;
        }

        try {
            Notification::route(
                'mail',
                $usuario->email
            )->notify(
                $notificaciones->recordatorio(
                    $cita,
                    $usuario,
                    $anticipacion
                )
            );
        } catch (Throwable) {
            throw new RuntimeException(
                'No fue posible enviar el recordatorio de cita.'
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning(
            'Se agotaron los intentos de envío del recordatorio.',
            [
                'idcita' => $this->idcita,
                'version' => $this->version,
                'id_usuario' => $this->idUsuario,
            ]
        );
    }
}
