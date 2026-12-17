<?php

use App\Http\Controllers\Api\V1\AuthenticatedUserController;
use App\Http\Controllers\Api\V1\DispositivoController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\NotificacionController;
use App\Http\Controllers\Api\V1\Paciente\CatalogoController;
use App\Http\Controllers\Api\V1\Paciente\CitaController;
use App\Http\Controllers\Api\V1\Paciente\DashboardController as PacienteDashboardController;
use App\Http\Controllers\Api\V1\Paciente\DisponibilidadController;
use App\Http\Controllers\Api\V1\PasswordChangeController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\Profesional\AgendaController as ProfesionalAgendaController;
use App\Http\Controllers\Api\V1\Profesional\CitaController as ProfesionalCitaController;
use App\Http\Controllers\Api\V1\Profesional\DashboardController as ProfesionalDashboardController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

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

    Route::post(
        '/register',
        [RegistrationController::class, 'store']
    )
        ->middleware('throttle:api-registration')
        ->name('register');

    Route::prefix('email/verification')
        ->name('email.verification.')
        ->group(function () {
            Route::post('/request', [
                EmailVerificationController::class,
                'request',
            ])
                ->middleware('throttle:api-authentication')
                ->name('request');

            Route::post('/verify', [
                EmailVerificationController::class,
                'verify',
            ])
                ->middleware('throttle:api-public')
                ->name('verify');
        });

    Route::prefix('password/reset')
        ->name('password.reset.')
        ->group(function () {
            Route::post('/request', [
                PasswordResetController::class,
                'request',
            ])
                ->middleware('throttle:api-authentication')
                ->name('request');

            Route::post('/verify', [
                PasswordResetController::class,
                'verify',
            ])
                ->middleware('throttle:api-public')
                ->name('verify');

            Route::post('/confirm', [
                PasswordResetController::class,
                'confirm',
            ])
                ->middleware('throttle:api-public')
                ->name('confirm');
        });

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
                Route::middleware('role:paciente,profesional')
                    ->group(function () {
                        Route::put(
                            '/dispositivos/actual',
                            [DispositivoController::class, 'update']
                        )->name('dispositivos.update');

                        Route::delete(
                            '/dispositivos/actual',
                            [DispositivoController::class, 'destroy']
                        )->name('dispositivos.destroy');

                        Route::prefix('notificaciones')
                            ->name('notificaciones.')
                            ->group(function () {
                                Route::get('/', [
                                    NotificacionController::class,
                                    'index',
                                ])->name('index');

                                Route::get('/no-leidas', [
                                    NotificacionController::class,
                                    'noLeidas',
                                ])->name('no-leidas');

                                Route::patch('/leer-todas', [
                                    NotificacionController::class,
                                    'leerTodas',
                                ])->name('leer-todas');

                                Route::patch('/{id}/leer', [
                                    NotificacionController::class,
                                    'leer',
                                ])->whereUuid('id')
                                    ->name('leer');
                            });
                    });
                // Endpoints de perfil personal.

                Route::prefix('profile')
                    ->name('profile.')
                    ->middleware('role:paciente,profesional')
                    ->group(function () {
                        Route::get('/', [
                            ProfileController::class,
                            'show',
                        ])->name('show');

                        Route::put('/', [
                            ProfileController::class,
                            'update',
                        ])->name('update');

                        Route::get('/document-types', [
                            ProfileController::class,
                            'documentTypes',
                        ])->name('document-types');
                    });

                // Endpoints del paciente.

                Route::prefix('paciente')
                    ->name('paciente.')
                    ->middleware('role:paciente')
                    ->group(function () {

                        Route::get('/dashboard', [
                            PacienteDashboardController::class,
                            'index',
                        ])->name('dashboard');

                        // Endpoints de agendamiento.

                        Route::middleware('patient.profile.complete')
                            ->group(function () {

                                Route::get('/tipos-servicio', [
                                    CatalogoController::class,
                                    'tipos',
                                ])->name('tipos-servicio.index');

                                Route::get(
                                    '/tipos-servicio/{idtiposervicio}/servicios',
                                    [
                                        CatalogoController::class,
                                        'servicios',
                                    ]
                                )
                                    ->whereNumber('idtiposervicio')
                                    ->name('tipos-servicio.servicios.index');
                                Route::get(
                                    '/servicios/{idservicio}/disponibilidad',
                                    [
                                        DisponibilidadController::class,
                                        'index',
                                    ]
                                )
                                    ->whereNumber('idservicio')
                                    ->name('servicios.disponibilidad.index');

                                Route::post(
                                    '/citas',
                                    [CitaController::class, 'store']
                                )->name('citas.store');

                                Route::get('/citas', [
                                    CitaController::class,
                                    'index',
                                ])->name('citas.index');

                                Route::get('/citas/{idcita}', [
                                    CitaController::class,
                                    'show',
                                ])->whereNumber('idcita')
                                    ->name('citas.show');

                                Route::get('/citas/{idcita}/disponibilidad', [
                                    DisponibilidadController::class,
                                    'reprogramacion',
                                ])->whereNumber('idcita')
                                    ->name('citas.disponibilidad');

                                Route::patch('/citas/{idcita}', [
                                    CitaController::class,
                                    'update',
                                ])->whereNumber('idcita')
                                    ->name('citas.update');

                                Route::patch('/citas/{idcita}/cancelar', [
                                    CitaController::class,
                                    'cancelar',
                                ])->whereNumber('idcita')
                                    ->name('citas.cancelar');
                            });
                    });
                // Endpoints del profesional.

                Route::prefix('profesional')
                    ->name('profesional.')
                    ->middleware('role:profesional')
                    ->group(function () {

                        Route::get('/dashboard', [
                            ProfesionalDashboardController::class,
                            'index',
                        ])->name('dashboard');

                        Route::get('/agenda', [
                            ProfesionalAgendaController::class,
                            'index',
                        ])->name('agenda.index');

                        Route::get('/citas', [
                            ProfesionalCitaController::class,
                            'index',
                        ])->name('citas.index');

                        Route::get('/citas/{idcita}', [
                            ProfesionalCitaController::class,
                            'show',
                        ])->whereNumber('idcita')
                            ->name('citas.show');

                        Route::patch('/citas/{idcita}/realizar', [
                            ProfesionalCitaController::class,
                            'realizar',
                        ])->whereNumber('idcita')
                            ->name('citas.realizar');
                    });

                Route::prefix('password/change')
                    ->name('password.change.')
                    ->group(function () {
                        Route::post('/request', [
                            PasswordChangeController::class,
                            'request',
                        ])->name('request');

                        Route::post('/verify', [
                            PasswordChangeController::class,
                            'verify',
                        ])->name('verify');

                        Route::post('/confirm', [
                            PasswordChangeController::class,
                            'confirm',
                        ])->name('confirm');
                    });
            });
    });
});
