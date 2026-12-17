<?php

namespace App\Rules;

use Closure;
use Illuminate\Validation\Rules\Password;

final class PasswordPolicy
{
    public static function byteLimit(): Closure
    {
        return function ($attribute, $value, $fail): void {
            if (strlen($value) > 72) {
                $fail(
                    'La contraseña supera el límite de 72 bytes.'
                );
            }
        };
    }

    public static function credentialsRules(): array
    {
        return [
            'bail',
            'required',
            'string',
            self::byteLimit(),
        ];
    }

    public static function newPasswordRules(
        bool $required = true
    ): array {
        return [
            'bail',
            $required ? 'required' : 'nullable',
            'string',
            self::byteLimit(),
            Password::defaults(),
        ];
    }

    public static function rules(): array
    {
        return [
            ...self::newPasswordRules(),
            'confirmed',
        ];
    }
}
