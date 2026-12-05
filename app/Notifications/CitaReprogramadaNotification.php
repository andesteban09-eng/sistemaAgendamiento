<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CitaReprogramadaNotification extends Notification
{
    public function __construct(
        public readonly int $idcita,
        private readonly string $nombre,
        private readonly string $servicio,
        public readonly string $tipo,
        private readonly int $version,
        private readonly array $anterior,
        private readonly array $nueva,
        private readonly bool $cambioProfesional
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $paciente = $this->tipo === 'paciente';
        $retirada = $this->tipo === 'retirada';
        $asunto = match (true) {
            $paciente => 'Cita reprogramada exitosamente',
            $retirada => 'Cita retirada de tu agenda',
            $this->cambioProfesional => 'Nueva cita asignada por reprogramación',
            default => 'Cita reprogramada en tu agenda',
        };
        $mail = (new MailMessage)->subject('SIGAC | '.$asunto)
            ->greeting("Hola, {$this->nombre}:")
            ->line($asunto.'.')
            ->line("Referencia de la cita: {$this->idcita}")
            ->line("Servicio: {$this->servicio}");

        if ($paciente || $retirada || !$this->cambioProfesional) {
            $mail->line('Programación anterior:')
                ->line("Fecha: {$this->anterior['fecha']}")
                ->line("Hora: {$this->anterior['hora']}")
                ->line("Sede: {$this->anterior['sede']}");
        }
        if (!$retirada) {
            $mail->line('Nueva programación:')
                ->line("Fecha: {$this->nueva['fecha']}")
                ->line("Hora: {$this->nueva['hora']}")
                ->line("Sede: {$this->nueva['sede']}")
                ->line('Estado de la cita: Pendiente');
        }
        if ($paciente) {
            $mail->line("Reprogramaciones realizadas: {$this->version} de 3")
                ->line('Reprogramaciones disponibles: '.max(0, 3 - $this->version));
        }
        return $mail->action($paciente ? 'Consultar mis citas' : 'Consultar mi agenda',
            route($paciente ? 'Paciente.citas.index' : 'dashboard'))
            ->line('Este mensaje es informativo. No es necesario responderlo.')
            ->salutation('Equipo de SIGAC');
    }
}
