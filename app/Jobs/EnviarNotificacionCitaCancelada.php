<?php

namespace App\Jobs;

use App\Models\Cita;
use App\Notifications\CitaCanceladaNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

class EnviarNotificacionCitaCancelada implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $idcita
    ) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        $cita = Cita::query()
            ->with([
                'paciente.user',
                'agenda.sede',
            ])
            ->find($this->idcita);

        if (
            $cita === null
            || $cita->estadocita !== Cita::ESTADO_CANCELADA
        ) {
            return;
        }

        $usuario = $cita->paciente?->user;

        if (
            $usuario === null
            || !$usuario->hasVerifiedEmail()
            || !filter_var(
                $usuario->email,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            Log::warning(
                'No existe un destinatario verificado para la cita cancelada.',
                [
                    'idcita' => $this->idcita,
                ]
            );

            return;
        }

        try {
            Notification::route(
                'mail',
                $usuario->email
            )->notify(
                new CitaCanceladaNotification(
                    idcita: $this->idcita,
                    nombre: $usuario->name,
                    fecha: $cita->fechaHoraInicio()
                        ->format('d/m/Y'),
                    hora: $cita->fechaHoraInicio()
                        ->format('g:i A'),
                    sede: $cita->agenda?->sede?->nombre
                        ?? 'Sede no disponible'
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
            ]
        );
    }
}
