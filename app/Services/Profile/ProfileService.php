<?php

namespace App\Services\Profile;

use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\User;
use App\Rules\UserDataRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProfileService
{
    public const TIPOS_DOCUMENTO = UserDataRules::TIPOS_DOCUMENTO;

    /**
     * Consultar el perfil del usuario.
     */
    public function getProfile(User $user): User
    {
        $user = User::query()
            ->findOrFail($user->getKey());

        $this->ensureAuthorized($user);

        return match ($user->rol) {
            'paciente' => $user->load('paciente'),
            'profesional' => $user->load('profesional'),
            default => $user,
        };
    }

    /**
     * Completar o actualizar la información personal.
     */
    public function update(
        User $user,
        array $data
    ): User {
        try {
            return DB::transaction(function () use ($user, $data) {
                $profesional = null;
                $paciente = null;

                // Mantener el orden de bloqueo profesional -> usuario.
                if ($user->rol === 'profesional') {
                    $profesional = $user->profesional()
                        ->lockForUpdate()
                        ->first();
                }

                $user = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user->getKey());

                $this->ensureAuthorized($user);

                // Mantener el orden de bloqueo usuario -> paciente.
                if ($user->rol === 'paciente') {
                    $paciente = $user->paciente()
                        ->lockForUpdate()
                        ->first();
                }

                // Un profesional no puede crear su propio perfil.
                if (
                    $user->rol === 'profesional'
                    && $profesional === null
                ) {
                    throw ValidationException::withMessages([
                        'profile' => 'No tienes un perfil profesional asociado. '
                            .'Comunícate con el administrador.',
                    ]);
                }

                // Reglas comunes de información personal.
                $rules = UserDataRules::names();

                if ($user->rol === 'paciente') {
                    $rules = [
                        ...$rules,
                        ...UserDataRules::patientContact(),
                    ];

                    // El documento solo se registra al completar el perfil.
                    if ($paciente === null) {
                        $rules = [
                            ...$rules,
                            ...UserDataRules::patientDocument(),
                        ];
                    }
                }

                if ($user->rol === 'profesional') {
                    $rules['telefono'] = UserDataRules::phone();
                }

                $validated = Validator::make(
                    $data,
                    $rules
                )->validate();

                // Actualizar los datos personales de la cuenta.
                $user->name = $validated['name'];
                $user->last_name = $validated['last_name'];

                if (! $user->save()) {
                    throw new RuntimeException(
                        'No fue posible actualizar el usuario.'
                    );
                }

                // Reutilizar la persistencia del perfil del paciente.
                if ($user->rol === 'paciente') {
                    $this->savePatientProfile(
                        $user,
                        $paciente,
                        $validated
                    );
                }

                // Reutilizar la persistencia del perfil profesional.
                if ($user->rol === 'profesional') {
                    $this->saveProfessionalProfile(
                        $user,
                        $profesional,
                        $validated
                    );
                }

                return $this->getProfile($user);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'profile' => 'No fue posible guardar el perfil. Verifica que el documento no esté registrado.',
            ]);
        }
    }

    /**
     * Comprobar que el usuario puede gestionar su propio perfil.
     */
    private function ensureAuthorized(User $user): void
    {
        abort_unless(
            $user->estado === 'activo'
                && $user->hasVerifiedEmail(),
            403
        );
    }

    /**
     * Persistencia compartida del perfil del paciente.
     *
     * Requiere una transacción y datos previamente validados.
     */
    public function savePatientProfile(
        User $user,
        ?Paciente $profile,
        array $data
    ): Paciente {
        if (
            DB::transactionLevel() === 0
            || $user->rol !== 'paciente'
        ) {
            throw new RuntimeException(
                'Operación de perfil de paciente no permitida.'
            );
        }

        if (
            $profile !== null
            && (string) $profile->idusuario !== (string) $user->id
        ) {
            throw new RuntimeException(
                'El perfil no pertenece al usuario.'
            );
        }

        if ($profile === null) {
            $profile = new Paciente;

            $profile->fecharegistro = now();
        }

        $profile->fill([
            'telefono' => $data['telefono'],
            'direccion' => $data['direccion'],
            'ciudad' => $data['ciudad'],
            'estadopaciente' => $user->estado === 'activo'
                ? 'Activo'
                : 'Inactivo',
        ]);

        if (array_key_exists('tipodoc', $data)) {
            $profile->tipodoc = $data['tipodoc'];
        }

        if (array_key_exists('numdoc', $data)) {
            $profile->numdoc = $data['numdoc'];
        }

        if (! $user->paciente()->save($profile)) {
            throw new RuntimeException(
                'No fue posible guardar el perfil del paciente.'
            );
        }

        return $profile;
    }

    /**
     * Persistencia compartida del perfil profesional.
     *
     * Requiere una transacción y datos previamente validados.
     */
    public function saveProfessionalProfile(
        User $user,
        ?ProfesionalSalud $profile,
        array $data
    ): ProfesionalSalud {
        if (
            DB::transactionLevel() === 0
            || $user->rol !== 'profesional'
        ) {
            throw new RuntimeException(
                'Operación de perfil profesional no permitida.'
            );
        }

        if (
            $profile !== null
            && (string) $profile->idusuario !== (string) $user->id
        ) {
            throw new RuntimeException(
                'El perfil no pertenece al usuario.'
            );
        }

        if ($profile === null) {
            $profile = new ProfesionalSalud([
                'estadoprofesionalsalud' => ProfesionalSalud::ESTADO_ACTIVO,
            ]);
        }

        $profile->telefono = $data['telefono'];

        if (array_key_exists('tipodoc', $data)) {
            $profile->tipodoc = $data['tipodoc'];
        }

        if (array_key_exists('numdoc', $data)) {
            $profile->numdoc = $data['numdoc'];
        }

        if (! $user->profesional()->save($profile)) {
            throw new RuntimeException(
                'No fue posible guardar el perfil profesional.'
            );
        }

        return $profile;
    }
}
