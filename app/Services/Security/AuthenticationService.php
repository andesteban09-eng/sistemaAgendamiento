<?php

namespace App\Services\Security;

use App\Models\User;
use App\Rules\PasswordPolicy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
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

            $this->validateCredentials(
                $user,
                $password
            );

            if (! $user->hasVerifiedEmail()) {
                throw new HttpResponseException(
                    response()->json([
                        'message' => 'Debes verificar tu correo electrónico.',
                        'code' => 'EMAIL_NOT_VERIFIED',
                    ], 403)->header(
                        'Cache-Control',
                        'no-store, private'
                    )
                );
            }

            return $user->createToken(
                $deviceName,
                ['*'],
                now()->addDays(7)
            );
        });
    }

    public function attemptWeb(
        string $email,
        string $password,
        bool $remember = false
    ): bool {
        return Auth::attempt([
            'email' => $email,
            'password' => $password,
            ...$this->activeAccountConditions(),
        ], $remember);
    }

    private function activeAccountConditions(): array
    {
        return [
            'estado' => 'activo',
        ];
    }

    public function validateCredentials(
        ?User $user,
        string $password
    ): void {
        if (
            ! $user
            || ! Hash::check($password, $user->password)
            || ! $this->isActive($user)
        ) {
            throw new AuthenticationException(
                'Las credenciales proporcionadas no son correctas.'
            );
        }
    }

    private function isActive(User $user): bool
    {
        foreach ($this->activeAccountConditions() as $attribute => $value) {
            if ($user->getAttribute($attribute) !== $value) {
                return false;
            }
        }

        return true;
    }

    public function confirmPassword(
        User $user,
        string $password
    ): void {
        Validator::make(
            ['password' => $password],
            [
                'password' => PasswordPolicy::credentialsRules(),
            ]
        )->validate();

        $currentUser = $user->fresh();

        try {
            $this->validateCredentials(
                $currentUser,
                $password
            );
        } catch (AuthenticationException) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }
    }
}
