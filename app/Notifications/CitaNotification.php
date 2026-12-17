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
        return [
            'tipo' => $this->tipoNotificacion(),
            'notificacion_id' => (string) $this->id,
        ];
    }
}
