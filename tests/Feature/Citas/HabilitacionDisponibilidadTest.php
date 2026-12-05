<?php

use App\Models\Agenda;
use App\Models\PerfilServicio;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\Citas\DisponibilidadService;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();

    $this->usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->profesional = ProfesionalSalud::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
        'idusuario' => $this->usuario->id,
    ]);

    $this->sede = Sede::create([
        'nombre' => 'Sede de prueba',
        'ciudad' => 'Tunja',
        'direccion' => 'Direccion de prueba',
        'detalles' => 'Sede para testing',
        'estadosede' => Sede::ESTADO_ACTIVO,
    ]);

    $this->tipoServicio = TipoServicio::create([
        'nombre' => 'Consulta',
        'descripcion' => 'Consulta de prueba',
        'estadotiposervicio' => 'Activo',
    ]);

    $this->servicio = Servicio::create([
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Medicina General',
        'precio' => 50000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ]);

    $this->perfilServicio = PerfilServicio::create([
        'idprofesionalsalud' =>
        $this->profesional->idprofesionalsalud,

        'idservicio' => $this->servicio->idservicio,

        'idtiposervicio' =>
        $this->tipoServicio->idtiposervicio,

        'fechaasignacion' =>
        now('America/Bogota')->toDateString(),

        'estadoperfil' => 'Activo',
    ]);

    $this->agenda = Agenda::create([
        'idprofesionalsalud' =>
        $this->profesional->idprofesionalsalud,

        'idsede' => $this->sede->idsede,

        'fecha' => now('America/Bogota')
            ->addDays(2)
            ->toDateString(),

        'horainicio' => '0 10:00:00',

        'consultorio' => '101',
    ]);

    $this->disponibilidad = app(
        DisponibilidadService::class
    );
});

it('includes schedules when all operational conditions are valid', function () {
    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toHaveCount(1);

    expect(
        (int) $horarios->first()->idhorariodispo
    )->toBe(
        (int) $this->agenda->idhorariodispo
    );
});

it('excludes schedules from unavailable sedes', function (
    string $estado
) {
    $this->sede->update([
        'estadosede' => $estado,
    ]);

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
})->with([
    Sede::ESTADO_INACTIVO,
    Sede::ESTADO_PENDIENTE,
]);

it('excludes schedules from inactive professionals', function () {
    $this->profesional->update([
        'estadoprofesionalsalud' => 'Inactivo',
    ]);

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
});

it('excludes professionals with inactive user accounts', function () {
    $this->usuario->update([
        'estado' => 'inactivo',
    ]);

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
});

it('excludes professionals with inactive service assignments', function () {
    $this->perfilServicio->update([
        'estadoperfil' => 'Inactivo',
    ]);

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
});

it('excludes professionals without a service assignment', function () {
    $this->perfilServicio->delete();

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $this->servicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
});

it('does not confuse assignments from different services', function () {
    $otroServicio = Servicio::create([
        'idtiposervicio' =>
        $this->tipoServicio->idtiposervicio,

        'nombre' => 'Otro servicio',
        'precio' => 60000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ]);

    $horarios = $this->disponibilidad
        ->consultaHorariosHabilitados(
            (int) $otroServicio->idservicio
        )
        ->get();

    expect($horarios)->toBeEmpty();
});

it('retrieves an active service with an active service type', function () {
    $servicio = $this->disponibilidad
        ->obtenerServicioActivo(
            (int) $this->servicio->idservicio
        );

    expect($servicio)->not->toBeNull();

    expect(
        (int) $servicio->idservicio
    )->toBe(
        (int) $this->servicio->idservicio
    );
});

it('rejects inactive services', function () {
    $this->servicio->update([
        'estadoservicio' => 'Inactivo',
    ]);

    expect(
        $this->disponibilidad->obtenerServicioActivo(
            (int) $this->servicio->idservicio
        )
    )->toBeNull();
});

it('rejects services belonging to inactive service types', function () {
    $this->tipoServicio->update([
        'estadotiposervicio' => 'Inactivo',
    ]);

    expect(
        $this->disponibilidad->obtenerServicioActivo(
            (int) $this->servicio->idservicio
        )
    )->toBeNull();
});

it('rejects nonexistent services', function () {
    expect(
        $this->disponibilidad->obtenerServicioActivo(
            999999
        )
    )->toBeNull();
});
