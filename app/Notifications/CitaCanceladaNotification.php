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
        private readonly string $servicio,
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
            : 'Cita cancelada';
    }

    private function mensaje(): string
    {
        $cita = $this->esProfesional
            ? "la cita de {$this->servicio}"
            : "tu cita de {$this->servicio}";

        $programacion = "{$this->fecha} a las {$this->hora} "
            ."en {$this->sede}";

        if ($this->esProfesional) {
            return match ($this->motivo) {
                self::MOTIVO_PACIENTE =>
                    "El paciente canceló {$cita} del {$programacion} "
                    .'de tu agenda.',

                self::MOTIVO_SEDE =>
                    "{$this->servicio} del {$programacion} fue cancelado "
                    .'debido a la desactivación de la sede.',

                self::MOTIVO_PROFESIONAL =>
                    "{$this->servicio} del {$programacion} fue cancelado "
                    .'debido a cambios en tu disponibilidad.',

                default =>
                    ucfirst($cita)." del {$programacion} "
                    .'ha sido cancelada de tu agenda.',
            };
        }

        return match ($this->motivo) {
            self::MOTIVO_PACIENTE =>
                ucfirst($cita)." del {$programacion} "
                .'ha sido cancelada exitosamente.',

            self::MOTIVO_SEDE =>
                ucfirst($cita)." del {$programacion} "
                .'ha sido cancelada debido a la desactivación de la sede.',

            self::MOTIVO_PROFESIONAL =>
                ucfirst($cita)." del {$programacion} "
                .'ha sido cancelada debido a cambios en la disponibilidad '
                .'del profesional.',

            default =>
                ucfirst($cita)." del {$programacion} "
                .'ha sido cancelada debido a cambios en la disponibilidad '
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
            'servicio' => $this->servicio,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('SIGAC | '.$this->titulo())
            ->greeting("Hola, {$this->nombre}:")
            ->line($this->mensaje())
            ->line("Referencia de la cita: {$this->idcita}")
            ->line("Servicio: {$this->servicio}")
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
