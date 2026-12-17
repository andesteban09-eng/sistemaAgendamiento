<?php

namespace App\Services\Notificaciones;

use App\Models\Dispositivo;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class GestionDispositivosService
{
    public function registrar(
        User $user,
        PersonalAccessToken $accessToken,
        string $fcmToken,
        string $plataforma
    ): void {
        DB::transaction(function () use (
            $user,
            $accessToken,
            $fcmToken,
            $plataforma
        ) {
            $token = $this->obtenerSesionVigente(
                $user,
                $accessToken
            );

            $hash = hash('sha256', $fcmToken);

            Dispositivo::query()
                ->where('token_hash', $hash)
                ->where(
                    'personal_access_token_id',
                    '!=',
                    $token->getKey()
                )
                ->delete();

            Dispositivo::query()->updateOrCreate(
                [
                    'personal_access_token_id' => $token->getKey(),
                ],
                [
                    'user_id' => $user->getKey(),
                    'fcm_token' => $fcmToken,
                    'token_hash' => $hash,
                    'plataforma' => $plataforma,
                    'ultima_actividad' => now(),
                ]
            );
        }, 3);
    }

    public function desvincular(
        User $user,
        PersonalAccessToken $accessToken
    ): void {
        DB::transaction(function () use (
            $user,
            $accessToken
        ) {
            $token = $this->obtenerSesionVigente(
                $user,
                $accessToken
            );

            Dispositivo::query()
                ->where('user_id', $user->getKey())
                ->where(
                    'personal_access_token_id',
                    $token->getKey()
                )
                ->delete();
        }, 3);
    }

    private function obtenerSesionVigente(
        User $user,
        PersonalAccessToken $accessToken
    ): PersonalAccessToken {
        $usuario = User::query()
            ->whereKey($user->getKey())
            ->lockForUpdate()
            ->first();

        if (
            ! $usuario
            || $usuario->estado !== 'activo'
            || ! $usuario->hasVerifiedEmail()
        ) {
            throw new AuthenticationException(
                'La sesión no está habilitada.'
            );
        }

        $token = $usuario->tokens()
            ->whereKey($accessToken->getKey())
            ->lockForUpdate()
            ->first();

        $expiration = config('sanctum.expiration');

        if (
            ! $token
            || ($token->expires_at && $token->expires_at->lte(now()))
            || (
                $expiration
                && $token->created_at->lte(
                    now()->subMinutes((int) $expiration)
                )
            )
        ) {
            throw new AuthenticationException(
                'La sesión ha expirado o fue revocada.'
            );
        }

        return $token;
    }
}
