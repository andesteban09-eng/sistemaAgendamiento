<?php

use App\Models\Paciente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\SigacTestSchema;

uses(RefreshDatabase::class);
beforeEach(function () {
    SigacTestSchema::createDisponibilidad();
});

it('rejects unauthenticated catalog requests', function (
    string $endpoint
) {
    $this->getJson($endpoint)
        ->assertUnauthorized();
})->with([
    '/api/v1/paciente/tipos-servicio',
    '/api/v1/paciente/tipos-servicio/1/servicios',
]);

it('rejects users with unauthorized roles', function (
    string $rol,
    string $endpoint
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson($endpoint)
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
    'profesional',
])->with([
    '/api/v1/paciente/tipos-servicio',
    '/api/v1/paciente/tipos-servicio/1/servicios',
]);

it('rejects inactive accounts', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'inactivo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertForbidden();
});

it('rejects unverified accounts', function () {
    $usuario = User::factory()
        ->unverified()
        ->create([
            'rol' => 'paciente',
            'estado' => 'activo',
        ]);

    $token = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertForbidden();
});

it('rejects expired access tokens', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertUnauthorized();
});

it('rejects revoked access tokens', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile'
    );

    $plainTextToken = $token->plainTextToken;

    $token->accessToken->delete();

    $this->withToken($plainTextToken)
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertUnauthorized();
});

function crearPacienteCatalogo(): User
{
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    Paciente::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000000',
        'direccion' => 'Direccion de pruebas',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);

    return $usuario;
}

