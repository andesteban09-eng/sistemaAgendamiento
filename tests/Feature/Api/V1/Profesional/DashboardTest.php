<?php

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\SigacTestSchema;

uses(RefreshDatabase::class);

beforeEach(function () {
    SigacTestSchema::createCitas();

    $this->travelTo(
        now('America/Bogota')
            ->setDate(2026, 12, 12)
            ->setTime(8, 0, 0)
    );
});

afterEach(function () {
    $this->travelBack();
});

function crearProfesionalDashboard(
    string $estado = ProfesionalSalud::ESTADO_ACTIVO
): User {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    ProfesionalSalud::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => fake()->unique()->numerify('##########'),
        'telefono' => '3001234567',
        'estadoprofesionalsalud' => $estado,
        'idusuario' => $usuario->id,
    ]);

    return $usuario;
}

function tokenProfesionalDashboard(User $usuario): string
{
    return $usuario->createToken(
        'Dashboard Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function crearCitaProfesionalDashboard(
    User $profesional,
    string $fechaHora,
    string $estado = Cita::ESTADO_PENDIENTE
): int {
    $usuarioPaciente = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $idPaciente = DB::table('paciente')->insertGetId([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => fake()->unique()->numerify('##########'),
        'telefono' => '3001234567',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'idusuario' => $usuarioPaciente->id,
    ], 'idpaciente');

    $idSede = DB::table('sede')->insertGetId([
        'nombre' => 'Sede Principal',
        'ciudad' => 'Tunja',
        'direccion' => 'Direccion de prueba',
        'detalles' => 'Sede de pruebas',
        'estadosede' => 'Activo',
    ], 'idsede');

    $idTipoServicio = DB::table('tiposervicio')->insertGetId([
        'nombre' => 'Consulta',
        'descripcion' => 'Consulta de prueba',
        'estadotiposervicio' => 'Activo',
    ], 'idtiposervicio');

    $idServicio = DB::table('servicio')->insertGetId([
        'idtiposervicio' => $idTipoServicio,
        'nombre' => 'Medicina General',
        'precio' => 50000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ], 'idservicio');

    $idAgenda = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $profesional->profesional->idprofesionalsalud,

        'idsede' => $idSede,

        'fecha' => substr($fechaHora, 0, 10),

        'horainicio' => substr($fechaHora, 11),

        'consultorio' => 'C 101',
    ], 'idhorariodispo');

    return DB::table('cita')->insertGetId([
        'idpaciente' => $idPaciente,
        'idtiposervicio' => $idTipoServicio,
        'idservicio' => $idServicio,
        'idhorariodispo' => $idAgenda,
        'fechacita' => $fechaHora,
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ], 'idcita');
}

it('requires an authenticated token', function () {
    $this->getJson('/api/v1/profesional/dashboard')
        ->assertUnauthorized();
});

it('rejects unauthorized roles', function (string $rol) {
    $usuario = User::factory()->create([
        'rol' => $rol,
    ]);

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertForbidden();
})->with([
    'paciente',
    'administrador',
    'auxiliar',
]);

it('returns an empty dashboard without a professional profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
    ]);

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('perfil_activo', false)
        ->assertJsonPath('puede_atender', false)
        ->assertJsonPath('estado_operativo', null)
        ->assertJsonPath('metricas.hoy', 0)
        ->assertJsonPath('proxima_cita', null)
        ->assertJsonCount(0, 'citas_por_atender');
});

it('returns an empty dashboard for a professional without appointments', function () {
    $usuario = crearProfesionalDashboard();

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('perfil_activo', true)
        ->assertJsonPath('puede_atender', true)
        ->assertJsonPath('estado_operativo', 'Activo')
        ->assertJsonPath('metricas.hoy', 0)
        ->assertJsonPath('proxima_cita', null)
        ->assertJsonCount(0, 'citas_por_atender');
});

it('returns the correct operational permissions', function (
    string $estado,
    bool $perfilActivo,
    bool $puedeAtender
) {
    $usuario = crearProfesionalDashboard($estado);

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 09:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('estado_operativo', $estado)
        ->assertJsonPath('perfil_activo', $perfilActivo)
        ->assertJsonPath('puede_atender', $puedeAtender)
        ->assertJsonPath('metricas.hoy', 1)
        ->assertJsonPath(
            'citas_por_atender.0.puede_realizar',
            $puedeAtender
        );
})->with([
    ['Activo', true, true],
    ['Pendiente', false, true],
    ['Inactivo', false, false],
]);

it('calculates the metrics for the current day only', function () {
    $usuario = crearProfesionalDashboard();

    $estados = [
        Cita::ESTADO_PENDIENTE,
        Cita::ESTADO_CONFIRMADA,
        Cita::ESTADO_REALIZADA,
        Cita::ESTADO_CANCELADA,
        Cita::ESTADO_NO_ASISTIO,
    ];

    foreach ($estados as $index => $estado) {
        $hora = sprintf('%02d', 9 + $index);

        crearCitaProfesionalDashboard(
            $usuario,
            "2026-12-12 {$hora}:00:00",
            $estado
        );
    }

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-11 10:00:00',
        Cita::ESTADO_REALIZADA
    );

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-13 00:00:00'
    );

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('metricas.hoy', 5)
        ->assertJsonPath('metricas.pendientes', 1)
        ->assertJsonPath('metricas.confirmadas', 1)
        ->assertJsonPath('metricas.realizadas', 1)
        ->assertJsonPath('metricas.canceladas', 1)
        ->assertJsonPath('metricas.no_asistio', 1)
        ->assertJsonCount(1, 'citas_por_atender');
});

