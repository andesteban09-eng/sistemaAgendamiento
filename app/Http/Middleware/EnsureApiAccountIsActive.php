<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        if (
            ! $user
            || ! $request->bearerToken()
            || ! ($user->currentAccessToken() instanceof PersonalAccessToken)
        ) {
            throw new AuthenticationException(
                'Se requiere un token de acceso válido.'
            );
        }

        if ($user->estado !== 'activo') {
            throw new AuthorizationException(
                'La cuenta se encuentra inactiva.'
            );
        }

        if (! $user->hasVerifiedEmail()) {
            throw new AuthorizationException(
                'Debes verificar tu correo electrónico.'
            );
        }

        return $next($request);
    }
}
