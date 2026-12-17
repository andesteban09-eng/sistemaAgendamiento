<?php

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Tests\Support\SigacTestSchema;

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

test('patient without profile can access dashboard', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
    ]);

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertExactJson([
            'perfil_completo' => false,
            'metricas' => [
                'pendientes' => 0,
            ],
            'proxima_cita' => null,
        ]);
});

test('other roles cannot access patient dashboard', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
    ]);

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertForbidden();
})->with([
    'profesional',
    'administrador',
    'auxiliar',
]);

test('guest cannot access patient dashboard', function () {
    $this->getJson('/api/v1/paciente/dashboard')
        ->assertUnauthorized();
});

test('inactive patient cannot access dashboard', function () {
    $usuario = User::factory()->create();

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $usuario->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertForbidden();
});

test('unverified patient cannot access dashboard', function () {
    $usuario = User::factory()
        ->unverified()
        ->create();

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertForbidden();
});

test('expired token cannot access patient dashboard', function () {
    $usuario = User::factory()->create();

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertUnauthorized();
});

test('patient dashboard cannot be cached', function () {
    $usuario = User::factory()->create();

    $token = $usuario->createToken(
        'Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;

    $respuesta = $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk();

    expect(
        $respuesta->headers
            ->hasCacheControlDirective('no-store')
    )->toBeTrue();

    expect(
        $respuesta->headers
            ->hasCacheControlDirective('private')
    )->toBeTrue();
});

function crearPacienteDashboard(
    User $usuario,
    string $documento
): Paciente {
    return Paciente::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => $documento,
        'telefono' => '3000000000',
        'direccion' => 'Dirección de pruebas',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);
}

function crearContextoDashboard(): array
{
    $usuario = User::factory()->create([
        'rol' => 'profesional',
        'name' => 'Carlos',
        'last_name' => 'Gomez',
    ]);

    $profesional = ProfesionalSalud::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '2000000001',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $sede = Sede::create([
        'nombre' => 'Sede principal',
        'ciudad' => 'Tunja',
        'direccion' => 'Dirección de pruebas',
        'detalles' => 'Sede de pruebas',
        'estadosede' => 'Activo',
    ]);

    $idtiposervicio = DB::table('tiposervicio')
        ->insertGetId([
            'nombre' => 'Consulta',
            'descripcion' => 'Consultas médicas',
            'estadotiposervicio' => 'Activo',
        ], 'idtiposervicio');

    $idservicio = DB::table('servicio')
        ->insertGetId([
            'idtiposervicio' => $idtiposervicio,
            'nombre' => 'Medicina General',
            'precio' => 120000,
            'prerequisitos' => 'Ninguno',
            'estadoservicio' => 'Activo',
        ], 'idservicio');

    return [
        'profesional' => $profesional,
        'sede' => $sede,
        'idtiposervicio' => $idtiposervicio,
        'idservicio' => $idservicio,
    ];
}

function crearCitaDashboard(
    Paciente $paciente,
    array $contexto,
    CarbonInterface $fecha,
    string $estado = Cita::ESTADO_PENDIENTE
): Cita {
    $idhorario = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $contexto['profesional']->idprofesionalsalud,

        'idsede' => $contexto['sede']->idsede,

        'fecha' => $fecha->toDateString(),

        'horainicio' => '0 '.$fecha->format('H:i:s'),

        'consultorio' => '101',
    ], 'idhorariodispo');

    return Cita::create([
        'idpaciente' => $paciente->idpaciente,
        'idtiposervicio' => $contexto['idtiposervicio'],
        'idservicio' => $contexto['idservicio'],
        'idhorariodispo' => $idhorario,
        'fechacita' => $fecha->format('Y-m-d H:i:s'),
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ]);
}

test('patient with profile and no appointments receives empty dashboard', function () {
    $usuario = User::factory()->create();

    crearPacienteDashboard(
        $usuario,
        '1000000001'
    );

    $token = $usuario->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertExactJson([
            'perfil_completo' => true,
            'metricas' => [
                'pendientes' => 0,
            ],
            'proxima_cita' => null,
        ]);
});

