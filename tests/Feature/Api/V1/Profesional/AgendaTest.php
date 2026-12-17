<?php

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use Carbon\Carbon;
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

function crearProfesionalAgenda(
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

function tokenProfesionalAgenda(User $usuario): string
{
    return $usuario->createToken(
        'Agenda Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function urlAgendaProfesional(
    string $desde = '2026-12-14',
    string $hasta = '2026-12-20'
): string {
    return '/api/v1/profesional/agenda?'
        .http_build_query([
            'desde' => $desde,
            'hasta' => $hasta,
        ]);
}

function crearCitaAgendaProfesional(
    User $profesional,
    string $fechaHora,
    string $estado = Cita::ESTADO_PENDIENTE
): int {
    $usuarioPaciente = User::factory()->create([
        'name' => 'Paciente',
        'last_name' => 'Pruebas',
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $idPaciente = DB::table('paciente')->insertGetId([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => fake()->unique()->numerify('##########'),
        'telefono' => '3001234567',
        'direccion' => 'Direccion privada de prueba',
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
        'nombre' => 'Consulta externa',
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

    $fecha = Carbon::parse(
        $fechaHora,
        'America/Bogota'
    );

    $idHorario = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $profesional->profesional->idprofesionalsalud,

        'idsede' => $idSede,

        'fecha' => $fecha->toDateString(),

        'horainicio' => '0 '.$fecha->format('H:i:s'),

        'consultorio' => 'C 202',
    ], 'idhorariodispo');

    return DB::table('cita')->insertGetId([
        'idpaciente' => $idPaciente,
        'idtiposervicio' => $idTipoServicio,
        'idservicio' => $idServicio,
        'idhorariodispo' => $idHorario,
        'fechacita' => $fecha->format('Y-m-d H:i:s'),
        'detalle' => 'Observaciones de prueba',
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ], 'idcita');
}

// Autenticación y autorización.

it('requires an authenticated token to access the agenda', function () {
    $this->getJson(urlAgendaProfesional())
        ->assertUnauthorized();
});

it('rejects unauthorized roles from the agenda', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
    ]);

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertForbidden();
})->with([
    'paciente',
    'administrador',
    'auxiliar',
]);

it('rejects inactive professional accounts', function () {
    $usuario = crearProfesionalAgenda();

    $token = tokenProfesionalAgenda($usuario);

    $usuario->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($token)
        ->getJson(urlAgendaProfesional())
        ->assertForbidden();
});

it('rejects unverified professional accounts', function () {
    $usuario = crearProfesionalAgenda();

    $token = tokenProfesionalAgenda($usuario);

    $usuario->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->withToken($token)
        ->getJson(urlAgendaProfesional())
        ->assertForbidden();
});

it('rejects expired agenda access tokens', function () {
    $usuario = crearProfesionalAgenda();

    $token = $usuario->createToken(
        'Expired Agenda Token',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson(urlAgendaProfesional())
        ->assertUnauthorized();
});

it('rejects revoked agenda access tokens', function () {
    $usuario = crearProfesionalAgenda();

    $token = tokenProfesionalAgenda($usuario);

    $usuario->tokens()->delete();

    $this->withToken($token)
        ->getJson(urlAgendaProfesional())
        ->assertUnauthorized();
});

it('rejects authentication through a web session alone', function () {
    $usuario = crearProfesionalAgenda();

    $this->actingAs($usuario, 'web')
        ->getJson(urlAgendaProfesional())
        ->assertUnauthorized();
});

it('prevents caching private agenda responses', function () {
    $usuario = crearProfesionalAgenda();

    $response = $this
        ->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk();

    expect(
        $response->headers->get('Cache-Control')
    )->toContain('no-store')
        ->toContain('private');
});
// Validación del intervalo temporal.

it('requires both agenda dates', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson('/api/v1/profesional/agenda')
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'desde',
            'hasta',
        ]);
});

it('rejects invalid agenda date formats', function (
    string $desde,
    string $hasta,
    string $campo
) {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional($desde, $hasta))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    ['14/12/2026', '2026-12-20', 'desde'],
    ['2026-12-14', '20/12/2026', 'hasta'],
    ['2026-02-30', '2026-12-20', 'desde'],
    ['2026-12-14', '2026-13-01', 'hasta'],
]);

it('rejects inverted agenda date ranges', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-12-20',
                '2026-12-14'
            )
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('hasta');
});

it('accepts a single day agenda range', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-12-14',
                '2026-12-14'
            )
        )
        ->assertOk()
        ->assertJsonPath('desde', '2026-12-14')
        ->assertJsonPath('hasta', '2026-12-14');
});

it('accepts a maximum range of 42 calendar days', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-11-30',
                '2027-01-10'
            )
        )
        ->assertOk();
});

