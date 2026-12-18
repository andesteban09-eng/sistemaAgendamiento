<?php

namespace App\Notifications;

use App\Models\Cita;
use App\Models\User;
use InvalidArgumentException;

class CitaEstadoNotification extends CitaNotification
{
    public function __construct(
        public readonly int $idcita,
        public readonly string $estado,
        private readonly array $programacion,
        private readonly string $servicio,
        public readonly bool $esProfesional = false
    ) {
        if (! in_array($estado, [
            Cita::ESTADO_CONFIRMADA,
            Cita::ESTADO_REALIZADA,
            Cita::ESTADO_NO_ASISTIO,
        ], true)) {
            throw new InvalidArgumentException(
                'El estado de la cita no admite esta notificación.'
            );
        }
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof User
            ? parent::via($notifiable)
            : [];
    }

    protected function tipoNotificacion(): string
    {
        return match ($this->estado) {
            Cita::ESTADO_CONFIRMADA => 'cita_confirmada',
            Cita::ESTADO_REALIZADA => 'cita_realizada',
            Cita::ESTADO_NO_ASISTIO => 'cita_no_asistio',
        };
    }

    private function titulo(): string
    {
        return match ($this->estado) {
            Cita::ESTADO_CONFIRMADA => 'Llegada confirmada',
            Cita::ESTADO_REALIZADA => 'Atención realizada',
            Cita::ESTADO_NO_ASISTIO => 'Inasistencia registrada',
        };
    }

    private function mensaje(): string
    {
        $fecha = $this->programacion['fecha'];
        $hora = $this->formatearHora();
        $sede = $this->programacion['sede'];

        $detalle = "de {$this->servicio} del {$fecha} "
            . "a las {$hora} en {$sede}";

        return match ($this->estado) {
            Cita::ESTADO_CONFIRMADA => $this->esProfesional
                ? "Se ha confirmado la llegada del paciente a la cita {$detalle}."
                : "Tu llegada a la cita {$detalle} ha sido confirmada.",

            Cita::ESTADO_REALIZADA =>
            "La atención de tu cita {$detalle} ha sido registrada como realizada.",

            Cita::ESTADO_NO_ASISTIO =>
            "Se ha registrado tu inasistencia a la cita {$detalle}.",
        };
    }

    private function formatearHora(): string
    {
        return str_ireplace(
            ['AM', 'PM'],
            ['a. m.', 'p. m.'],
            $this->programacion['hora']
        );
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'tipo' => $this->tipoNotificacion(),
            'titulo' => $this->titulo(),
            'mensaje' => $this->mensaje(),
            'idcita' => $this->idcita,
            'estado' => $this->estado,
            'fecha' => $this->programacion['fecha'],
            'hora' => $this->programacion['hora'],
            'sede' => $this->programacion['sede'],
            'servicio' => $this->servicio,
        ];
    }
}