test('dashboard returns pending count and nearest appointment', function () {
    $usuario = User::factory()->create();

    $paciente = crearPacienteDashboard(
        $usuario,
        '1000000001'
    );

    $contexto = crearContextoDashboard();

    crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')->addDays(5)
    );

    $proxima = crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')->addDays(2)
    );

    $token = $usuario->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertJsonPath('perfil_completo', true)
        ->assertJsonPath('metricas.pendientes', 2)
        ->assertJsonPath(
            'proxima_cita.idcita',
            (int) $proxima->idcita
        );
});

test('dashboard excludes expired and non pending appointments', function () {
    $usuario = User::factory()->create();

    $paciente = crearPacienteDashboard(
        $usuario,
        '1000000001'
    );

    $contexto = crearContextoDashboard();

    crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')->subMinute()
    );

    crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')
    );

    $estados = [
        Cita::ESTADO_CONFIRMADA,
        Cita::ESTADO_REALIZADA,
        Cita::ESTADO_CANCELADA,
        Cita::ESTADO_NO_ASISTIO,
    ];

    foreach ($estados as $indice => $estado) {
        crearCitaDashboard(
            $paciente,
            $contexto,
            now('America/Bogota')->addDays($indice + 1),
            $estado
        );
    }

    $token = $usuario->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertJsonPath('metricas.pendientes', 0)
        ->assertJsonPath('proxima_cita', null);
});

test('patient dashboard never exposes other patient appointments', function () {
    $usuario = User::factory()->create();

    $otroUsuario = User::factory()->create();

    $paciente = crearPacienteDashboard(
        $usuario,
        '1000000001'
    );

    $otroPaciente = crearPacienteDashboard(
        $otroUsuario,
        '1000000002'
    );

    $contexto = crearContextoDashboard();

    $citaPropia = crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')->addDays(5)
    );

    crearCitaDashboard(
        $otroPaciente,
        $contexto,
        now('America/Bogota')->addDays(1)
    );

    $token = $usuario->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertJsonPath('metricas.pendientes', 1)
        ->assertJsonPath(
            'proxima_cita.idcita',
            (int) $citaPropia->idcita
        );
});

test('dashboard serializes appointment with correct relations and timezone', function () {
    $usuario = User::factory()->create();

    $paciente = crearPacienteDashboard(
        $usuario,
        '1000000001'
    );

    $contexto = crearContextoDashboard();

    $cita = crearCitaDashboard(
        $paciente,
        $contexto,
        now('America/Bogota')
            ->setDate(2026, 12, 15)
            ->setTime(9, 30, 0)
    );

    $token = $usuario->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertOk()
        ->assertExactJson([
            'perfil_completo' => true,

            'metricas' => [
                'pendientes' => 1,
            ],

            'proxima_cita' => [
                'idcita' => (int) $cita->idcita,
                'idhorariodispo' => (int) $cita->idhorariodispo,
                'fechacita' => '2026-12-15T09:30:00-05:00',
                'estadocita' => 'Pendiente',
                'detalle' => null,
                'numreprogramaciones' => 0,
                'reprogramaciones_restantes' => 3,
                'puede_cancelar' => true,
                'puede_editar_detalle' => true,
                'puede_reprogramar' => true,

                'servicio' => [
                    'idservicio' => (int) $contexto['idservicio'],
                    'nombre' => 'Medicina General',
                ],

                'tipo_servicio' => [
                    'idtiposervicio' => (int) $contexto['idtiposervicio'],
                    'nombre' => 'Consulta',
                ],

                'profesional' => [
                    'idprofesionalsalud' => (int) $contexto['profesional']->idprofesionalsalud,
                    'nombre' => 'Carlos Gomez',
                ],

                'sede' => [
                    'idsede' => (int) $contexto['sede']->idsede,
                    'nombre' => 'Sede principal',
                ],

                'consultorio' => '101',
            ],
        ]);
});

test('revoked token cannot access patient dashboard', function () {
    $usuario = User::factory()->create();

    $token = $usuario->createToken('Test');

    $token->accessToken->delete();

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/paciente/dashboard')
        ->assertUnauthorized();
});

test('web session alone cannot access patient dashboard', function () {
    $usuario = User::factory()->create();

    $this->actingAs($usuario, 'web')
        ->getJson('/api/v1/paciente/dashboard')
        ->assertUnauthorized();
});