it('returns the nearest eligible appointment', function () {
    $usuario = crearProfesionalDashboard();

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 07:00:00'
    );

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 08:30:00',
        Cita::ESTADO_CANCELADA
    );

    $idCita = crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 09:00:00'
    );

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 10:00:00'
    );

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('proxima_cita.idcita', $idCita)
        ->assertJsonPath(
            'proxima_cita.fechacita',
            '2026-12-12T09:00:00-05:00'
        )
        ->assertJsonPath('proxima_cita.puede_realizar', false);
});

it('only returns confirmed appointments for the current day in the attention queue', function () {
    $usuario = crearProfesionalDashboard();

    $idCita = crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 07:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-13 09:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 10:00:00',
        Cita::ESTADO_PENDIENTE
    );

    $this->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonCount(1, 'citas_por_atender')
        ->assertJsonPath(
            'citas_por_atender.0.idcita',
            $idCita
        )
        ->assertJsonPath(
            'citas_por_atender.0.puede_realizar',
            true
        );
});

it('isolates appointments between professionals', function () {
    $profesionalA = crearProfesionalDashboard();
    $profesionalB = crearProfesionalDashboard();

    $citaA = crearCitaProfesionalDashboard(
        $profesionalA,
        '2026-12-12 10:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    crearCitaProfesionalDashboard(
        $profesionalB,
        '2026-12-12 09:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    $this->withToken(tokenProfesionalDashboard($profesionalA))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk()
        ->assertJsonPath('metricas.hoy', 1)
        ->assertJsonPath('proxima_cita.idcita', $citaA)
        ->assertJsonCount(1, 'citas_por_atender')
        ->assertJsonPath(
            'citas_por_atender.0.idcita',
            $citaA
        );
});

it('cannot query another professional through request parameters', function () {
    $profesionalA = crearProfesionalDashboard();
    $profesionalB = crearProfesionalDashboard();

    crearCitaProfesionalDashboard(
        $profesionalB,
        '2026-12-12 09:00:00'
    );

    $idProfesional =
        $profesionalB->profesional->idprofesionalsalud;

    $this->withToken(tokenProfesionalDashboard($profesionalA))
        ->getJson(
            '/api/v1/profesional/dashboard'
                ."?idprofesionalsalud={$idProfesional}"
                ."&idusuario={$profesionalB->id}"
        )
        ->assertOk()
        ->assertJsonPath('metricas.hoy', 0)
        ->assertJsonPath('proxima_cita', null)
        ->assertJsonCount(0, 'citas_por_atender');
});

it('does not expose unnecessary patient information', function () {
    $usuario = crearProfesionalDashboard();

    crearCitaProfesionalDashboard(
        $usuario,
        '2026-12-12 09:00:00'
    );

    $respuesta = $this
        ->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk();

    expect(
        array_keys(
            $respuesta->json('proxima_cita.paciente')
        )
    )->toBe([
        'idpaciente',
        'nombre',
    ]);
});

it('rejects inactive user accounts', function () {
    $usuario = crearProfesionalDashboard();

    $token = tokenProfesionalDashboard($usuario);

    $usuario->update(['estado' => 'inactivo']);

    $this->withToken($token)
        ->getJson('/api/v1/profesional/dashboard')
        ->assertForbidden();
});

it('rejects unverified user accounts', function () {
    $usuario = crearProfesionalDashboard();

    $token = tokenProfesionalDashboard($usuario);

    $usuario->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->withToken($token)
        ->getJson('/api/v1/profesional/dashboard')
        ->assertForbidden();
});

it('rejects expired tokens', function () {
    $usuario = crearProfesionalDashboard();

    $token = $usuario->createToken(
        'Expired Token',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/profesional/dashboard')
        ->assertUnauthorized();
});

it('rejects revoked tokens', function () {
    $usuario = crearProfesionalDashboard();

    $token = tokenProfesionalDashboard($usuario);

    $usuario->tokens()->delete();

    $this->withToken($token)
        ->getJson('/api/v1/profesional/dashboard')
        ->assertUnauthorized();
});

it('rejects authentication through a web session alone', function () {
    $usuario = crearProfesionalDashboard();

    $this->actingAs($usuario, 'web')
        ->getJson('/api/v1/profesional/dashboard')
        ->assertUnauthorized();
});

it('prevents caching private dashboard responses', function () {
    $usuario = crearProfesionalDashboard();

    $respuesta = $this
        ->withToken(tokenProfesionalDashboard($usuario))
        ->getJson('/api/v1/profesional/dashboard')
        ->assertOk();

    expect(
        $respuesta->headers->get('Cache-Control')
    )->toContain('no-store', 'private');
});
