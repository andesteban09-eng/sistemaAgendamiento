<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmPasswordResetRequest;
use App\Http\Requests\Api\V1\RequestPasswordResetRequest;
use App\Http\Requests\Api\V1\VerifyPasswordResetRequest;
use App\Services\Security\PasswordSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function request(
        RequestPasswordResetRequest $request,
        PasswordSecurityService $passwordSecurityService
    ): JsonResponse {
        $data = $request->validated();

        $challenge = $passwordSecurityService
            ->requestRecoveryWithToken(
                $data['email'],
                $request->ip(),
                $data['challenge_id'] ?? null,
                $data['recovery_token'] ?? null
            );

        return response()->json([
            'message' => 'Si la cuenta está habilitada, recibirás un código de seguridad.',
            ...$challenge,
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function verify(
        VerifyPasswordResetRequest $request,
        PasswordSecurityService $security
    ): JsonResponse {
        $data = $request->validated();

        $security->verifyRecovery(
            $data['challenge_id'],
            $data['recovery_token'],
            $data['otp'],
            $request->ip()
        );

        return response()->json([
            'message' => 'Código verificado correctamente.',
            'otp_verified' => true,
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function confirm(
        ConfirmPasswordResetRequest $request,
        PasswordSecurityService $security
    ): JsonResponse {
        $data = $request->validated();

        $completed = $security->confirmRecovery(
            $data['challenge_id'],
            $data['recovery_token'],
            $data['password'],
            $data['password_confirmation']
        );

        if (! $completed) {
            throw ValidationException::withMessages([
                'otp' => 'La solicitud no es válida o ha expirado.',
            ]);
        }

        return response()->json([
            'message' => 'Tu contraseña ha sido actualizada correctamente.',
            'password_reset' => true,
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
