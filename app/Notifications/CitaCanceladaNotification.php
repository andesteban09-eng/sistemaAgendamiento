<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CitaCanceladaNotification extends Notification
{
    public function __construct(
        public readonly int $idcita,
        private readonly string $nombre,
        private readonly string $fecha,
        private readonly string $hora,
        private readonly string $sede
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(
                'SIGAC | Notificación de cancelación de cita'
            )
            ->greeting(
                "Hola, {$this->nombre}:"
            )
            ->line(
                'Te informamos que tu cita ha sido cancelada '
                    . 'debido a cambios en la disponibilidad '
                    . 'del servicio.'
            )
            ->line(
                "Referencia de la cita: {$this->idcita}"
            )
            ->line(
                "Fecha: {$this->fecha}"
            )
            ->line(
                "Hora: {$this->hora}"
            )
            ->line(
                "Sede: {$this->sede}"
            )
            ->line(
                'Lamentamos los inconvenientes que esta '
                    . 'situación pueda ocasionarte.'
            )
            ->line(
                'Puedes ingresar a SIGAC para consultar '
                    . 'los horarios disponibles y realizar '
                    . 'un nuevo agendamiento.'
            )
            ->action(
                'Ingresar a SIGAC',
                url('/')
            )
            ->line(
                'Este mensaje es informativo. '
                    . 'No es necesario responderlo.'
            )
            ->salutation(
                'Equipo de SIGAC'
            );
    }
}
