<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\ProfileResource;
use App\Rules\UserDataRules;
use App\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(
        Request $request,
        ProfileService $profiles
    ): JsonResponse {
        $usuario = $profiles->getProfile(
            $request->user()
        );

        return response()
            ->json(new ProfileResource($usuario))
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(
        UpdateProfileRequest $request,
        ProfileService $profiles
    ): JsonResponse {
        $usuario = $profiles->update(
            $request->user(),
            $request->validated()
        );

        return response()
            ->json(new ProfileResource($usuario))
            ->header('Cache-Control', 'no-store, private');
    }

    public function documentTypes(): JsonResponse
    {
        $tipos = [];

        foreach (
            UserDataRules::TIPOS_DOCUMENTO as $valor => $etiqueta
        ) {
            $tipos[] = [
                'value' => $valor,
                'label' => $etiqueta,
            ];
        }

        return response()
            ->json([
                'tipos_documento' => $tipos,
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
