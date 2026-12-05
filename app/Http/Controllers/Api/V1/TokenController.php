<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTokenRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\Security\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Auth\AuthenticationException;
use Laravel\Sanctum\PersonalAccessToken;

class TokenController extends Controller
{
    public function __construct(
        private readonly AuthenticationService $authenticationService
    ) {}

    public function store(
        StoreTokenRequest $request
    ): JsonResponse {
        $data = $request->validated();

        $token = $this->authenticationService->issueToken(
            $data['email'],
            $data['password'],
            $data['device_name']
        );

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'expires_at' => $token->accessToken
                ->expires_at
                ->toISOString(),
            'user' => new UserResource(
                $token->accessToken->tokenable
            ),
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if (
            ! $request->bearerToken()
            || ! ($token instanceof PersonalAccessToken)
        ) {
            throw new AuthenticationException(
                'Se requiere un token de acceso válido.'
            );
        }

        $token->delete();

        return response()->noContent();
    }
}
