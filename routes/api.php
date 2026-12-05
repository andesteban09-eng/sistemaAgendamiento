<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\AuthenticatedUserController;

Route::prefix('v1')->name('api.v1.')->group(function () {

    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'service' => 'SIGAC API',
            'version' => 'v1',
        ]);
    })->middleware('throttle:api-public')
        ->name('health');

    Route::post('/tokens', [TokenController::class, 'store'])
        ->middleware('throttle:api-authentication')
        ->name('tokens.store');

    Route::middleware([
        'auth:sanctum',
        'throttle:api-authenticated',
    ])->group(function () {

        Route::delete('/tokens/current', [
            TokenController::class,
            'destroy',
        ])->name('tokens.destroy');

        Route::middleware('api.account.active')->group(function () {

            Route::get('/me', [
                AuthenticatedUserController::class,
                'show',
            ])->name('me');
        });
    });
});
