<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;

class CitaRecordatorioNotification extends CitaNotification
{
    public const ANTICIPACION_24_HORAS = 1440;

    public const ANTICIPACION_2_HORAS = 120;

    public function __construct(
        public readonly int $idcita,
        public readonly int $version,
        public readonly int $anticipacion,
        private readonly array $programacion,
        private readonly string $servicio,
        public readonly bool $esProfesional = false
    ) {
        if (! in_array($anticipacion, [
            self::ANTICIPACION_24_HORAS,
            self::ANTICIPACION_2_HORAS,
        ], true)) {
            throw new InvalidArgumentException(
                'Anticipación de recordatorio no válida.'
            );
        }
    }

    protected function tipoNotificacion(): string
    {
        return 'cita_recordatorio';
    }

    private function titulo(): string
    {
        return $this->esProfesional
            ? 'Próxima cita en tu agenda'
            : 'Recordatorio de cita';
    }

    private function mensaje(): string
    {
        return $this->esProfesional
            ? 'Tienes una próxima cita programada en tu agenda.'
            : 'Recuerda que tienes una próxima cita programada.';
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => $this->titulo(),
            'mensaje' => $this->mensaje(),
            'idcita' => $this->idcita,
            'version' => $this->version,
            'anticipacion' => $this->anticipacion,
            'fecha' => $this->programacion['fecha'],
            'hora' => $this->programacion['hora'],
            'sede' => $this->programacion['sede'],
            'servicio' => $this->servicio,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('SIGAC | '.$this->titulo())
            ->greeting('Hola')
            ->line($this->mensaje())
            ->line('Fecha: '.$this->programacion['fecha'])
            ->line('Hora: '.$this->programacion['hora'])
            ->line('Sede: '.$this->programacion['sede'])
            ->line('Servicio: '.$this->servicio)
            ->action('Consultar mis citas', url('/'))
            ->salutation('Equipo SIGAC');
    }
}
