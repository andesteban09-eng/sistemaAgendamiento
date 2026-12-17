<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class CitaCanceladaNotification extends CitaNotification
{
    public const MOTIVO_PACIENTE = 'paciente';

    public const MOTIVO_SEDE = 'sede';

    public const MOTIVO_PROFESIONAL = 'profesional';

    public const MOTIVO_DISPONIBILIDAD = 'disponibilidad';

    public function __construct(
        public readonly int $idcita,
        private readonly string $nombre,
        private readonly string $fecha,
        private readonly string $hora,
        private readonly string $sede,
        public readonly string $motivo = self::MOTIVO_DISPONIBILIDAD,
        public readonly bool $esProfesional = false
    ) {}

    protected function tipoNotificacion(): string
    {
        return 'cita_cancelada';
    }

    private function titulo(): string
    {
        return $this->esProfesional
            ? 'Cita cancelada en tu agenda'
            : 'Notificación de cancelación de cita';
    }

    private function mensaje(): string
    {
        if ($this->esProfesional) {
            return match ($this->motivo) {
                self::MOTIVO_PACIENTE => 'El paciente ha cancelado una cita de tu agenda.',

                self::MOTIVO_SEDE => 'Una cita de tu agenda ha sido cancelada por la desactivación de la sede.',

                self::MOTIVO_PROFESIONAL => 'Una cita de tu agenda ha sido cancelada por cambios en tu disponibilidad.',

                default => 'Una cita de tu agenda ha sido cancelada.',
            };
        }

        return match ($this->motivo) {
            self::MOTIVO_PACIENTE => 'Tu cita ha sido cancelada exitosamente.',

            self::MOTIVO_SEDE => 'Tu cita ha sido cancelada debido a la desactivación de la sede.',

            self::MOTIVO_PROFESIONAL => 'Tu cita ha sido cancelada debido a cambios en la disponibilidad del profesional.',

            default => 'Te informamos que tu cita ha sido cancelada '
                .'debido a cambios en la disponibilidad '
                .'del servicio.',
        };
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => $this->titulo(),
            'mensaje' => $this->mensaje(),
            'idcita' => $this->idcita,
            'motivo' => $this->motivo,
            'fecha' => $this->fecha,
            'hora' => $this->hora,
            'sede' => $this->sede,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('SIGAC | '.$this->titulo())
            ->greeting("Hola, {$this->nombre}:")
            ->line($this->mensaje())
            ->line("Referencia de la cita: {$this->idcita}")
            ->line("Fecha: {$this->fecha}")
            ->line("Hora: {$this->hora}")
            ->line("Sede: {$this->sede}");

        if ($this->esProfesional) {
            $mail->line(
                'Puedes ingresar a SIGAC para consultar tu agenda actualizada.'
            );
        } else {
            if ($this->motivo !== self::MOTIVO_PACIENTE) {
                $mail->line(
                    'Lamentamos los inconvenientes que esta situación pueda ocasionarte.'
                );
            }

            $mail->line(
                'Puedes ingresar a SIGAC para consultar los horarios disponibles '
                    .'y realizar un nuevo agendamiento.'
            );
        }

        return $mail
            ->action('Ingresar a SIGAC', url('/'))
            ->line(
                'Este mensaje es informativo. No es necesario responderlo.'
            )
            ->salutation('Equipo de SIGAC');
    }
}
