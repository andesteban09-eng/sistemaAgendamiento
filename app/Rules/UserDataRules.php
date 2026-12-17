<?php

namespace App\Rules;

use App\Models\User;
use Illuminate\Validation\Rule;

final class UserDataRules
{
    public const TIPOS_DOCUMENTO = [
        'Cedula Ciudadania' => 'Cédula de Ciudadanía',
        'Tarjeta Identidad' => 'Tarjeta de Identidad',
        'Cedula Extranjeria' => 'Cédula de Extranjería',
        'Pasaporte' => 'Pasaporte',
        'Registro Civil' => 'Registro Civil',
        'Permiso Proteccion Temporal' => 'Permiso de Protección Temporal',
        'Otro' => 'Otro',
    ];

    public static function names(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
        ];
    }

    public static function email(
        bool $unique = false,
        ?User $user = null
    ): array {
        $rules = [
            'required',
            'string',
            'lowercase',
            'email',
            'max:255',
        ];

        if ($unique) {
            $rule = Rule::unique(User::class, 'email');

            if ($user !== null) {
                $rule->ignore($user->getKey());
            }

            $rules[] = $rule;
        }

        return $rules;
    }

    public static function phone(): array
    {
        return ['required', 'string', 'max:20'];
    }

    public static function patientContact(): array
    {
        return [
            'telefono' => self::phone(),
            'direccion' => ['required', 'string', 'max:150'],
            'ciudad' => ['required', 'string', 'max:60'],
        ];
    }

    public static function documentTypes(): array
    {
        return array_keys(self::TIPOS_DOCUMENTO);
    }

    public static function patientDocument(
        ?int $patientId = null
    ): array {
        return self::document(
            'paciente',
            'idpaciente',
            $patientId
        );
    }

    public static function professionalDocument(
        ?int $professionalId = null
    ): array {
        return self::document(
            'profesionalsalud',
            'idprofesionalsalud',
            $professionalId
        );
    }

    private static function document(
        string $table,
        string $primaryKey,
        ?int $profileId = null
    ): array {
        $unique = Rule::unique($table, 'numdoc');

        if ($profileId !== null) {
            $unique->ignore($profileId, $primaryKey);
        }

        return [
            'tipodoc' => [
                'required',
                'string',
                'max:40',
                Rule::in(self::documentTypes()),
            ],

            'numdoc' => [
                'required',
                'string',
                'max:45',
                $unique,
            ],
        ];
    }
}
