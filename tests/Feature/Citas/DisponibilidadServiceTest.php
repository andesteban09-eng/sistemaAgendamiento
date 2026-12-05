<?php

use App\Models\Cita;
use App\Services\Citas\DisponibilidadService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (
        ! app()->environment('testing')
        || config('database.default') !== 'sqlite'
        || DB::connection('sqlite')->getDatabaseName() !== ':memory:'
    ) {
        throw new RuntimeException(
            'Estas pruebas requieren SQLite en memoria.'
        );
    }

    Schema::connection('sqlite')->create(
        'cita',
        function (Blueprint $table) {
            $table->id('idcita');

            $table->unsignedBigInteger('idhorariodispo');

            $table->enum('estadocita', [
                Cita::ESTADO_PENDIENTE,
                Cita::ESTADO_CONFIRMADA,
                Cita::ESTADO_REALIZADA,
                Cita::ESTADO_CANCELADA,
                Cita::ESTADO_NO_ASISTIO,
            ]);
        }
    );
});

afterEach(function () {
    Schema::connection('sqlite')->dropIfExists('cita');
});

it('detects occupied schedules', function (string $estado) {
    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => $estado,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect($servicio->horarioOcupado(1))->toBeTrue();
})->with([
    Cita::ESTADO_PENDIENTE,
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('does not consider cancelled appointments as occupied', function () {
    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_CANCELADA,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect($servicio->horarioOcupado(1))->toBeFalse();
});

it('considers schedules without appointments as unoccupied', function () {
    $servicio = app(DisponibilidadService::class);

    expect($servicio->horarioOcupado(1))->toBeFalse();
});

it('detects occupation despite previous cancelled appointments', function () {
    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_CANCELADA,
    ]);

    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_CANCELADA,
    ]);

    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect($servicio->horarioOcupado(1))->toBeTrue();
});

it('can exclude the appointment being modified', function () {
    $cita = Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect(
        $servicio->horarioOcupado(
            1,
            (int) $cita->idcita
        )
    )->toBeFalse();
});

it('detects other appointments when excluding the current one', function () {
    $cita = Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    Cita::create([
        'idhorariodispo' => 1,
        'estadocita' => Cita::ESTADO_CONFIRMADA,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect(
        $servicio->horarioOcupado(
            1,
            (int) $cita->idcita
        )
    )->toBeTrue();
});

it('does not confuse appointments from different schedules', function () {
    Cita::create([
        'idhorariodispo' => 2,
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    $servicio = app(DisponibilidadService::class);

    expect($servicio->horarioOcupado(1))->toBeFalse();

    expect($servicio->horarioOcupado(2))->toBeTrue();
});
