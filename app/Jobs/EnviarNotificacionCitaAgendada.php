<?php

namespace App\Jobs;

use App\Models\Cita;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class EnviarNotificacionCitaAgendada implements ShouldQueue
{
    use Queueable;

    public const DESTINATARIO_PACIENTE = 'paciente';

    public const DESTINATARIO_PROFESIONAL = 'profesional';

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $idcita,
        public readonly int $idhorariodispo,
        public readonly string $destinatario
    ) {
        if (! in_array($destinatario, [
            self::DESTINATARIO_PACIENTE,
            self::DESTINATARIO_PROFESIONAL,
        ], true)) {
            throw new InvalidArgumentException(
                'El destinatario de la notificación no es válido.'
            );
        }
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

        $cita = Cita::query()
            ->with([
                'paciente.user',
                'agenda.profesional.user',
                'agenda.sede',
                'servicio',
            ])
            ->find($this->idcita);

        if (
            $cita === null
            || $cita->estadocita !== Cita::ESTADO_PENDIENTE
            || (int) $cita->idhorariodispo !== $this->idhorariodispo
            || (int) $cita->numreprogramaciones !== 0
            || $cita->fechaHoraInicio()->lte(now('America/Bogota'))
        ) {
            return;
        }

        $usuario = $notificaciones->destinatario(
            $cita,
            $this->destinatario
        );

        if (
            ! $notificaciones->destinatarioHabilitado(
                $usuario,
                $this->destinatario
            )
            || ! $notificaciones->correoValido($usuario)
        ) {
            Log::warning(
                'No existe un destinatario habilitado para la cita agendada.',
                [
                    'idcita' => $this->idcita,
                    'destinatario' => $this->destinatario,
                ]
            );

            return;
        }

        try {
            Notification::route(
                'mail',
                $usuario->email
            )->notify(
                $notificaciones->agendada(
                    $cita,
                    $usuario
                )
            );
        } catch (Throwable) {
            throw new RuntimeException(
                'No fue posible enviar la notificación de agendamiento.'
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error(
            'Se agotaron los intentos de notificación de agendamiento.',
            [
                'idcita' => $this->idcita,
                'destinatario' => $this->destinatario,
            ]
        );
    }
}
