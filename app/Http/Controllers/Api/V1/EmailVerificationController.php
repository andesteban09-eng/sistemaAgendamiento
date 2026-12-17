<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RequestEmailVerificationRequest;
use App\Http\Requests\Api\V1\VerifyEmailRequest;
use App\Services\Security\EmailVerificationService;
use Illuminate\Http\JsonResponse;

class EmailVerificationController extends Controller
{
    public function request(
        RequestEmailVerificationRequest $request,
        EmailVerificationService $verification
    ): JsonResponse {
        $data = $request->validated();

        $challenge = $verification->issueWithCredentials(
            $data['email'],
            $data['password'],
            $request->ip()
        );

        return response()->json([
            'message' => 'Hemos enviado un código de seguridad a tu correo.',
            ...$challenge,
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function verify(
        VerifyEmailRequest $request,
        EmailVerificationService $verification
    ): JsonResponse {
        $data = $request->validated();

        $verification->verifyWithToken(
            $data['challenge_id'],
            $data['verification_token'],
            $data['otp'],
            $request->ip()
        );

        return response()->json([
            'message' => 'Tu correo electrónico ha sido verificado correctamente.',
            'email_verified' => true,
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
