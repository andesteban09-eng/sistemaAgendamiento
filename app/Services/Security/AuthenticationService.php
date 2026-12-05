<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

class AuthenticationService
{
    public function issueToken(
        string $email,
        string $password,
        string $deviceName
    ): NewAccessToken {
        return DB::transaction(function () use (
            $email,
            $password,
            $deviceName
        ) {
            $user = User::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                ! $user
                || ! Hash::check($password, $user->password)
                || $user->estado !== 'activo'
            ) {
                throw new AuthenticationException(
                    'Las credenciales proporcionadas no son correctas.'
                );
            }

            if (! $user->hasVerifiedEmail()) {
                throw new AuthorizationException(
                    'Debes verificar tu correo electrónico.'
                );
            }

            return $user->createToken(
                $deviceName,
                ['*'],
                now()->addDays(7)
            );
        });
    }
}

