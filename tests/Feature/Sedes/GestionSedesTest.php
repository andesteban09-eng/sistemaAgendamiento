<?php

use App\Models\Cita;
use App\Models\Sede;
use App\Services\Sedes\GestionSedesService;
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

    Schema::create('sede', function (Blueprint $table) {
        $table->id('idsede');
        $table->string('nombre', 80);
        $table->string('ciudad', 100);
        $table->string('direccion', 60);
        $table->string('detalles', 150);

        $table->enum('estadosede', [
            'Activo',
            'Inactivo',
            'Pendiente',
        ])->default('Activo');
    });

    Schema::create('agenda', function (Blueprint $table) {
        $table->id('idhorariodispo');

        $table->foreignId('idsede')
            ->constrained('sede', 'idsede');
    });

    Schema::create('cita', function (Blueprint $table) {
        $table->id('idcita');

        $table->foreignId('idhorariodispo')
            ->constrained('agenda', 'idhorariodispo');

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

    $this->servicio = app(GestionSedesService::class);

    $this->sede = Sede::create([
        'nombre' => 'Sede de pruebas',
        'ciudad' => 'Tunja',
        'direccion' => 'Dirección de pruebas',
        'detalles' => 'Sede para pruebas automatizadas',
        'estadosede' => Sede::ESTADO_ACTIVO,
    ]);
});

afterEach(function () {
    $this->travelBack();
});

function crearCitaParaSede(
    Sede $sede,
    $fecha,
    string $estado = Cita::ESTADO_PENDIENTE
): Cita {
    $idhorariodispo = DB::table('agenda')->insertGetId([
        'idsede' => $sede->idsede,
    ], 'idhorariodispo');

    return Cita::create([
        'idhorariodispo' => $idhorariodispo,
        'fechacita' => $fecha,
        'estadocita' => $estado,
    ]);
}

test('a sede without appointments can be deactivated', function () {
    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_INACTIVO);
});

test('an appointment within 24 hours blocks deactivation', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addHours(23)
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_PENDIENTE);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_PENDIENTE);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);
});

test('an appointment exactly 24 hours away can be cancelled', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addHours(24)
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA);
});

test('future cancellable appointments are cancelled on deactivation', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addDays(3)
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA);
});

test('confirmed appointments block deactivation', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->subHour(),
        Cita::ESTADO_CONFIRMADA
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_PENDIENTE);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CONFIRMADA);
});

test('cancellable appointments remain pending while blockers exist', function () {
    $bloqueante = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addHour()
    );

    $cancelable = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addDays(3)
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_PENDIENTE);

    expect($bloqueante->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);

    expect($cancelable->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);
});

test('expired pending appointments become no shows during deactivation', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->subMinute()
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO);
});

test('historical appointments are preserved', function (string $estado) {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->subDays(2),
        $estado
    );

    $resultado = $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($resultado)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe($estado);
})->with([
    'Realizada',
    'Cancelada',
    'NoAsistio',
]);

test('a pending sede is deactivated when its blockers are resolved', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addHour(),
        Cita::ESTADO_CONFIRMADA
    );

    $futura = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addDays(3)
    );

    $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_PENDIENTE);

    $this->travel(2)->hours();

    $cita->update([
        'estadocita' => Cita::ESTADO_REALIZADA,
    ]);

    expect($this->servicio->procesarPendientes())
        ->toBe(1);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_INACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_REALIZADA);

    expect($futura->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA);
});

test('a pending deactivation request can be withdrawn', function () {
    crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addHour()
    );

    $this->servicio
        ->solicitarDesactivacion($this->sede);

    $this->servicio->activar($this->sede);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_ACTIVO);

    expect($this->servicio->procesarPendientes())
        ->toBe(0);
});

test('reactivation does not restore cancelled appointments', function () {
    $cita = crearCitaParaSede(
        $this->sede,
        now('America/Bogota')->addDays(2)
    );

    $this->servicio
        ->solicitarDesactivacion($this->sede);

    $this->servicio->activar($this->sede);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_ACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA);
});

test('deactivation does not affect appointments from other sedes', function () {
    $otraSede = Sede::create([
        'nombre' => 'Otra sede',
        'ciudad' => 'Tunja',
        'direccion' => 'Otra dirección',
        'detalles' => 'Otra sede de pruebas',
        'estadosede' => Sede::ESTADO_ACTIVO,
    ]);

    $cita = crearCitaParaSede(
        $otraSede,
        now('America/Bogota')->addDays(2)
    );

    $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect($otraSede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_ACTIVO);

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);
});

test('repeated deactivation requests are idempotent', function () {
    $this->servicio
        ->solicitarDesactivacion($this->sede);

    expect(
        $this->servicio
            ->solicitarDesactivacion($this->sede)
    )->toBe(Sede::ESTADO_INACTIVO);

    expect($this->servicio->procesarPendientes())
        ->toBe(0);
});

test('automatic processing does not deactivate active sedes', function () {
    expect($this->servicio->procesarPendientes())
        ->toBe(0);

    expect($this->sede->fresh()->estadosede)
        ->toBe(Sede::ESTADO_ACTIVO);
});
