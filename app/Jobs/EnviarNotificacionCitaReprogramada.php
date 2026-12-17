<?php

namespace App\Jobs;

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

class EnviarNotificacionCitaReprogramada implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $idcita,
        public readonly int $idhorariodispo,
        public readonly int $version,
        public readonly string $tipo,
        public readonly ?int $idprofesional,
        public readonly array $anterior,
        public readonly bool $cambioProfesional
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

        $cita = Cita::with([
            'paciente.user',
            'agenda.profesional.user',
            'agenda.sede',
            'servicio',
        ])->find($this->idcita);

        if (! $cita || ! $cita->agenda) {
            return;
        }

        $actual = (int) $cita->agenda->idprofesionalsalud;

        if ($this->tipo === 'retirada') {
            if (
                $actual === $this->idprofesional
                || (int) $cita->numreprogramaciones < $this->version
            ) {
                return;
            }

            $usuario = ProfesionalSalud::with('user')
                ->find($this->idprofesional)?->user;
        } else {
            if (
                $cita->estadocita !== Cita::ESTADO_PENDIENTE
                || (int) $cita->numreprogramaciones !== $this->version
                || (int) $cita->idhorariodispo !== $this->idhorariodispo
                || $cita->fechaHoraInicio()->lte(now('America/Bogota'))
            ) {
                return;
            }

            if ($this->tipo === 'paciente') {
                $usuario = $notificaciones->destinatario(
                    $cita,
                    'paciente'
                );
            } elseif (
                $this->tipo === 'profesional'
                && $actual === $this->idprofesional
            ) {
                $usuario = $notificaciones->destinatario(
                    $cita,
                    'profesional'
                );
            } else {
                return;
            }
        }

        $rol = $this->tipo === 'paciente'
            ? 'paciente'
            : 'profesional';

        if (
            ! $notificaciones->destinatarioHabilitado(
                $usuario,
                $rol
            )
            || ! $notificaciones->correoValido($usuario)
        ) {
            Log::warning(
                'Destinatario de reprogramación no habilitado.',
                [
                    'idcita' => $this->idcita,
                    'tipo' => $this->tipo,
                ]
            );

            return;
        }

        try {
            Notification::route('mail', $usuario->email)
                ->notify(
                    $notificaciones->reprogramada(
                        cita: $cita,
                        usuario: $usuario,
                        tipo: $this->tipo,
                        version: $this->version,
                        anterior: $this->anterior,
                        cambioProfesional: $this->cambioProfesional
                    )
                );
        } catch (Throwable) {
            throw new RuntimeException(
                'No fue posible enviar la notificación de reprogramación.'
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Se agotaron los intentos de notificación de reprogramación.', ['idcita' => $this->idcita, 'tipo' => $this->tipo]);
    }
}