function tokenPacienteCatalogo(User $usuario): string
{
    return $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function crearTipoCatalogo(
    string $nombre,
    string $estado = 'Activo'
): int {
    return DB::table('tiposervicio')->insertGetId([
        'nombre' => $nombre,
        'descripcion' => 'Descripcion de '.$nombre,
        'estadotiposervicio' => $estado,
    ], 'idtiposervicio');
}

function crearServicioCatalogo(
    int $idtiposervicio,
    string $nombre,
    string $estado = 'Activo'
): int {
    return DB::table('servicio')->insertGetId([
        'idtiposervicio' => $idtiposervicio,
        'nombre' => $nombre,
        'precio' => 120000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => $estado,
    ], 'idservicio');
}

it('returns only active service types', function () {
    $usuario = crearPacienteCatalogo();

    $idtipo = crearTipoCatalogo('Consulta medica');

    crearTipoCatalogo(
        'Laboratorio',
        'Inactivo'
    );

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertOk()
        ->assertExactJson([
            'tipos_servicio' => [
                [
                    'idtiposervicio' => $idtipo,
                    'nombre' => 'Consulta medica',
                    'descripcion' => 'Descripcion de Consulta medica',
                ],
            ],
        ]);
});

it('returns service types in alphabetical order', function () {
    $usuario = crearPacienteCatalogo();

    crearTipoCatalogo('Odontologia');
    crearTipoCatalogo('Laboratorio');
    crearTipoCatalogo('Consulta');

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertOk()
        ->assertJsonCount(3, 'tipos_servicio')
        ->assertJsonPath(
            'tipos_servicio.0.nombre',
            'Consulta'
        )
        ->assertJsonPath(
            'tipos_servicio.1.nombre',
            'Laboratorio'
        )
        ->assertJsonPath(
            'tipos_servicio.2.nombre',
            'Odontologia'
        );
});

it('returns an empty catalog when no active types exist', function () {
    $usuario = crearPacienteCatalogo();

    crearTipoCatalogo(
        'Consulta',
        'Inactivo'
    );

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson('/api/v1/paciente/tipos-servicio')
        ->assertOk()
        ->assertExactJson([
            'tipos_servicio' => [],
        ]);
});

it('returns only active services belonging to the selected type', function () {
    $usuario = crearPacienteCatalogo();

    $idconsulta = crearTipoCatalogo('Consulta');

    $idlaboratorio = crearTipoCatalogo('Laboratorio');

    $idservicio = crearServicioCatalogo(
        $idconsulta,
        'Medicina General'
    );

    crearServicioCatalogo(
        $idconsulta,
        'Medicina Interna',
        'Inactivo'
    );

    crearServicioCatalogo(
        $idlaboratorio,
        'Hemograma'
    );

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson(
            "/api/v1/paciente/tipos-servicio/{$idconsulta}/servicios"
        )
        ->assertOk()
        ->assertExactJson([
            'servicios' => [
                [
                    'idservicio' => $idservicio,
                    'idtiposervicio' => $idconsulta,
                    'nombre' => 'Medicina General',
                    'precio' => '120000',
                    'prerequisitos' => 'Ninguno',
                ],
            ],
        ]);
});

it('returns services in alphabetical order', function () {
    $usuario = crearPacienteCatalogo();

    $idtipo = crearTipoCatalogo('Laboratorio');

    crearServicioCatalogo($idtipo, 'Hemograma');
    crearServicioCatalogo($idtipo, 'Glicemia');
    crearServicioCatalogo($idtipo, 'Creatinina');

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson(
            "/api/v1/paciente/tipos-servicio/{$idtipo}/servicios"
        )
        ->assertOk()
        ->assertJsonCount(3, 'servicios')
        ->assertJsonPath(
            'servicios.0.nombre',
            'Creatinina'
        )
        ->assertJsonPath(
            'servicios.1.nombre',
            'Glicemia'
        )
        ->assertJsonPath(
            'servicios.2.nombre',
            'Hemograma'
        );
});

it('returns an empty list when a type has no active services', function () {
    $usuario = crearPacienteCatalogo();

    $idtipo = crearTipoCatalogo('Consulta');

    crearServicioCatalogo(
        $idtipo,
        'Medicina General',
        'Inactivo'
    );

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson(
            "/api/v1/paciente/tipos-servicio/{$idtipo}/servicios"
        )
        ->assertOk()
        ->assertExactJson([
            'servicios' => [],
        ]);
});

it('rejects nonexistent service types', function () {
    $usuario = crearPacienteCatalogo();

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson(
            '/api/v1/paciente/tipos-servicio/999999/servicios'
        )
        ->assertNotFound();
});

it('rejects inactive service types even when their services are active', function () {
    $usuario = crearPacienteCatalogo();

    $idtipo = crearTipoCatalogo(
        'Consulta',
        'Inactivo'
    );

    crearServicioCatalogo(
        $idtipo,
        'Medicina General'
    );

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson(
            "/api/v1/paciente/tipos-servicio/{$idtipo}/servicios"
        )
        ->assertNotFound();
});

it('requires a complete patient profile to access the catalog', function (
    string $endpoint
) {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson($endpoint)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );
})->with([
    '/api/v1/paciente/tipos-servicio',
    '/api/v1/paciente/tipos-servicio/1/servicios',
]);

it('rejects web sessions without bearer tokens', function (
    string $endpoint
) {
    $usuario = crearPacienteCatalogo();

    $this->actingAs($usuario, 'web')
        ->getJson($endpoint)
        ->assertUnauthorized();
})->with([
    '/api/v1/paciente/tipos-servicio',
    '/api/v1/paciente/tipos-servicio/1/servicios',
]);

it('prevents catalog responses from being cached', function (
    string $endpoint
) {
    $usuario = crearPacienteCatalogo();

    $idtipo = crearTipoCatalogo('Consulta');

    $endpoint = str_replace(
        '{id}',
        (string) $idtipo,
        $endpoint
    );

    $respuesta = $this->withToken(
        tokenPacienteCatalogo($usuario)
    )
        ->getJson($endpoint)
        ->assertOk();

    expect(
        $respuesta->headers
            ->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $respuesta->headers
            ->hasCacheControlDirective('private')
    )->toBeTrue();
})->with([
    '/api/v1/paciente/tipos-servicio',
    '/api/v1/paciente/tipos-servicio/{id}/servicios',
]);
