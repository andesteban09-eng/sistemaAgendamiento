<?php

namespace App\Services\Security;

use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Rules\UserDataRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegistrationService
{
    public function __construct(
        private readonly AccountSecurityService $accounts
    ) {}

    public function register(array $data): User
    {
        $validated = Validator::make(
            $data,
            [
                ...UserDataRules::names(),

                'email' => UserDataRules::email(
                    unique: true
                ),

                'password' => PasswordPolicy::rules(),
            ],
        )->validate();

        try {
            return DB::transaction(
                fn () => $this->accounts->createAccount(
                    $validated,
                    'paciente'
                ),
                3
            );
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'email' => 'El correo electrónico ya está registrado.',
            ]);
        }
    }
}
