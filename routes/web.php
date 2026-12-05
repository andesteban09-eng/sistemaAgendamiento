<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\PacienteController;
use App\Http\Controllers\Admin\ProfesionalController;
use App\Http\Controllers\Admin\AuxiliarController;
use App\Http\Controllers\Admin\TipoServicioController;
use App\Http\Controllers\Admin\ServicioController;
use App\Http\Controllers\Admin\CitaController as AdminCitaController;
use App\Http\Controllers\Admin\SedeController;
use App\Http\Controllers\Auxiliar\AgendaController;
use App\Http\Controllers\Paciente\CitaController;
use App\Http\Controllers\Auxiliar\CitaController as AuxiliarCitaController;
use App\Http\Controllers\Profesional\ProfesionalDashboardController;
use App\Livewire\Actions\Logout;
use Illuminate\Http\Request;


Route::get('/', function () {
    return view('inicio');
})->name('inicio');


/*
|--------------------------------------------------------------------------
| RUTAS AUTENTICADAS
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | DASHBOARD
    |--------------------------------------------------------------------------
    |
    | DashboardController determina el dashboard según el rol.
    |
    */


    Route::get(
        'dashboard',
        [DashboardController::class, 'index']
    )->name('dashboard');


    /*
    |--------------------------------------------------------------------------
    | ADMINISTRADOR
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:administrador')->group(function () {

        /*
        |----------------------------------------------------------------------
        | PACIENTES
        |----------------------------------------------------------------------
        */

        Route::get(
            'admin/pacientes',
            [PacienteController::class, 'index']
        )->name('admin.pacientes.index');

        Route::get(
            'admin/pacientes/create',
            [PacienteController::class, 'create']
        )->name('admin.pacientes.create');

        Route::post(
            'admin/pacientes',
            [PacienteController::class, 'store']
        )->name('admin.pacientes.store');

        Route::get(
            'admin/pacientes/{paciente}/edit',
            [PacienteController::class, 'edit']
        )->name('admin.pacientes.edit');

        Route::put(
            'admin/pacientes/{paciente}',
            [PacienteController::class, 'update']
        )->name('admin.pacientes.update');

        Route::delete(
            'admin/pacientes/{paciente}',
            [PacienteController::class, 'destroy']
        )->name('admin.pacientes.destroy');

        Route::patch(
            'admin/pacientes/{paciente}/estado',
            [PacienteController::class, 'toggleEstado']
        )->name('admin.pacientes.toggleEstado');

        Route::get(
            'admin/pacientes/{paciente}',
            [PacienteController::class, 'show']
        )->name('admin.pacientes.show');

        Route::get(
            'admin/citas',
            [AdminCitaController::class, 'index']
        )->name('admin.citas.index');

        Route::get(
            'admin/citas/{cita}',
            [AdminCitaController::class, 'show']
        )->name('admin.citas.show');

        Route::get(
            'admin/citas/{cita}/edit',
            [AdminCitaController::class, 'edit']
        )->name('admin.citas.edit');

        Route::put(
            'admin/citas/{cita}',
            [AdminCitaController::class, 'update']
        )->name('admin.citas.update');

        Route::patch(
            'admin/citas/{cita}/cancelar',
            [AdminCitaController::class, 'cancelar']
        )->name('admin.citas.cancelar');



        /*
        |----------------------------------------------------------------------
        | PROFESIONALES
        |----------------------------------------------------------------------
        */

        Route::get(
            'admin/profesionales',
            [ProfesionalController::class, 'index']
        )->name('admin.profesionales.index');

        Route::get(
            'admin/profesionales/create',
            [ProfesionalController::class, 'create']
        )->name('admin.profesionales.create');

        Route::post(
            'admin/profesionales',
            [ProfesionalController::class, 'store']
        )->name('admin.profesionales.store');

        Route::get(
            'admin/profesionales/{profesional}/edit',
            [ProfesionalController::class, 'edit']
        )->name('admin.profesionales.edit');

        Route::put(
            'admin/profesionales/{profesional}',
            [ProfesionalController::class, 'update']
        )->name('admin.profesionales.update');

        Route::delete(
            'admin/profesionales/{profesional}',
            [ProfesionalController::class, 'destroy']
        )->name('admin.profesionales.destroy');

        Route::patch(
            'admin/profesionales/{profesional}/estado',
            [ProfesionalController::class, 'toggleEstado']
        )->name('admin.profesionales.toggleEstado');

        Route::patch(
            'admin/profesionales/{profesional}/estado-operativo',
            [ProfesionalController::class, 'toggleEstadoOperativo']
        )->name('admin.profesionales.toggleEstadoOperativo');

        Route::get(
            'admin/profesionales/{profesional}',
            [ProfesionalController::class, 'show']
        )->name('admin.profesionales.show');


        /*
        |----------------------------------------------------------------------
        | AUXILIARES
        |----------------------------------------------------------------------
        */

        Route::get(
            'admin/auxiliares',
            [AuxiliarController::class, 'index']
        )->name('admin.auxiliares.index');

        Route::get(
            'admin/auxiliares/create',
            [AuxiliarController::class, 'create']
        )->name('admin.auxiliares.create');

        Route::post(
            'admin/auxiliares',
            [AuxiliarController::class, 'store']
        )->name('admin.auxiliares.store');

        Route::get(
            'admin/auxiliares/{auxiliar}',
            [AuxiliarController::class, 'show']
        )->name('admin.auxiliares.show');

        Route::get(
            'admin/auxiliares/{auxiliar}/edit',
            [AuxiliarController::class, 'edit']
        )->name('admin.auxiliares.edit');

        Route::put(
            'admin/auxiliares/{auxiliar}',
            [AuxiliarController::class, 'update']
        )->name('admin.auxiliares.update');

        Route::delete(
            'admin/auxiliares/{auxiliar}',
            [AuxiliarController::class, 'destroy']
        )->name('admin.auxiliares.destroy');

        Route::patch(
            'admin/auxiliares/{auxiliar}/estado',
            [AuxiliarController::class, 'toggleEstado']
        )->name('admin.auxiliares.toggleEstado');





        /*
        |----------------------------------------------------------------------
        | TIPOS DE SERVICIO
        |----------------------------------------------------------------------
        */

        Route::get(
            'admin/tiposervicios',
            [TipoServicioController::class, 'index']
        )->name('admin.tiposervicios.index');

        Route::get(
            'admin/tiposervicios/create',
            [TipoServicioController::class, 'create']
        )->name('admin.tiposervicios.create');

        Route::post(
            'admin/tiposervicios',
            [TipoServicioController::class, 'store']
        )->name('admin.tiposervicios.store');

        Route::get(
            'admin/tiposervicios/{tipoServicio}/edit',
            [TipoServicioController::class, 'edit']
        )->name('admin.tiposervicios.edit');

        Route::put(
            'admin/tiposervicios/{tipoServicio}',
            [TipoServicioController::class, 'update']
        )->name('admin.tiposervicios.update');

        Route::patch(
            'admin/tiposervicios/{tipoServicio}/estado',
            [TipoServicioController::class, 'toggleEstado']
        )->name('admin.tiposervicios.toggleEstado');


        /*
        |----------------------------------------------------------------------
        | SERVICIOS
        |----------------------------------------------------------------------
        */

        Route::get(
            'admin/servicios',
            [ServicioController::class, 'index']
        )->name('admin.servicios.index');

        Route::get(
            'admin/servicios/create',
            [ServicioController::class, 'create']
        )->name('admin.servicios.create');

        Route::post(
            'admin/servicios',
            [ServicioController::class, 'store']
        )->name('admin.servicios.store');

        Route::get(
            'admin/servicios/{servicio}/edit',
            [ServicioController::class, 'edit']
        )->name('admin.servicios.edit');

        Route::put(
            'admin/servicios/{servicio}',
            [ServicioController::class, 'update']
        )->name('admin.servicios.update');

        Route::patch(
            'admin/servicios/{servicio}/estado',
            [ServicioController::class, 'toggleEstado']
        )->name('admin.servicios.toggleEstado');

        /*
/*
|--------------------------------------------------------------------------
| SEDES
|--------------------------------------------------------------------------
*/

        Route::get(
            'admin/sedes',
            [SedeController::class, 'index']
        )->name('admin.sedes.index');

        Route::get(
            'admin/sedes/create',
            [SedeController::class, 'create']
        )->name('admin.sedes.create');

        Route::post(
            'admin/sedes',
            [SedeController::class, 'store']
        )->name('admin.sedes.store');

        Route::get(
            'admin/sedes/{sede}/edit',
            [SedeController::class, 'edit']
        )->name('admin.sedes.edit');

        Route::put(
            'admin/sedes/{sede}',
            [SedeController::class, 'update']
        )->name('admin.sedes.update');

        Route::get(
            'admin/sedes/{sede}',
            [SedeController::class, 'show']
        )->name('admin.sedes.show');

        Route::patch(
            'admin/sedes/{sede}/estado',
            [SedeController::class, 'toggleEstado']
        )->name('admin.sedes.toggleEstado');
    });


    /*
    |--------------------------------------------------------------------------
    | AUXILIAR
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:auxiliar')->group(function () {

        Route::get(
            'auxiliar/agenda',
            [AgendaController::class, 'index']
        )->name('auxiliar.agenda.index');

        Route::get(
            'auxiliar/agenda/create',
            [AgendaController::class, 'create']
        )->name('auxiliar.agenda.create');

        Route::post(
            'auxiliar/agenda',
            [AgendaController::class, 'store']
        )->name('auxiliar.agenda.store');

        Route::delete(
            'auxiliar/agenda/{agenda}',
            [AgendaController::class, 'destroy']
        )->name('auxiliar.agenda.destroy');

        // Gestión de citas médicas del auxiliar

        Route::get(
            'auxiliar/citas',
            [AuxiliarCitaController::class, 'index']
        )->name('auxiliar.citas.index');

        Route::patch(
            'auxiliar/citas/{cita}/confirmar',
            [AuxiliarCitaController::class, 'confirmar']
        )->name('auxiliar.citas.confirmar');
    });


    /*
    |--------------------------------------------------------------------------
    | PACIENTE
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:paciente')->group(function () {

        Route::get(
            'Paciente/citas',
            [CitaController::class, 'index']
        )->name('Paciente.citas.index');

        Route::get(
            'Paciente/citas/create',
            [CitaController::class, 'create']
        )->middleware('patient.profile.complete')->name('Paciente.citas.create');

        Route::get(
            'paciente/citas/horarios/{idservicio}',
            [CitaController::class, 'horarios']
        )->middleware('patient.profile.complete')->name('Paciente.citas.horarios');

        Route::post(
            'Paciente/citas',
            [CitaController::class, 'store']
        )->middleware('patient.profile.complete')->name('Paciente.citas.store');

        Route::get(
            'Paciente/citas/{cita}/edit',
            [CitaController::class, 'edit']
        )->name('Paciente.citas.edit');

        Route::put(
            'Paciente/citas/{cita}',
            [CitaController::class, 'update']
        )->name('Paciente.citas.update');

        Route::patch(
            'paciente/citas/{cita}',
            [CitaController::class, 'cancelar']
        )->name('Paciente.citas.cancelar');

        Route::get(
            'Paciente/citas/{cita}',
            [CitaController::class, 'show']
        )->name('Paciente.citas.show');
    });

    Route::middleware('role:profesional')->group(function () {

        Route::patch(
            'profesional/citas/{cita}/realizar',
            [ProfesionalDashboardController::class, 'realizar']
        )->name('profesional.citas.realizar');
    });


    /*
    |--------------------------------------------------------------------------
    | PERFIL
    |--------------------------------------------------------------------------
    */

    Route::view(
        'profile',
        'profile'
    )->name('profile');
});

Route::middleware('auth')->group(function () {

    Route::post('logout', function (Logout $logout) {

        $logout();

        return redirect()->route('login');
    })->name('logout');
});

require __DIR__ . '/auth.php';
