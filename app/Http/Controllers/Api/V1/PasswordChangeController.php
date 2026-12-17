<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmPasswordChangeRequest;
use App\Http\Requests\Api\V1\RequestPasswordChangeRequest;
use App\Http\Requests\Api\V1\VerifyPasswordChangeRequest;
use App\Services\Security\PasswordSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class PasswordChangeController extends Controller
{
    public function request(
        RequestPasswordChangeRequest $request,
        PasswordSecurityService $service
    ): JsonResponse {
        $data = $request->validated();

        $challenge = $service->requestChange(
            $request->user(),
            $this->sessionId($request),
            $data['current_password'],
            $request->ip()
        );

        return response()->json([
            'message' => 'Hemos enviado un código de seguridad a tu correo electrónico.',

            'challenge_id' => $challenge->getKey(),

            'expires_at' => $challenge->expires_at
                ->toIso8601String(),

            'resend_after_seconds' => (int) config(
                'otp.resend_seconds'
            ),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function verify(
        VerifyPasswordChangeRequest $request,
        PasswordSecurityService $service
    ): JsonResponse {
        $data = $request->validated();

        $service->verifyChange(
            $request->user(),
            $data['challenge_id'],
            $this->sessionId($request),
            $data['otp'],
            $request->ip()
        );

        return response()->json([
            'message' => 'Código de seguridad verificado.',
            'otp_verified' => true,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function confirm(
        ConfirmPasswordChangeRequest $request,
        PasswordSecurityService $service
    ): JsonResponse {
        $data = $request->validated();

        $changed = $service->confirmChange(
            $request->user(),
            $data['challenge_id'],
            $this->sessionId($request),
            $data['current_password'],
            $data['password'],
            $data['password_confirmation'],
            $request->ip()
        );

        if (! $changed) {
            throw ValidationException::withMessages([
                'otp' => 'El código de seguridad no es válido o ha expirado. Solicita uno nuevo.',
            ]);
        }

        return response()->json([
            'message' => 'Contraseña actualizada correctamente. Inicia sesión nuevamente.',
            'password_changed' => true,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function sessionId(Request $request): string
    {
        $token = $request->user()->currentAccessToken();

        abort_unless(
            $token instanceof PersonalAccessToken,
            401
        );

        return 'api:sanctum:'.$token->getKey();
    }
}
