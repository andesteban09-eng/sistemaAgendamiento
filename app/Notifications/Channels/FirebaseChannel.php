<?php

namespace App\Notifications\Channels;

use App\Jobs\EnviarNotificacionPush;
use App\Models\User;
use Illuminate\Notifications\Notification;
use LogicException;

class FirebaseChannel
{
    public function send(
        object $notifiable,
        Notification $notification
    ): void {
        if (! $notifiable instanceof User) {
            throw new LogicException(
                'El canal Firebase requiere un usuario de SIGAC.'
            );
        }

        if (! method_exists($notification, 'toFirebase')) {
            throw new LogicException(
                'La notificación no define su contenido Firebase.'
            );
        }

        $datos = $notification->toFirebase($notifiable);

        $notifiable->dispositivos()
            ->vigentes()
            ->select(['id', 'user_id', 'token_hash'])
            ->chunkById(100, function ($dispositivos) use ($datos) {
                foreach ($dispositivos as $dispositivo) {
                    EnviarNotificacionPush::dispatch(
                        (int) $dispositivo->id,
                        (int) $dispositivo->user_id,
                        $dispositivo->token_hash,
                        $datos
                    )
                        ->onConnection('database')
                        ->onQueue('notificaciones')
                        ->beforeCommit();
                }
            });
    }
}
