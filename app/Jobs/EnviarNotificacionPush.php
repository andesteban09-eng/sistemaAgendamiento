<?php

namespace App\Jobs;

use App\Exceptions\Notificaciones\FirebaseMessagingException;
use App\Models\Cita;
use App\Models\Dispositivo;
use App\Models\User;
use App\Services\Citas\RecordatoriosCitasService;
use App\Services\Notificaciones\FirebaseMessagingService;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class EnviarNotificacionPush implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    public function __construct(
        public readonly int $idDispositivo,
        public readonly int $idUsuario,
        public readonly string $tokenHash,
        public readonly array $datos = [],
    ) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(FirebaseMessagingService $firebase): void
    {
        $dispositivo = Dispositivo::vigentes()
            ->where('user_id', $this->idUsuario)
            ->where('token_hash', $this->tokenHash)
            ->find($this->idDispositivo);

        if (! $dispositivo) {
            return;
        }

        if (
            ($this->datos['tipo'] ?? null) === 'cita_recordatorio'
            && ! $this->recordatorioVigente()
        ) {
            return;
        }

        $titulo = $this->datos['titulo'] ?? null;
        $mensaje = $this->datos['mensaje'] ?? null;

        if (
            ! is_string($titulo)
            || $titulo === ''
            || ! is_string($mensaje)
            || $mensaje === ''
        ) {
            throw new RuntimeException(
                'La notificación push no contiene un título y mensaje válidos.'
            );
        }

        $datosFcm = array_diff_key(
            $this->datos,
            array_flip(['titulo', 'mensaje'])
        );

        try {
            $firebase->enviar(
                $dispositivo->fcm_token,
                $titulo,
                $mensaje,
                $datosFcm
            );
        } catch (FirebaseMessagingException $exception) {
            if ($exception->tokenNoRegistrado()) {
                Dispositivo::query()
                    ->whereKey($this->idDispositivo)
                    ->where('user_id', $this->idUsuario)
                    ->where('token_hash', $this->tokenHash)
                    ->delete();

                return;
            }

            if ($exception->esReintentable()) {
                $this->release(
                    $this->calcularEspera($exception)
                );

                return;
            }

            $this->fail($exception);
        } catch (ConnectionException) {
            throw new RuntimeException(
                'No fue posible establecer comunicación con Firebase.'
            );
        }
    }

    private function calcularEspera(
        FirebaseMessagingException $exception
    ): int {
        $espera = $this->attempts() <= 1 ? 60 : 300;

        $retryAfter = $exception->retryAfter;

        if ($retryAfter === null) {
            return $espera;
        }

        if (ctype_digit($retryAfter)) {
            return max($espera, (int) $retryAfter);
        }

        $fecha = strtotime($retryAfter);

        if ($fecha !== false) {
            return max($espera, $fecha - time());
        }

        return $espera;
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Falló el envío de una notificación push.', [
            'id_dispositivo' => $this->idDispositivo,
            'id_usuario' => $this->idUsuario,
            'tipo_error' => $exception
                ? $exception::class
                : null,
        ]);
    }

    private function recordatorioVigente(): bool
    {
        $idNotificacion = $this->datos['notificacion_id'] ?? null;

        if (! is_string($idNotificacion) || $idNotificacion === '') {
            return false;
        }

        $usuario = User::query()->find($this->idUsuario);

        if (! $usuario) {
            return false;
        }

        $notificacion = $usuario->notifications()
            ->whereKey($idNotificacion)
            ->first();

        if (! $notificacion) {
            return false;
        }

        $datos = $notificacion->data;

        if (
            ($datos['tipo'] ?? null) !== 'cita_recordatorio'
            || ! isset(
                $datos['idcita'],
                $datos['version'],
                $datos['anticipacion']
            )
        ) {
            return false;
        }

        $cita = Cita::query()
            ->with([
                'paciente.user',
                'agenda.profesional.user',
            ])
            ->find((int) $datos['idcita']);

        if (! $cita) {
            return false;
        }

        $notificaciones = app(
            NotificacionesCitasService::class
        );

        if (! in_array($usuario->rol, [
            'paciente',
            'profesional',
        ], true)) {
            return false;
        }

        $destinatario = $notificaciones->destinatario(
            $cita,
            $usuario->rol
        );

        if (
            ! $notificaciones->destinatarioHabilitado(
                $destinatario,
                $usuario->rol
            )
            || (int) $destinatario->id !== $this->idUsuario
        ) {
            return false;
        }

        return app(RecordatoriosCitasService::class)
            ->sigueVigente(
                $cita,
                (int) $datos['version'],
                (int) $datos['anticipacion']
            );
    }
}
