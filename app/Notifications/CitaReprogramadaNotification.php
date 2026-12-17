<?php

namespace App\Notifications;

use App\Services\Citas\GestionCitasService;
use Illuminate\Notifications\Messages\MailMessage;

class CitaReprogramadaNotification extends CitaNotification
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

    protected function tipoNotificacion(): string
    {
        return $this->tipo === 'retirada'
            ? 'cita_retirada'
            : 'cita_reprogramada';
    }

    private function titulo(): string
    {
        return match (true) {
            $this->tipo === 'paciente' => 'Cita reprogramada exitosamente',

            $this->tipo === 'retirada' => 'Cita retirada de tu agenda',

            $this->cambioProfesional => 'Nueva cita asignada por reprogramación',

            default => 'Cita reprogramada en tu agenda',
        };
    }

    public function toDatabase(object $notifiable): array
    {
        $paciente = $this->tipo === 'paciente';
        $retirada = $this->tipo === 'retirada';

        $datos = [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => $this->titulo(),
            'mensaje' => $this->titulo().'.',
            'idcita' => $this->idcita,
            'servicio' => $this->servicio,
        ];

        if ($paciente || $retirada || ! $this->cambioProfesional) {
            $datos['anterior'] = $this->anterior;
        }

        if (! $retirada) {
            $datos['nueva'] = $this->nueva;
        }

        if ($paciente) {
            $datos['numreprogramaciones'] = $this->version;

            $datos['reprogramaciones_restantes'] = max(
                0,
                GestionCitasService::MAX_REPROGRAMACIONES
                    - $this->version
            );
        }

        return $datos;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $paciente = $this->tipo === 'paciente';
        $retirada = $this->tipo === 'retirada';
        $asunto = $this->titulo();
        $mail = (new MailMessage)->subject('SIGAC | '.$asunto)
            ->greeting("Hola, {$this->nombre}:")
            ->line($asunto.'.')
            ->line("Referencia de la cita: {$this->idcita}")
            ->line("Servicio: {$this->servicio}");

        if ($paciente || $retirada || ! $this->cambioProfesional) {
            $mail->line('Programación anterior:')
                ->line("Fecha: {$this->anterior['fecha']}")
                ->line("Hora: {$this->anterior['hora']}")
                ->line("Sede: {$this->anterior['sede']}");
        }
        if (! $retirada) {
            $mail->line('Nueva programación:')
                ->line("Fecha: {$this->nueva['fecha']}")
                ->line("Hora: {$this->nueva['hora']}")
                ->line("Sede: {$this->nueva['sede']}")
                ->line('Estado de la cita: Pendiente');
        }
        if ($paciente) {
            $maximo = GestionCitasService::MAX_REPROGRAMACIONES;

            $mail->line(
                "Reprogramaciones realizadas: {$this->version} de {$maximo}"
            )->line(
                'Reprogramaciones disponibles: '
                    .max(0, $maximo - $this->version)
            );
        }

        return $mail->action(
            $paciente ? 'Consultar mis citas' : 'Consultar mi agenda',
            route($paciente ? 'Paciente.citas.index' : 'dashboard')
        )
            ->line('Este mensaje es informativo. No es necesario responderlo.')
            ->salutation('Equipo de SIGAC');
    }
}
