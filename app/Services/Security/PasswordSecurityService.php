<?php

namespace App\Services\Security;

use App\Models\OtpChallenge;
use App\Models\User;
use App\Rules\PasswordPolicy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PasswordSecurityService
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly CredentialRevocationService $credentials
    ) {}

    public function verifyEmail(
        User $user,
        string $challengeId,
        string $sessionId
    ): bool {
        return $this->otpService->consume(
            $user,
            $challengeId,
            OtpChallenge::PURPOSE_EMAIL_VERIFICATION,
            $sessionId,
            function (User $lockedUser): void {
                if ($lockedUser->email_verified_at !== null) {
                    throw ValidationException::withMessages([
                        'otp' => 'El correo ya se encuentra verificado.',
                    ]);
                }

                $lockedUser->email_verified_at = now();

                if (! $lockedUser->save()) {
                    throw new RuntimeException(
                        'No fue posible verificar el correo.'
                    );
                }
            }
        );
    }

    public function resetPassword(
        User $user,
        string $challengeId,
        string $sessionId,
        string $password,
        string $passwordConfirmation
    ): bool {
        $this->validatePassword(
            $password,
            $passwordConfirmation
        );

        return $this->otpService->consume(
            $user,
            $challengeId,
            OtpChallenge::PURPOSE_PASSWORD_RESET,
            $sessionId,
            function (User $lockedUser) use ($password): void {
                $this->replacePassword(
                    $lockedUser,
                    $password
                );
            }
        );
    }

    public function changePassword(
        User $user,
        string $challengeId,
        string $sessionId,
        string $currentPassword,
        string $password,
        string $passwordConfirmation
    ): bool {
        $this->validateCurrentPassword($currentPassword);

        $this->validatePassword(
            $password,
            $passwordConfirmation
        );

        return $this->otpService->consume(
            $user,
            $challengeId,
            OtpChallenge::PURPOSE_PASSWORD_CHANGE,
            $sessionId,
            function (User $lockedUser) use (
                $currentPassword,
                $password
            ): void {
                $this->ensureCurrentPassword(
                    $lockedUser,
                    $currentPassword
                );

                $this->replacePassword(
                    $lockedUser,
                    $password
                );
            }
        );
    }

    private function validatePassword(
        string $password,
        string $passwordConfirmation
    ): void {
        Validator::make(
            [
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'password' => PasswordPolicy::rules(),
            ]
        )->validate();
    }

    private function replacePassword(
        User $user,
        string $password
    ): void {
        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'La nueva contraseña debe ser diferente de la actual.',
            ]);
        }

        $user->password = Hash::make($password);

        if (! $user->save()) {
            throw new RuntimeException(
                'No fue posible actualizar las credenciales.'
            );
        }

        $this->credentials->revoke($user);
    }

    public function requestChange(
        User $user,
        string $sessionId,
        string $currentPassword,
        string $ip
    ): OtpChallenge {
        $this->otpService->ensureCanRequestFromIp($ip);

        $this->validateCurrentPassword($currentPassword);

        return $this->otpService->issue(
            $user,
            OtpChallenge::PURPOSE_PASSWORD_CHANGE,
            $sessionId,
            function (User $lockedUser) use (
                $currentPassword
            ): void {
                $this->ensureCurrentPassword(
                    $lockedUser,
                    $currentPassword
                );
            }
        );
    }

    private function validateCurrentPassword(
        string $currentPassword
    ): void {
        Validator::make(
            ['current_password' => $currentPassword],
            [
                'current_password' => PasswordPolicy::credentialsRules(),
            ]
        )->validate();
    }

    private function ensureCurrentPassword(
        User $user,
        string $currentPassword
    ): void {
        if (! Hash::check(
            $currentPassword,
            $user->password
        )) {
            throw ValidationException::withMessages([
                'current_password' => 'La contraseña actual no es correcta.',
            ]);
        }
    }

    public function verifyPasswordOtp(
        User $user,
        string $challengeId,
        string $purpose,
        string $sessionId,
        string $code,
        string $ip
    ): void {
        if (! in_array($purpose, [
            OtpChallenge::PURPOSE_PASSWORD_RESET,
            OtpChallenge::PURPOSE_PASSWORD_CHANGE,
        ], true)) {
            throw new \InvalidArgumentException(
                'El propósito del OTP no es válido.'
            );
        }

        $this->otpService->prepareVerification($code, $ip);

        $verified = $this->otpService->verify(
            $user,
            $challengeId,
            $purpose,
            $sessionId,
            $code
        );

        if (! $verified) {
            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }
    }

    public function requestRecovery(
        string $email,
        string $sessionId,
        string $ip
    ): ?OtpChallenge {
        $this->otpService->ensureCanRequestFromIp($ip);

        $email = Str::lower(trim($email));

        $user = User::query()
            ->where('email', $email)
            ->where('estado', 'activo')
            ->whereNotNull('email_verified_at')
            ->first();

        if ($user === null) {
            return null;
        }

        try {
            return $this->otpService->issue(
                $user,
                OtpChallenge::PURPOSE_PASSWORD_RESET,
                $sessionId,
                function (User $lockedUser) use ($email): void {
                    if ($lockedUser->email !== $email) {
                        throw ValidationException::withMessages([
                            'otp' => 'La operación no está disponible.',
                        ]);
                    }
                }
            );
        } catch (ValidationException|ModelNotFoundException) {
            return null;
        }
    }

    public function requestRecoveryWithToken(
        string $email,
        string $ip,
        ?string $previousChallengeId = null,
        ?string $previousRecoveryToken = null
    ): array {
        $email = Str::lower(trim($email));

        $recoveryToken = bin2hex(random_bytes(32));

        $challenge = $this->requestRecovery(
            $email,
            $recoveryToken,
            $ip
        );

        if (
            $challenge === null
            && $previousChallengeId !== null
            && $previousRecoveryToken !== null
        ) {
            $challenge = $this->findPendingRecovery(
                $email,
                $previousChallengeId,
                $previousRecoveryToken
            );

            if ($challenge !== null) {
                $recoveryToken = $previousRecoveryToken;
            }
        }

        return [
            'challenge_id' => $challenge?->getKey()
                ?? (string) Str::uuid(),

            'recovery_token' => $recoveryToken,

            'expires_at' => (
                $challenge?->expires_at
                ?? now()->addMinutes(
                    config('otp.expiration_minutes')
                )
            )->toIso8601String(),

            'resend_after_seconds' => (int) config(
                'otp.resend_seconds'
            ),
        ];
    }

    private function findRecoveryUser(
        string $challengeId
    ): ?User {
        if (! Str::isUuid($challengeId)) {
            return null;
        }

        $challenge = OtpChallenge::query()
            ->whereKey($challengeId)
            ->where(
                'purpose',
                OtpChallenge::PURPOSE_PASSWORD_RESET
            )
            ->first();

        return $challenge?->user;
    }

    public function verifyRecovery(
        string $challengeId,
        string $sessionId,
        string $code,
        string $ip
    ): void {
        $user = $this->findRecoveryUser(
            $challengeId
        );

        if ($user === null) {
            $this->otpService->prepareVerification(
                $code,
                $ip
            );

            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }

        try {
            $this->verifyPasswordOtp(
                $user,
                $challengeId,
                OtpChallenge::PURPOSE_PASSWORD_RESET,
                $sessionId,
                $code,
                $ip
            );
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }
    }

    public function confirmRecovery(
        string $challengeId,
        string $sessionId,
        string $password,
        string $passwordConfirmation
    ): bool {
        $user = $this->findRecoveryUser(
            $challengeId
        );

        if ($user === null) {
            return false;
        }

        try {
            return $this->resetPassword(
                $user,
                $challengeId,
                $sessionId,
                $password,
                $passwordConfirmation
            );
        } catch (ModelNotFoundException) {
            return false;
        }
    }

    public function revokeRecovery(
        string $challengeId,
        string $sessionId
    ): bool {
        $user = $this->findRecoveryUser(
            $challengeId
        );

        if ($user === null) {
            return false;
        }

        try {
            return $this->otpService->revoke(
                $user,
                $challengeId,
                OtpChallenge::PURPOSE_PASSWORD_RESET,
                $sessionId
            );
        } catch (ModelNotFoundException) {
            return false;
        }
    }

    public function verifyChange(
        User $user,
        string $challengeId,
        string $sessionId,
        string $code,
        string $ip
    ): void {
        if (! Str::isUuid($challengeId)) {
            $this->otpService->prepareVerification(
                $code,
                $ip
            );

            throw ValidationException::withMessages([
                'otp' => 'Solicita un nuevo código de seguridad.',
            ]);
        }

        $this->verifyPasswordOtp(
            $user,
            $challengeId,
            OtpChallenge::PURPOSE_PASSWORD_CHANGE,
            $sessionId,
            $code,
            $ip
        );
    }

    public function confirmChange(
        User $user,
        string $challengeId,
        string $sessionId,
        string $currentPassword,
        string $password,
        string $passwordConfirmation,
        string $ip
    ): bool {
        $this->otpService->ensureCanVerifyFromIp($ip);

        if (! Str::isUuid($challengeId)) {
            return false;
        }

        return $this->changePassword(
            $user,
            $challengeId,
            $sessionId,
            $currentPassword,
            $password,
            $passwordConfirmation
        );
    }

    public function revokeChange(
        User $user,
        string $challengeId,
        string $sessionId
    ): bool {
        if (! Str::isUuid($challengeId)) {
            return false;
        }

        return $this->otpService->revoke(
            $user,
            $challengeId,
            OtpChallenge::PURPOSE_PASSWORD_CHANGE,
            $sessionId
        );
    }

    public function findPendingRecovery(
        string $email,
        string $challengeId,
        string $sessionId
    ): ?OtpChallenge {
        $email = Str::lower(trim($email));

        $user = $this->findRecoveryUser($challengeId);

        if ($user === null || $user->email !== $email) {
            return null;
        }

        try {
            return $this->otpService->findVerifiableChallenge(
                $user,
                $challengeId,
                OtpChallenge::PURPOSE_PASSWORD_RESET,
                $sessionId
            );
        } catch (ValidationException|ModelNotFoundException) {
            return null;
        }
    }
}
