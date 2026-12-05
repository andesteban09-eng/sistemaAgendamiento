<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;

class CredentialRevocationService
{
    public function revoke(User $user): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'La revocación de credenciales requiere '
                    . 'una transacción activa.'
            );
        }

        $this->validateSessionInfrastructure();

        $this->rotateRememberToken($user);

        $this->revokePendingChallenges($user);

        $this->revokeSessions($user);

        $this->revokeAccessTokens($user);
    }

    private function validateSessionInfrastructure(): void
    {
        $connection = config('session.connection')
            ?? config('database.default');

        if (
            config('session.driver') !== 'database'
            || $connection !== config('database.default')
        ) {
            throw new RuntimeException(
                'La infraestructura de sesiones no permite '
                    . 'una revocación transaccional.'
            );
        }
    }

    private function rotateRememberToken(User $user): void
    {
        $user->setRememberToken(Str::random(60));

        if (!$user->save()) {
            throw new RuntimeException(
                'No fue posible invalidar el token '
                    . 'de recordatorio de sesión.'
            );
        }
    }

    private function revokePendingChallenges(User $user): void
    {
        $user->otpChallenges()
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
            ]);
    }

    private function revokeSessions(User $user): void
    {
        $connection = config('session.connection')
            ?? config('database.default');

        DB::connection($connection)
            ->table(config('session.table'))
            ->where('user_id', $user->getKey())
            ->delete();
    }

    private function revokeAccessTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}