it('rejects ranges longer than 42 calendar days', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-11-30',
                '2027-01-11'
            )
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('hasta');
});

it('allows historical agenda queries', function () {
    $usuario = crearProfesionalAgenda();

    $idCita = crearCitaAgendaProfesional(
        $usuario,
        '2026-11-10 10:00:00',
        Cita::ESTADO_REALIZADA
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-11-01',
                '2026-11-30'
            )
        )
        ->assertOk()
        ->assertJsonCount(1, 'citas')
        ->assertJsonPath('citas.0.idcita', $idCita);
});

it('allows future agenda queries', function () {
    $usuario = crearProfesionalAgenda();

    $idCita = crearCitaAgendaProfesional(
        $usuario,
        '2027-02-15 10:00:00'
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2027-02-01',
                '2027-02-28'
            )
        )
        ->assertOk()
        ->assertJsonCount(1, 'citas')
        ->assertJsonPath('citas.0.idcita', $idCita);
});
// Aislamiento de datos.

it('only returns appointments assigned to the authenticated professional', function () {
    $profesionalA = crearProfesionalAgenda();
    $profesionalB = crearProfesionalAgenda();

    $citaA = crearCitaAgendaProfesional(
        $profesionalA,
        '2026-12-15 10:00:00'
    );

    $citaB = crearCitaAgendaProfesional(
        $profesionalB,
        '2026-12-15 11:00:00'
    );

    $this->withToken(tokenProfesionalAgenda($profesionalA))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(1, 'citas')
        ->assertJsonPath('citas.0.idcita', $citaA)
        ->assertJsonMissing([
            'idcita' => $citaB,
        ]);
});

it('rejects unauthorized agenda query parameters', function (
    string $campo
) {
    $profesionalA = crearProfesionalAgenda();
    $profesionalB = crearProfesionalAgenda();

    $valor = match ($campo) {
        'idprofesionalsalud' => $profesionalB->profesional->idprofesionalsalud,

        'idusuario' => $profesionalB->id,

        'rol' => 'administrador',

        default => 1,
    };

    $url = urlAgendaProfesional()
        .'&'.http_build_query([
            $campo => $valor,
        ]);

    $this->withToken(tokenProfesionalAgenda($profesionalA))
        ->getJson($url)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'idprofesionalsalud',
    'idusuario',
    'idpaciente',
    'rol',
    'estadocita',
]);

it('does not expose unnecessary patient information', function () {
    $usuario = crearProfesionalAgenda();

    crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:00:00'
    );

    $response = $this
        ->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(1, 'citas');

    $paciente = $response->json('citas.0.paciente');

    expect($paciente)
        ->toHaveKeys([
            'idpaciente',
            'nombre',
        ]);

    expect(array_keys($paciente))
        ->toEqualCanonicalizing([
            'idpaciente',
            'nombre',
        ]);
});
// Estados y permisos operativos.

it('returns an empty agenda without a professional profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
    ]);

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertExactJson([
            'desde' => '2026-12-14',
            'hasta' => '2026-12-20',
            'zona_horaria' => 'America/Bogota',
            'perfil_activo' => false,
            'puede_atender' => false,
            'estado_operativo' => null,
            'citas' => [],
        ]);
});

it('returns an empty agenda for a professional without appointments', function () {
    $usuario = crearProfesionalAgenda();

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonPath('perfil_activo', true)
        ->assertJsonPath('puede_atender', true)
        ->assertJsonPath('estado_operativo', 'Activo')
        ->assertJsonCount(0, 'citas');
});

it('returns the correct agenda operational permissions', function (
    string $estado,
    bool $perfilActivo,
    bool $puedeAtender
) {
    $usuario = crearProfesionalAgenda($estado);

    crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:00:00',
        Cita::ESTADO_CONFIRMADA
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonPath('perfil_activo', $perfilActivo)
        ->assertJsonPath('puede_atender', $puedeAtender)
        ->assertJsonPath('estado_operativo', $estado)
        ->assertJsonCount(1, 'citas')
        ->assertJsonPath(
            'citas.0.puede_realizar',
            $puedeAtender
        );
})->with([
    [ProfesionalSalud::ESTADO_ACTIVO, true, true],
    [ProfesionalSalud::ESTADO_PENDIENTE, false, true],
    [ProfesionalSalud::ESTADO_INACTIVO, false, false],
]);

