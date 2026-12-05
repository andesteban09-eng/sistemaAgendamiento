<?php

use App\Models\Cita;
use App\Services\Citas\InasistenciaCitasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (
        ! app()->environment('testing')
        || config('database.default') !== 'sqlite'
        || DB::connection()->getDatabaseName() !== ':memory:'
    ) {
        throw new RuntimeException(
            'Estas pruebas requieren SQLite en memoria.'
        );
    }

    Schema::create('cita', function (Blueprint $table) {
        $table->id('idcita');

        $table->dateTime('fechacita');

        $table->enum('estadocita', [
            'Pendiente',
            'Confirmada',
            'Realizada',
            'Cancelada',
            'NoAsistio',
        ])->default('Pendiente');
    });

    $this->travelTo(
        now('America/Bogota')
            ->setDate(2026, 12, 2)
            ->setTime(15, 0, 0)
    );

    $this->servicio = app(
        InasistenciaCitasService::class
    );
});

afterEach(function () {
    $this->travelBack();
});

test('a future appointment remains pending', function () {
    $cita = Cita::create([
        'fechacita' => now('America/Bogota')->addSecond(),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    expect($this->servicio->registrar($cita))
        ->toBeFalse();

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);
});

test('an appointment expires exactly at its scheduled time', function () {
    $cita = Cita::create([
        'fechacita' => now('America/Bogota'),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    expect($this->servicio->registrar($cita))
        ->toBeTrue();

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO);
});

test('an expired pending appointment becomes a no show', function () {
    $cita = Cita::create([
        'fechacita' => now('America/Bogota')->subMinute(),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    expect($this->servicio->registrar($cita))
        ->toBeTrue();

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO);
});

test('the service preserves non pending appointments', function (
    string $estado
) {
    $cita = Cita::create([
        'fechacita' => now('America/Bogota')->subHour(),
        'estadocita' => $estado,
    ]);

    expect($this->servicio->registrar($cita))
        ->toBeFalse();

    expect($cita->fresh()->estadocita)
        ->toBe($estado);
})->with([
    'Confirmada',
    'Realizada',
    'Cancelada',
    'NoAsistio',
]);

test('the command processes only expired pending appointments', function () {
    $vencida = Cita::create([
        'fechacita' => now('America/Bogota')->subMinute(),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    $futura = Cita::create([
        'fechacita' => now('America/Bogota')->addHour(),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    $this->artisan('sigac:citas-inasistencias')
        ->assertSuccessful();

    expect($vencida->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO);

    expect($futura->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);
});

test('processing expired appointments is idempotent', function () {
    Cita::create([
        'fechacita' => now('America/Bogota')->subMinute(),
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);

    expect($this->servicio->procesarVencidas())
        ->toBe(1);

    expect($this->servicio->procesarVencidas())
        ->toBe(0);
});
