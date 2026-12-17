<?php

namespace App\Services\Security;

use App\Models\OtpChallenge;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailVerificationService
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly PasswordSecurityService $passwordSecurity,
        private readonly AuthenticationService $authentication
    ) {}

    public function issue(
        User $user,
        string $sessionId,
        string $ip,
        ?Closure $authorize = null
    ): OtpChallenge {
        $this->otpService->ensureCanRequestFromIp($ip);

        return $this->issueChallenge(
            $user,
            $sessionId,
            $authorize
        );
    }

    private function issueChallenge(
        User $user,
        string $sessionId,
        ?Closure $authorize = null
    ): OtpChallenge {
        return $this->otpService->issue(
            $user,
            OtpChallenge::PURPOSE_EMAIL_VERIFICATION,
            $sessionId,
            function (User $lockedUser) use ($authorize): void {
                if ($authorize !== null) {
                    $authorize($lockedUser);
                }

                $this->ensurePendingVerification($lockedUser);
            }
        );
    }

    public function verify(
        User $user,
        string $challengeId,
        string $sessionId,
        string $code,
        string $ip
    ): void {
        $this->otpService->prepareVerification($code, $ip);
        if (! Str::isUuid($challengeId)) {
            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }
        $completed = DB::transaction(function () use (
            $user,
            $challengeId,
            $sessionId,
            $code
        ): bool {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedUser->estado !== 'activo'
                || $lockedUser->hasVerifiedEmail()
            ) {
                return false;
            }

            $verified = $this->otpService->verify(
                $lockedUser,
                $challengeId,
                OtpChallenge::PURPOSE_EMAIL_VERIFICATION,
                $sessionId,
                $code
            );

            if (! $verified) {
                return false;
            }

            $consumed = $this->passwordSecurity->verifyEmail(
                $lockedUser,
                $challengeId,
                $sessionId
            );

            if (! $consumed) {
                throw ValidationException::withMessages([
                    'otp' => 'No fue posible completar la verificación. Solicita otro código.',
                ]);
            }

            return true;
        }, 3);

        if (! $completed) {
            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }
    }

    private function ensurePendingVerification(
        User $user
    ): void {
        if ($user->estado !== 'activo') {
            throw ValidationException::withMessages([
                'otp' => 'La operación no está disponible.',
            ]);
        }

        if ($user->email_verified_at !== null) {
            throw ValidationException::withMessages([
                'otp' => 'El correo ya se encuentra verificado.',
            ]);
        }
    }

    public function issueWithCredentials(
        string $email,
        string $password,
        string $ip
    ): array {
        $this->otpService->ensureCanRequestFromIp($ip);

        $user = User::query()
            ->where('email', $email)
            ->first();

        if ($user === null) {
            throw new AuthenticationException(
                'Las credenciales proporcionadas no son correctas.'
            );
        }

        $verificationToken = bin2hex(
            random_bytes(32)
        );

        $challenge = $this->issueChallenge(
            $user,
            $verificationToken,
            function (User $lockedUser) use (
                $email,
                $password
            ): void {
                if ($lockedUser->email !== $email) {
                    throw new AuthenticationException(
                        'Las credenciales proporcionadas no son correctas.'
                    );
                }

                $this->authentication->validateCredentials(
                    $lockedUser,
                    $password
                );
            }
        );

        return [
            'challenge_id' => $challenge->getKey(),
            'verification_token' => $verificationToken,
            'expires_at' => $challenge->expires_at->toIso8601String(),
            'resend_after_seconds' => (int) config(
                'otp.resend_seconds'
            ),
        ];
    }

    public function verifyWithToken(
        string $challengeId,
        string $verificationToken,
        string $code,
        string $ip
    ): void {
        $challenge = OtpChallenge::query()
            ->whereKey($challengeId)
            ->where(
                'purpose',
                OtpChallenge::PURPOSE_EMAIL_VERIFICATION
            )
            ->first();

        $user = $challenge?->user;

        if ($user === null) {
            $this->otpService->prepareVerification($code, $ip);

            throw ValidationException::withMessages([
                'otp' => 'El código no es válido o ha expirado.',
            ]);
        }

        $this->verify(
            $user,
            $challengeId,
            $verificationToken,
            $code,
            $ip
        );
    }
}