it('includes all appointment states in the agenda', function (
    string $estado,
    bool $puedeRealizar
) {
    $usuario = crearProfesionalAgenda();

    $idCita = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:00:00',
        $estado
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(1, 'citas')
        ->assertJsonPath('citas.0.idcita', $idCita)
        ->assertJsonPath('citas.0.estadocita', $estado)
        ->assertJsonPath(
            'citas.0.puede_realizar',
            $puedeRealizar
        );
})->with([
    [Cita::ESTADO_PENDIENTE, false],
    [Cita::ESTADO_CONFIRMADA, true],
    [Cita::ESTADO_REALIZADA, false],
    [Cita::ESTADO_CANCELADA, false],
    [Cita::ESTADO_NO_ASISTIO, false],
]);

it('does not modify appointment states when consulting the agenda', function () {
    $usuario = crearProfesionalAgenda();

    $idCita = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-10 10:00:00',
        Cita::ESTADO_PENDIENTE
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(
            urlAgendaProfesional(
                '2026-12-10',
                '2026-12-12'
            )
        )
        ->assertOk()
        ->assertJsonPath(
            'citas.0.estadocita',
            Cita::ESTADO_PENDIENTE
        );

    $this->assertDatabaseHas('cita', [
        'idcita' => $idCita,
        'estadocita' => Cita::ESTADO_PENDIENTE,
    ]);
});
// Límites temporales y contrato de respuesta.

it('includes both date boundaries and excludes outside appointments', function () {
    $usuario = crearProfesionalAgenda();

    $anterior = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-13 23:59:59'
    );

    $inicio = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-14 00:00:00'
    );

    $intermedia = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-17 10:00:00'
    );

    $final = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-20 23:59:59'
    );

    $posterior = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-21 00:00:00'
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(3, 'citas')
        ->assertJsonPath('citas.0.idcita', $inicio)
        ->assertJsonPath('citas.1.idcita', $intermedia)
        ->assertJsonPath('citas.2.idcita', $final)
        ->assertJsonMissing([
            'idcita' => $anterior,
        ])
        ->assertJsonMissing([
            'idcita' => $posterior,
        ]);
});

it('returns appointments in chronological order', function () {
    $usuario = crearProfesionalAgenda();

    $tercera = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-16 14:00:00'
    );

    $primera = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-14 08:00:00'
    );

    $segunda = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:30:00'
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(3, 'citas')
        ->assertJsonPath('citas.0.idcita', $primera)
        ->assertJsonPath('citas.1.idcita', $segunda)
        ->assertJsonPath('citas.2.idcita', $tercera);
});

it('uses appointment id as a stable secondary ordering', function () {
    $usuario = crearProfesionalAgenda();

    $primera = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:00:00'
    );

    $segunda = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:00:00',
        Cita::ESTADO_CANCELADA
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonCount(2, 'citas')
        ->assertJsonPath('citas.0.idcita', $primera)
        ->assertJsonPath('citas.1.idcita', $segunda);
});

it('serializes agenda appointments with the correct timezone and relations', function () {
    $usuario = crearProfesionalAgenda();

    $idCita = crearCitaAgendaProfesional(
        $usuario,
        '2026-12-15 10:30:00',
        Cita::ESTADO_CONFIRMADA
    );

    $this->withToken(tokenProfesionalAgenda($usuario))
        ->getJson(urlAgendaProfesional())
        ->assertOk()
        ->assertJsonPath('desde', '2026-12-14')
        ->assertJsonPath('hasta', '2026-12-20')
        ->assertJsonPath(
            'zona_horaria',
            'America/Bogota'
        )
        ->assertJsonPath('citas.0.idcita', $idCita)
        ->assertJsonPath(
            'citas.0.fechacita',
            '2026-12-15T10:30:00-05:00'
        )
        ->assertJsonPath(
            'citas.0.estadocita',
            Cita::ESTADO_CONFIRMADA
        )
        ->assertJsonPath(
            'citas.0.paciente.nombre',
            'Paciente Pruebas'
        )
        ->assertJsonPath(
            'citas.0.servicio.nombre',
            'Medicina General'
        )
        ->assertJsonPath(
            'citas.0.sede.nombre',
            'Sede Principal'
        )
        ->assertJsonPath(
            'citas.0.consultorio',
            'C 202'
        )
        ->assertJsonPath(
            'citas.0.puede_realizar',
            true
        )
        ->assertJsonStructure([
            'desde',
            'hasta',
            'zona_horaria',
            'perfil_activo',
            'puede_atender',
            'estado_operativo',
            'citas' => [
                '*' => [
                    'idcita',
                    'fechacita',
                    'estadocita',
                    'paciente' => [
                        'idpaciente',
                        'nombre',
                    ],
                    'servicio' => [
                        'idservicio',
                        'nombre',
                    ],
                    'sede' => [
                        'idsede',
                        'nombre',
                    ],
                    'consultorio',
                    'puede_realizar',
                ],
            ],
        ]);
});
