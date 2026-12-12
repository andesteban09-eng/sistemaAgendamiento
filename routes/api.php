<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\AuthenticatedUserController;
use App\Http\Controllers\Api\V1\Paciente\DashboardController
as PacienteDashboardController;

Route::prefix('v1')->name('api.v1.')->group(function () {

    // Endpoints públicos.

    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'service' => 'SIGAC API',
            'version' => 'v1',
        ]);
    })->middleware('throttle:api-public')
        ->name('health');

    Route::post('/tokens', [
        TokenController::class,
        'store',
    ])->middleware('throttle:api-authentication')
        ->name('tokens.store');

    // Endpoints autenticados.

    Route::middleware([
        'auth:sanctum',
        'throttle:api-authenticated',
    ])->group(function () {

        Route::delete('/tokens/current', [
            TokenController::class,
            'destroy',
        ])->name('tokens.destroy');

        // Endpoints que requieren una cuenta habilitada.

        Route::middleware('api.account.active')
            ->group(function () {

                Route::get('/me', [
                    AuthenticatedUserController::class,
                    'show',
                ])->name('me');

                // Endpoints del paciente.

                Route::prefix('paciente')
                    ->name('paciente.')
                    ->middleware('role:paciente')
                    ->group(function () {

                        Route::get('/dashboard', [
                            PacienteDashboardController::class,
                            'index',
                        ])->name('dashboard');
                    });
                // Endpoints del profesional.

                Route::prefix('profesional')
                    ->name('profesional.')
                    ->middleware('role:profesional')
                    ->group(function () {

                        // Endpoints del profesional.

                    });
            });
    });
});
