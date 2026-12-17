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
            ->setDate(2026, 12, 14)
            ->setTime(8, 0, 0)
    );

    $this->endpoint = '/api/v1/profesional/citas';

    $this->profesional = crearProfesionalGestionCitas();

    $this->token = tokenGestionCitas(
        $this->profesional
    );
});

afterEach(function () {
    $this->travelBack();
});

function crearProfesionalGestionCitas(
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

function tokenGestionCitas(User $usuario): string
{
    return $usuario->createToken(
        'Gestion Citas Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function crearCitaGestionProfesional(
    User $profesional,
    string $fechaHora = '2026-12-14 09:00:00',
    string $estado = Cita::ESTADO_CONFIRMADA
): int {
    $usuarioPaciente = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $idpaciente = DB::table('paciente')->insertGetId([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => fake()->unique()->numerify('##########'),
        'telefono' => '3001234567',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'idusuario' => $usuarioPaciente->id,
    ], 'idpaciente');

    $idsede = DB::table('sede')->insertGetId([
        'nombre' => 'Sede Principal',
        'ciudad' => 'Tunja',
        'direccion' => 'Direccion de prueba',
        'detalles' => 'Sede de pruebas',
        'estadosede' => 'Activo',
    ], 'idsede');

    $idtiposervicio = DB::table('tiposervicio')->insertGetId([
        'nombre' => 'Consulta',
        'descripcion' => 'Consulta de prueba',
        'estadotiposervicio' => 'Activo',
    ], 'idtiposervicio');

    $idservicio = DB::table('servicio')->insertGetId([
        'idtiposervicio' => $idtiposervicio,
        'nombre' => 'Medicina General',
        'precio' => 50000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ], 'idservicio');

    $idhorariodispo = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $profesional
            ->profesional->idprofesionalsalud,
        'idsede' => $idsede,
        'fecha' => substr($fechaHora, 0, 10),
        'horainicio' => substr($fechaHora, 11),
        'consultorio' => 'C 101',
    ], 'idhorariodispo');

    return DB::table('cita')->insertGetId([
        'idpaciente' => $idpaciente,
        'idtiposervicio' => $idtiposervicio,
        'idservicio' => $idservicio,
        'idhorariodispo' => $idhorariodispo,
        'fechacita' => $fechaHora,
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ], 'idcita');
}
it('requires authentication for appointment operations', function (
    string $metodo,
    string $ruta
) {
    $this->json(
        $metodo,
        $this->endpoint.$ruta
    )->assertUnauthorized();
})->with([
    ['GET', ''],
    ['GET', '/1'],
    ['PATCH', '/1/realizar'],
]);

it('rejects unauthorized roles from appointment operations', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
    ]);

    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $this->withToken(tokenGestionCitas($usuario));

    $this->getJson($this->endpoint)
        ->assertForbidden();

    $this->getJson($this->endpoint.'/'.$idcita)
        ->assertForbidden();

    $this->patchJson(
        $this->endpoint.'/'.$idcita.'/realizar'
    )->assertForbidden();
})->with([
    'paciente',
    'administrador',
    'auxiliar',
]);

it('lists only appointments assigned to the authenticated professional', function () {
    $propia = crearCitaGestionProfesional(
        $this->profesional
    );

    $otroProfesional = crearProfesionalGestionCitas();

    crearCitaGestionProfesional($otroProfesional);

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.idcita', $propia)
        ->assertJsonPath('meta.total', 1);
});
it('returns an empty paginated appointment list', function () {
    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});
it('orders appointments from newest to oldest', function () {
    $primera = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-14 09:00:00'
    );

    $segunda = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-15 10:00:00'
    );

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonPath('data.0.idcita', $segunda)
        ->assertJsonPath('data.1.idcita', $primera);
});
it('filters appointments by status', function (
    string $estado
) {
    $idcita = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-14 09:00:00',
        $estado
    );

    crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-14 10:00:00',
        $estado === Cita::ESTADO_PENDIENTE
            ? Cita::ESTADO_CONFIRMADA
            : Cita::ESTADO_PENDIENTE
    );

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?estado='.$estado
        )
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.idcita', $idcita)
        ->assertJsonPath('data.0.estadocita', $estado);
})->with([
    Cita::ESTADO_PENDIENTE,
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);
it('filters appointments by an inclusive date range', function () {
    crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-13 23:59:59'
    );

    $primera = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-14 00:00:00'
    );

    $ultima = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-15 23:59:59'
    );

    crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-16 00:00:00'
    );

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-14&hasta=2026-12-15'
        )
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.idcita', $ultima)
        ->assertJsonPath('data.1.idcita', $primera);
});
it('paginates appointments correctly', function () {
    foreach (range(9, 13) as $hora) {
        crearCitaGestionProfesional(
            $this->profesional,
            sprintf(
                '2026-12-14 %02d:00:00',
                $hora
            )
        );
    }

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?page=2&per_page=2'
        )
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.last_page', 3);
});
it('rejects invalid appointment filters', function (
    array $filtros
) {
    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?'.http_build_query($filtros)
        )
        ->assertUnprocessable();
})->with([
    'invalid status' => [
        ['estado' => 'Eliminada'],
    ],
    'invalid date' => [
        ['desde' => 'fecha-invalida'],
    ],
    'inverted date range' => [
        [
            'desde' => '2026-12-16',
            'hasta' => '2026-12-14',
        ],
    ],
    'invalid page' => [
        ['page' => 0],
    ],
    'invalid page size' => [
        ['per_page' => 51],
    ],
    'unauthorized professional filter' => [
        ['idprofesionalsalud' => 999],
    ],
    'unauthorized patient filter' => [
        ['idpaciente' => 999],
    ],
]);
it('returns the detail of an assigned appointment', function () {
    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $this->withToken($this->token)
        ->getJson($this->endpoint.'/'.$idcita)
        ->assertOk()
        ->assertJsonPath('cita.idcita', $idcita)
        ->assertJsonPath(
            'cita.estadocita',
            Cita::ESTADO_CONFIRMADA
        )
        ->assertJsonPath('cita.puede_realizar', true)
        ->assertJsonStructure([
            'cita' => [
                'idcita',
                'fechacita',
                'estadocita',
                'paciente',
                'servicio',
                'sede',
                'consultorio',
                'puede_realizar',
            ],
        ]);
});

