<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AccountSecurityService
{
    public function __construct(
        private readonly CredentialRevocationService $credentials
    ) {}

    public function deactivate(User $user): void
    {
        $this->changeState($user, 'inactivo');
    }

    public function activate(User $user): void
    {
        $this->changeState($user, 'activo');
    }

    public function toggle(User $user): string
    {
        return $this->changeState($user);
    }

    private function changeState(
        User $user,
        ?string $state = null
    ): string {
        return DB::transaction(function () use (
            $user,
            $state
        ) {
            // Conservar el orden de bloqueo utilizado
            // por la gestión operativa de profesionales.

            if ($user->rol === 'profesional') {
                $user->profesional()
                    ->lockForUpdate()
                    ->first();
            }

            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $newState = $state ?? (
                $lockedUser->estado === 'activo'
                ? 'inactivo'
                : 'activo'
            );

            $lockedUser->estado = $newState;

            if (!$lockedUser->save()) {
                throw new RuntimeException(
                    'No fue posible actualizar '
                        . 'el estado de la cuenta.'
                );
            }

            // Los pacientes mantienen sincronizado
            // el estado de su cuenta y su perfil.

            if ($lockedUser->rol === 'paciente') {
                $this->synchronizePatientState(
                    $lockedUser,
                    $newState
                );
            }

            if ($newState === 'inactivo') {
                $this->credentials->revoke($lockedUser);
            }

            return $newState;
        }, 3);
    }

    private function synchronizePatientState(
        User $user,
        string $state
    ): void {
        $patient = $user->paciente()
            ->lockForUpdate()
            ->first();

        // Una cuenta puede existir sin que el paciente
        // haya completado todavía su perfil.

        if ($patient === null) {
            return;
        }

        $patient->estadopaciente = $state === 'activo'
            ? 'Activo'
            : 'Inactivo';

        if (!$patient->save()) {
            throw new RuntimeException(
                'No fue posible sincronizar '
                    . 'el estado del paciente.'
            );
        }
    }
}
