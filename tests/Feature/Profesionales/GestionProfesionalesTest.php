<?php

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use App\Services\Profesionales\GestionProfesionalesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (
        !app()->environment('testing')
        || DB::connection()->getDriverName() !== 'sqlite'
        || DB::connection()->getDatabaseName() !== ':memory:'
    ) {
        throw new RuntimeException(
            'Estas pruebas requieren SQLite en memoria.'
        );
    }

    Carbon::setTestNow(
        Carbon::parse(
            '2026-12-03 08:00:00',
            'America/Bogota'
        )
    );

    Schema::create('profesionalsalud', function (Blueprint $table) {
        $table->id('idprofesionalsalud');

        $table->foreignId('idusuario')
            ->unique()
            ->constrained('users');

        $table->string('tipodoc', 40);
        $table->string('numdoc', 45)->unique();
        $table->string('telefono', 20);

        $table->enum('estadoprofesionalsalud', [
            'Activo',
            'Pendiente',
            'Inactivo',
        ])->default('Activo');
    });

    Schema::create('agenda', function (Blueprint $table) {
        $table->id('idhorariodispo');

        $table->unsignedBigInteger('idprofesionalsalud');

        $table->foreign('idprofesionalsalud')
            ->references('idprofesionalsalud')
            ->on('profesionalsalud');
    });

    Schema::create('cita', function (Blueprint $table) {
        $table->id('idcita');

        $table->unsignedBigInteger('idhorariodispo');

        $table->foreign('idhorariodispo')
            ->references('idhorariodispo')
            ->on('agenda');

        $table->dateTime('fechacita');

        $table->enum('estadocita', [
            'Pendiente',
            'Confirmada',
            'Realizada',
            'Cancelada',
            'NoAsistio',
        ]);
    });

    Schema::create('perfilservicio', function (Blueprint $table) {
        $table->id('idperfilservicio');

        $table->unsignedBigInteger('idprofesionalsalud');

        $table->unsignedBigInteger('idservicio');

        $table->enum('estadoperfil', [
            'Activo',
            'Inactivo',
        ]);
    });

    $this->usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->profesional = ProfesionalSalud::create([
        'idusuario' => $this->usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000000',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->gestion = app(
        GestionProfesionalesService::class
    );
});

afterEach(function () {
    Carbon::setTestNow();
});

function crearCitaParaProfesional(
    ProfesionalSalud $profesional,
    Carbon $fecha,
    string $estado = 'Pendiente'
): Cita {
    $idhorario = DB::table('agenda')->insertGetId(
        [
            'idprofesionalsalud' =>
                $profesional->idprofesionalsalud,
        ],
        'idhorariodispo'
    );

    return Cita::create([
        'idhorariodispo' => $idhorario,
        'fechacita' => $fecha->format('Y-m-d H:i:s'),
        'estadocita' => $estado,
    ]);
}

it('deactivates a professional without appointments', function () {
    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Inactivo')
        ->and(
            $this->profesional->fresh()
                ->estadoprofesionalsalud
        )->toBe('Inactivo');
});

it('blocks deactivation when an appointment is within 24 hours', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addHours(23)
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Pendiente')
        ->and($cita->fresh()->estadocita)
        ->toBe('Pendiente');
});

it('cancels appointments exactly 24 hours away', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addHours(24)
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada');
});

it('cancels future appointments when deactivation is allowed', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(3)
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada');
});

it('preserves confirmed appointments and blocks deactivation', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->subHour(),
        'Confirmada'
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Pendiente')
        ->and($cita->fresh()->estadocita)
        ->toBe('Confirmada');
});

it('does not cancel future appointments while blockers exist', function () {
    $bloqueante = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addHours(2)
    );

    $cancelable = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(3)
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Pendiente')
        ->and($bloqueante->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and($cancelable->fresh()->estadocita)
        ->toBe('Pendiente');
});

it('processes expired pending appointments as no shows', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->subMinute()
    );

    $estado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('NoAsistio');
});

it('preserves historical appointments', function (string $estado) {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->subDays(2),
        $estado
    );

    $resultado = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($resultado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe($estado);
})->with([
    'Realizada',
    'Cancelada',
    'NoAsistio',
]);

