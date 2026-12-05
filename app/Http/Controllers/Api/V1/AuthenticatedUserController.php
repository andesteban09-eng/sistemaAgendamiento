<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AuthenticatedUserController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource(
                $request->user()
            ),
        ])->header('Cache-Control', 'no-store, private');
    }
}