it('does not disclose appointments assigned to other professionals', function () {
    $otroProfesional = crearProfesionalGestionCitas();

    $idcita = crearCitaGestionProfesional(
        $otroProfesional
    );

    $this->withToken($this->token)
        ->getJson($this->endpoint.'/'.$idcita)
        ->assertNotFound();
});
it('allows a professional to complete a confirmed appointment', function () {
    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $this->withToken($this->token)
        ->patchJson(
            $this->endpoint.'/'.$idcita.'/realizar'
        )
        ->assertOk()
        ->assertJsonPath('cita.idcita', $idcita)
        ->assertJsonPath(
            'cita.estadocita',
            Cita::ESTADO_REALIZADA
        )
        ->assertJsonPath('cita.puede_realizar', false);

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => Cita::ESTADO_REALIZADA,
    ]);
});

it('rejects completing appointments that are not confirmed', function (
    string $estado
) {
    $idcita = crearCitaGestionProfesional(
        $this->profesional,
        '2026-12-14 09:00:00',
        $estado
    );

    $this->withToken($this->token)
        ->patchJson(
            $this->endpoint.'/'.$idcita.'/realizar'
        )
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'INVALID_APPOINTMENT_STATE'
        );

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => $estado,
    ]);
})->with([
    Cita::ESTADO_PENDIENTE,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('cannot complete another professionals appointment', function () {
    $otroProfesional = crearProfesionalGestionCitas();

    $idcita = crearCitaGestionProfesional(
        $otroProfesional
    );

    $this->withToken($this->token)
        ->patchJson(
            $this->endpoint.'/'.$idcita.'/realizar'
        )
        ->assertNotFound();

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => Cita::ESTADO_CONFIRMADA,
    ]);
});

it('respects professional operational permissions', function (
    string $estado,
    bool $permitido
) {
    $usuario = crearProfesionalGestionCitas(
        $estado
    );

    $idcita = crearCitaGestionProfesional(
        $usuario
    );

    $this->withToken(tokenGestionCitas($usuario));

    $this->getJson($this->endpoint.'/'.$idcita)
        ->assertOk()
        ->assertJsonPath(
            'cita.puede_realizar',
            $permitido
        );

    $response = $this->patchJson(
        $this->endpoint.'/'.$idcita.'/realizar'
    );

    if ($permitido) {
        $response->assertOk();
    } else {
        $response->assertForbidden();
    }

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => $permitido
            ? Cita::ESTADO_REALIZADA
            : Cita::ESTADO_CONFIRMADA,
    ]);
})->with([
    'active' => [
        ProfesionalSalud::ESTADO_ACTIVO,
        true,
    ],
    'pending deactivation' => [
        ProfesionalSalud::ESTADO_PENDIENTE,
        true,
    ],
    'inactive' => [
        ProfesionalSalud::ESTADO_INACTIVO,
        false,
    ],
]);

it('rejects arbitrary appointment modifications', function (
    array $datos
) {
    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $this->withToken($this->token)
        ->patchJson(
            $this->endpoint.'/'.$idcita.'/realizar',
            $datos
        )
        ->assertUnprocessable();

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => Cita::ESTADO_CONFIRMADA,
    ]);
})->with([
    [['estadocita' => 'Cancelada']],
    [['idpaciente' => 999]],
    [['idhorariodispo' => 999]],
    [['idservicio' => 999]],
    [['rol' => 'administrador']],
    [['fechacita' => '2026-12-20 10:00:00']],
]);

it('rejects repeated appointment completion', function () {
    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $ruta = $this->endpoint.'/'.$idcita.'/realizar';

    $this->withToken($this->token);

    $this->patchJson($ruta)
        ->assertOk();

    $this->patchJson($ruta)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'INVALID_APPOINTMENT_STATE'
        );

    $this->assertDatabaseHas('cita', [
        'idcita' => $idcita,
        'estadocita' => Cita::ESTADO_REALIZADA,
    ]);
});

it('rejects appointments operations for invalid accounts', function (
    string $condicion
) {
    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    if ($condicion === 'inactive') {
        $this->profesional->update([
            'estado' => 'inactivo',
        ]);
    } else {
        $this->profesional->forceFill([
            'email_verified_at' => null,
        ])->save();
    }

    $this->withToken($this->token);

    $this->getJson($this->endpoint)
        ->assertForbidden();

    $this->getJson($this->endpoint.'/'.$idcita)
        ->assertForbidden();

    $this->patchJson(
        $this->endpoint.'/'.$idcita.'/realizar'
    )->assertForbidden();
})->with([
    'inactive',
    'unverified',
]);

it('requires an existing professional profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
    ]);

    $idcita = crearCitaGestionProfesional(
        $this->profesional
    );

    $this->withToken(tokenGestionCitas($usuario));

    $this->getJson($this->endpoint)
        ->assertForbidden();

    $this->getJson($this->endpoint.'/'.$idcita)
        ->assertForbidden();

    $this->patchJson(
        $this->endpoint.'/'.$idcita.'/realizar'
    )->assertForbidden();
});