it('automatically deactivates professionals after blockers are resolved', function () {
    $bloqueante = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->subHour(),
        'Confirmada'
    );

    $cancelable = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(3)
    );

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $bloqueante->update([
        'estadocita' => 'Realizada',
    ]);

    $total = $this->gestion->procesarPendientes();

    expect($total)->toBe(1)
        ->and(
            $this->profesional->fresh()
                ->estadoprofesionalsalud
        )->toBe('Inactivo')
        ->and($bloqueante->fresh()->estadocita)
        ->toBe('Realizada')
        ->and($cancelable->fresh()->estadocita)
        ->toBe('Cancelada');
});

it('preserves the user account and email verification', function () {
    $verificacion = $this->usuario
        ->getRawOriginal('email_verified_at');

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $usuario = $this->usuario->fresh();

    expect($usuario->estado)->toBe('activo')
        ->and($usuario->hasVerifiedEmail())->toBeTrue()
        ->and($usuario->getRawOriginal('email_verified_at'))
        ->toBe($verificacion);
});

it('preserves service assignments and schedules', function () {
    DB::table('perfilservicio')->insert([
        'idprofesionalsalud' =>
            $this->profesional->idprofesionalsalud,
        'idservicio' => 1,
        'estadoperfil' => 'Activo',
    ]);

    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(2)
    );

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $this->assertDatabaseHas('perfilservicio', [
        'idprofesionalsalud' =>
            $this->profesional->idprofesionalsalud,
        'idservicio' => 1,
        'estadoperfil' => 'Activo',
    ]);

    $this->assertDatabaseHas('agenda', [
        'idhorariodispo' => $cita->idhorariodispo,
        'idprofesionalsalud' =>
            $this->profesional->idprofesionalsalud,
    ]);
});

it('allows pending deactivation requests to be withdrawn', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addHour()
    );

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $this->gestion->activar($this->profesional);

    expect(
        $this->profesional->fresh()
            ->estadoprofesionalsalud
    )->toBe('Activo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and($this->gestion->procesarPendientes())
        ->toBe(0);
});

it('does not restore cancelled appointments after reactivation', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(2)
    );

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $this->gestion->activar($this->profesional);

    expect(
        $this->profesional->fresh()
            ->estadoprofesionalsalud
    )->toBe('Activo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada');
});

it('does not reactivate an inactive user account', function () {
    $this->usuario->update([
        'estado' => 'inactivo',
    ]);

    $this->profesional->update([
        'estadoprofesionalsalud' => 'Inactivo',
    ]);

    $this->gestion->activar($this->profesional);

    expect(
        $this->profesional->fresh()
            ->estadoprofesionalsalud
    )->toBe('Activo')
        ->and($this->usuario->fresh()->estado)
        ->toBe('inactivo');
});

it('does not affect appointments belonging to other professionals', function () {
    $otroUsuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $otroProfesional = ProfesionalSalud::create([
        'idusuario' => $otroUsuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000002',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $cita = crearCitaParaProfesional(
        $otroProfesional,
        now('America/Bogota')->addDays(2)
    );

    $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($cita->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and(
            $otroProfesional->fresh()
                ->estadoprofesionalsalud
        )->toBe('Activo');
});

it('handles repeated deactivation requests idempotently', function () {
    $cita = crearCitaParaProfesional(
        $this->profesional,
        now('America/Bogota')->addDays(2)
    );

    $primero = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    $segundo = $this->gestion
        ->solicitarDesactivacion($this->profesional);

    expect($primero)->toBe('Inactivo')
        ->and($segundo)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada');
});

it('does not automatically deactivate active professionals', function () {
    expect($this->gestion->procesarPendientes())
        ->toBe(0)
        ->and(
            $this->profesional->fresh()
                ->estadoprofesionalsalud
        )->toBe('Activo');
});

it('determines operational permissions independently', function (
    string $estado,
    bool $habilitado,
    bool $puedeAtender
) {
    $this->profesional->update([
        'estadoprofesionalsalud' => $estado,
    ]);

    expect($this->profesional->estaHabilitado())
        ->toBe($habilitado)
        ->and(
            $this->profesional->puedeFinalizarAtenciones()
        )->toBe($puedeAtender);
})->with([
    'active' => ['Activo', true, true],
    'pending' => ['Pendiente', false, true],
    'inactive' => ['Inactivo', false, false],
]);
