<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Services\Security\RegistrationService;
use Illuminate\Http\JsonResponse;

class RegistrationController extends Controller
{
    public function store(
        RegisterRequest $request,
        RegistrationService $registration
    ): JsonResponse {
        $registration->register(
            $request->validated()
        );

        return response()->json([
            'message' => 'La cuenta se ha creado correctamente.',
            'email_verification_required' => true,
        ], 201)->header(
            'Cache-Control',
            'no-store, private'
        );
    }
}
