<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\FirebaseChannel;
use Illuminate\Notifications\Notification;

abstract class CitaNotification extends Notification
{
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof User) {
            return [
                'database',
                FirebaseChannel::class,
            ];
        }

        return ['mail'];
    }

    abstract protected function tipoNotificacion(): string;

    abstract public function toDatabase(
        object $notifiable
    ): array;

    public function toFirebase(object $notifiable): array
    {
        $datos = $this->toDatabase($notifiable);

        $titulo = $datos['titulo'] ?? null;
        $mensaje = $datos['mensaje'] ?? null;

        if (
            ! is_string($titulo)
            || $titulo === ''
            || ! is_string($mensaje)
            || $mensaje === ''
        ) {
            throw new \LogicException(
                'La notificación debe definir un título y un mensaje para Firebase.'
            );
        }

        unset($datos['titulo'], $datos['mensaje']);

        foreach ($datos as $clave => $valor) {
            if (! is_string($valor)) {
                $datos[$clave] = json_encode(
                    $valor,
                    JSON_THROW_ON_ERROR
                        | JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                );
            }
        }

        return [
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            ...$datos,
            'notificacion_id' => (string) $this->id,
        ];
    }
}
