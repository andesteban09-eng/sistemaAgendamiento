<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class CitaAgendadaNotification extends CitaNotification
{
    public function __construct(
        public readonly int $idcita,
        private readonly string $nombre,
        private readonly string $fecha,
        private readonly string $hora,
        private readonly string $sede,
        private readonly string $servicio,
        public readonly bool $esProfesional
    ) {}

    public function tipoNotificacion(): string
    {
        return 'cita_agendada';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $asunto = $this->esProfesional
            ? 'SIGAC | Nueva cita asignada'
            : 'SIGAC | Cita agendada exitosamente';

        $mensaje = $this->esProfesional
            ? 'Se ha agendado una nueva cita en tu agenda de atención.'
            : 'Tu cita ha sido agendada exitosamente.';

        $indicaciones = $this->esProfesional
            ? 'Puedes ingresar a SIGAC para consultar tu agenda '
            .'y los detalles de la atención asignada.'
            : 'Recuerda presentarte oportunamente en la sede '
            .'seleccionada. Puedes consultar los detalles '
            .'de tu cita ingresando a SIGAC.';

        $accion = $this->esProfesional
            ? 'Consultar mi agenda'
            : 'Consultar mis citas';

        $ruta = $this->esProfesional
            ? route('dashboard')
            : route('Paciente.citas.index');

        return (new MailMessage)
            ->subject($asunto)
            ->greeting("Hola, {$this->nombre}:")
            ->line($mensaje)
            ->line(
                "Referencia de la cita: {$this->idcita}"
            )
            ->line(
                "Servicio: {$this->servicio}"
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
                'Estado de la cita: Pendiente'
            )
            ->line($indicaciones)
            ->action($accion, $ruta)
            ->line(
                'Este mensaje es informativo. '
                    .'No es necesario responderlo.'
            )
            ->salutation(
                'Equipo de SIGAC'
            );
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => $this->esProfesional
                ? 'Nueva cita asignada'
                : 'Cita agendada exitosamente',
            'mensaje' => $this->esProfesional
                ? 'Se ha asignado una nueva cita a tu agenda.'
                : 'Tu cita ha sido agendada exitosamente.',
            'idcita' => $this->idcita,
            'fecha' => $this->fecha,
            'hora' => $this->hora,
            'sede' => $this->sede,
            'servicio' => $this->servicio,
        ];
    }
}
