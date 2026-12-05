<?php

namespace App\Services\Profile;

use App\Models\Paciente;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProfileService
{
    public const TIPOS_DOCUMENTO = [
        'Cedula Ciudadania',
        'Tarjeta Identidad',
        'Cedula Extranjeria',
        'Pasaporte',
        'Registro Civil',
        'Permiso Proteccion Temporal',
        'Otro',
    ];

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
                $user = User::query()
                    ->lockForUpdate()
                    ->findOrFail($user->getKey());

                $this->ensureAuthorized($user);

                $paciente = null;
                $profesional = null;

                if ($user->rol === 'paciente') {
                    $paciente = $user->paciente()
                        ->lockForUpdate()
                        ->first();
                }

                if ($user->rol === 'profesional') {
                    $profesional = $user->profesional()
                        ->lockForUpdate()
                        ->first();

                    if ($profesional === null) {
                        throw ValidationException::withMessages([
                            'profile' => 'No existe un perfil profesional asociado.',
                        ]);
                    }
                }

                $rules = [
                    'name' => ['required', 'string', 'max:255'],
                    'last_name' => ['required', 'string', 'max:255'],
                ];

                if (in_array(
                    $user->rol,
                    ['paciente', 'profesional'],
                    true
                )) {
                    $rules['telefono'] = [
                        'required',
                        'string',
                        'max:20',
                    ];
                }

                if ($user->rol === 'paciente') {
                    $rules['direccion'] = [
                        'required',
                        'string',
                        'max:150',
                    ];

                    $rules['ciudad'] = [
                        'required',
                        'string',
                        'max:60',
                    ];

                    if ($paciente === null) {
                        $rules['tipodoc'] = [
                            'required',
                            'string',
                            Rule::in(self::TIPOS_DOCUMENTO),
                        ];

                        $rules['numdoc'] = [
                            'required',
                            'string',
                            'max:45',
                            Rule::unique('paciente', 'numdoc'),
                        ];
                    }
                }

                $validated = Validator::make(
                    $data,
                    $rules
                )->validate();

                $user->name = $validated['name'];
                $user->last_name = $validated['last_name'];

                if (!$user->save()) {
                    throw new RuntimeException(
                        'No fue posible actualizar el usuario.'
                    );
                }

                if ($user->rol === 'paciente') {
                    if ($paciente === null) {
                        $paciente = new Paciente();

                        $paciente->tipodoc = $validated['tipodoc'];
                        $paciente->numdoc = $validated['numdoc'];
                        $paciente->fecharegistro = now();
                        $paciente->estadopaciente = 'Activo';
                    }

                    $paciente->telefono = $validated['telefono'];
                    $paciente->direccion = $validated['direccion'];
                    $paciente->ciudad = $validated['ciudad'];

                    if (!$user->paciente()->save($paciente)) {
                        throw new RuntimeException(
                            'No fue posible guardar el perfil del paciente.'
                        );
                    }
                }

                if ($user->rol === 'profesional') {
                    $profesional->telefono = $validated['telefono'];

                    if (!$profesional->save()) {
                        throw new RuntimeException(
                            'No fue posible actualizar el profesional.'
                        );
                    }
                }

                return $this->getProfile($user);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'profile' => 'No fue posible guardar el perfil. Verifica que el documento no esté registrado.',
            ]);
        }
    }

    private function ensureAuthorized(User $user): void
    {
        abort_unless(
            $user->estado === 'activo'
                && $user->hasVerifiedEmail(),
            403
        );
    }
}
