<?php

use App\Exceptions\AgendamientoException;
use App\Jobs\EnviarNotificacionCitaAgendada;
use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\PerfilServicio;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\Citas\GestionCitasService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\SigacTestSchema;

uses(RefreshDatabase::class);

beforeEach(function () {
    SigacTestSchema::createCitas();

    $this->travelTo(
        Carbon::parse(
            '2026-12-12 08:00:00',
            'America/Bogota'
        )
    );

    config([
        'queue.connections.database.driver' => 'database',
        'queue.connections.database.connection' => 'sqlite',
    ]);

    $this->usuarioPaciente = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->paciente = Paciente::create([
        'idusuario' => $this->usuarioPaciente->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000002',
        'telefono' => '3000000002',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);

    $this->token = $this->usuarioPaciente
        ->createToken(
            'SIGAC Mobile',
            ['*'],
            now()->addDays(7)
        )->plainTextToken;

    $this->usuarioProfesional = User::factory()->create([
        'name' => 'Carlos',
        'last_name' => 'Rodriguez',
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->profesional = ProfesionalSalud::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
        'idusuario' => $this->usuarioProfesional->id,
    ]);

    $this->sede = Sede::create([
        'nombre' => 'Sede Principal',
        'ciudad' => 'Tunja',
        'direccion' => 'Direccion de prueba',
        'detalles' => 'Sede de pruebas',
        'estadosede' => 'Activo',
    ]);

    $this->tipoServicio = TipoServicio::create([
        'nombre' => 'Consulta',
        'descripcion' => 'Consulta medica',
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
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,

        'idservicio' => $this->servicio->idservicio,

        'idtiposervicio' => $this->tipoServicio->idtiposervicio,

        'fechaasignacion' => now()->toDateString(),

        'estadoperfil' => 'Activo',
    ]);

    $this->agenda = Agenda::create([
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,

        'idsede' => $this->sede->idsede,

        'fecha' => '2026-12-15',

        'horainicio' => '0 10:00:00',

        'consultorio' => '101',
    ]);

    $this->endpoint = '/api/v1/paciente/citas';

    $this->datos = [
        'idtiposervicio' => (int) $this->tipoServicio->idtiposervicio,

        'idservicio' => (int) $this->servicio->idservicio,

        'idhorariodispo' => (int) $this->agenda->idhorariodispo,

        'detalle' => 'Observaciones de prueba',
    ];
});

afterEach(function () {
    $this->travelBack();
});

it('creates an appointment for the authenticated patient', function () {
    $response = $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos);

    $response
        ->assertCreated()
        ->assertJsonPath(
            'cita.estadocita',
            Cita::ESTADO_PENDIENTE
        )
        ->assertJsonPath(
            'cita.fechacita',
            '2026-12-15T10:00:00-05:00'
        )
        ->assertJsonPath(
            'cita.servicio.nombre',
            'Medicina General'
        )
        ->assertJsonPath(
            'cita.tipo_servicio.nombre',
            'Consulta'
        )
        ->assertJsonPath(
            'cita.profesional.nombre',
            'Carlos Rodriguez'
        )
        ->assertJsonPath(
            'cita.sede.nombre',
            'Sede Principal'
        )
        ->assertJsonPath(
            'cita.consultorio',
            '101'
        );

    $this->assertDatabaseCount('cita', 1);

    $this->assertDatabaseHas('cita', [
        'idcita' => $response->json('cita.idcita'),

        'idpaciente' => $this->paciente->idpaciente,

        'idservicio' => $this->servicio->idservicio,

        'idtiposervicio' => $this->tipoServicio->idtiposervicio,

        'idhorariodispo' => $this->agenda->idhorariodispo,

        'fechacita' => '2026-12-15 10:00:00',

        'detalle' => 'Observaciones de prueba',

        'estadocita' => Cita::ESTADO_PENDIENTE,

        'numreprogramaciones' => 0,
    ]);

    $jobs = DB::table('jobs')
        ->where('queue', 'notificaciones')
        ->get();

    expect($jobs)->toHaveCount(2);

    foreach ($jobs as $job) {
        $payload = json_decode(
            $job->payload,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        expect($payload['displayName'])
            ->toBe(EnviarNotificacionCitaAgendada::class);
    }
});

it('accepts appointments without observations', function () {
    $datos = $this->datos;

    unset($datos['detalle']);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertCreated();

    $this->assertDatabaseHas('cita', [
        'idpaciente' => $this->paciente->idpaciente,
        'detalle' => 'Sin observaciones',
    ]);
});

it('normalizes empty observations', function () {
    $datos = array_replace($this->datos, [
        'detalle' => '   ',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertCreated();

    $this->assertDatabaseHas('cita', [
        'detalle' => 'Sin observaciones',
    ]);
});

it('does not allow booking the same schedule twice', function () {
    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertCreated();

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SCHEDULE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 1);

    expect(
        DB::table('jobs')
            ->where('queue', 'notificaciones')
            ->count()
    )->toBe(2);
});

it('rejects nonexistent schedules', function () {
    $datos = array_replace($this->datos, [
        'idhorariodispo' => 999999,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SCHEDULE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects expired schedules', function () {
    $this->agenda->update([
        'fecha' => '2026-12-12',
        'horainicio' => '0 07:00:00',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409);

    $this->assertDatabaseCount('cita', 0);
});

it('rejects schedules at their exact starting time', function () {
    $this->agenda->update([
        'fecha' => '2026-12-12',
        'horainicio' => '0 08:00:00',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409);

    $this->assertDatabaseCount('cita', 0);
});

it('rejects inactive services', function () {
    $this->servicio->update([
        'estadoservicio' => 'Inactivo',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SERVICE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects inactive service categories', function () {
    $this->tipoServicio->update([
        'estadotiposervicio' => 'Inactivo',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SERVICE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects mismatched service categories', function () {
    $otroTipo = TipoServicio::create([
        'nombre' => 'Laboratorio',
        'descripcion' => 'Examenes',
        'estadotiposervicio' => 'Activo',
    ]);

    $datos = array_replace($this->datos, [
        'idtiposervicio' => $otroTipo->idtiposervicio,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SERVICE_TYPE_MISMATCH'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects unavailable locations', function (string $estado) {
    $this->sede->update([
        'estadosede' => $estado,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SEDE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
})->with([
    'Inactivo',
    'Pendiente',
]);

it('rejects unavailable professionals', function (string $estado) {
    $this->profesional->update([
        'estadoprofesionalsalud' => $estado,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PROFESSIONAL_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
})->with([
    'Inactivo',
    'Pendiente',
]);

it('rejects professionals with inactive accounts', function () {
    $this->usuarioProfesional->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PROFESSIONAL_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects professionals without an active service assignment', function () {
    $this->perfilServicio->update([
        'estadoperfil' => 'Inactivo',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'SCHEDULE_UNAVAILABLE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects unauthenticated booking requests', function () {
    $this->postJson(
        $this->endpoint,
        $this->datos
    )->assertUnauthorized();

    $this->assertDatabaseCount('cita', 0);
});

it('rejects unauthorized roles', function (string $rol) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile'
    )->plainTextToken;

    $this->withToken($token)
        ->postJson($this->endpoint, $this->datos)
        ->assertForbidden();

    $this->assertDatabaseCount('cita', 0);
})->with([
    'administrador',
    'auxiliar',
    'profesional',
]);

it('rejects inactive patient accounts', function () {
    $this->usuarioPaciente->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertForbidden();

    $this->assertDatabaseCount('cita', 0);
});

it('rejects unverified patient accounts', function () {
    $this->usuarioPaciente->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertForbidden();

    $this->assertDatabaseCount('cita', 0);
});

it('requires a complete patient profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile'
    )->plainTextToken;

    $this->withToken($token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );

    $this->assertDatabaseCount('cita', 0);
});

it('rejects manipulation of protected attributes', function (
    string $campo,
    mixed $valor
) {
    $datos = array_replace($this->datos, [
        $campo => $valor,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    $this->assertDatabaseCount('cita', 0);
})->with([
    ['idpaciente', 999],
    ['idusuario', 999],
    ['estadocita', 'Realizada'],
    ['fechacita', '2027-01-01 10:00:00'],
    ['numreprogramaciones', 3],
    ['rol', 'administrador'],
]);

it('requires mandatory booking attributes', function (
    string $campo
) {
    $datos = $this->datos;

    unset($datos[$campo]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    $this->assertDatabaseCount('cita', 0);
})->with([
    'idtiposervicio',
    'idservicio',
    'idhorariodispo',
]);

it('rejects invalid booking identifiers', function (
    string $campo,
    mixed $valor
) {
    $datos = array_replace($this->datos, [
        $campo => $valor,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    $this->assertDatabaseCount('cita', 0);
})->with([
    ['idtiposervicio', 0],
    ['idservicio', -1],
    ['idhorariodispo', 'invalid'],
]);

it('rejects observations longer than 100 characters', function () {
    $datos = array_replace($this->datos, [
        'detalle' => str_repeat('a', 101),
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('detalle');

    $this->assertDatabaseCount('cita', 0);
});

it('does not create appointments with an invalid queue configuration', function () {
    config([
        'queue.connections.database.connection' => 'invalid_connection',
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertStatus(500);

    $this->assertDatabaseCount('cita', 0);
    $this->assertDatabaseCount('jobs', 0);
});

it('rolls back the appointment and notifications when enqueueing fails', function () {
    DB::unprepared("
        CREATE TEMP TRIGGER fail_second_notification
        BEFORE INSERT ON jobs
        WHEN NEW.queue = 'notificaciones'
        AND (
            SELECT COUNT(*)
            FROM jobs
            WHERE queue = 'notificaciones'
        ) >= 1
        BEGIN
            SELECT RAISE(
                ABORT,
                'Simulated notification failure'
            );
        END
    ");

    try {
        $this->withToken($this->token)
            ->postJson($this->endpoint, $this->datos)
            ->assertStatus(500);

        $this->assertDatabaseCount('cita', 0);
        $this->assertDatabaseCount('jobs', 0);
    } finally {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS fail_second_notification'
        );
    }
});
function crearHorarioAlternativoPaciente(
    Servicio $servicio,
    Sede $sede,
    string $hora = '10:00:00'
): Agenda {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $profesional = ProfesionalSalud::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000003',
        'telefono' => '3000000003',
        'estadoprofesionalsalud' => 'Activo',
        'idusuario' => $usuario->id,
    ]);

    PerfilServicio::create([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,
        'idservicio' => $servicio->idservicio,
        'idtiposervicio' => $servicio->idtiposervicio,
        'fechaasignacion' => now()->toDateString(),
        'estadoperfil' => 'Activo',
    ]);

    return Agenda::create([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,
        'idsede' => $sede->idsede,
        'fecha' => '2026-12-15',
        'horainicio' => '0 '.$hora,
        'consultorio' => '202',
    ]);
}
it('rejects simultaneous appointments for different services', function () {
    $otroServicio = Servicio::create([
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Odontologia',
        'precio' => 60000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ]);

    $otroHorario = crearHorarioAlternativoPaciente(
        $otroServicio,
        $this->sede
    );

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertCreated();

    $datos = array_replace($this->datos, [
        'idservicio' => (int) $otroServicio->idservicio,
        'idhorariodispo' => (int) $otroHorario->idhorariodispo,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_SCHEDULE_CONFLICT'
        );

    $this->assertDatabaseCount('cita', 1);
    $this->assertDatabaseCount('jobs', 2);
});
it('determines patient conflicts according to appointment status', function (
    string $estado,
    bool $permitido
) {
    $otroHorario = crearHorarioAlternativoPaciente(
        $this->servicio,
        $this->sede
    );

    Cita::create([
        'idpaciente' => $this->paciente->idpaciente,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'idservicio' => $this->servicio->idservicio,
        'idhorariodispo' => $this->agenda->idhorariodispo,
        'fechacita' => '2026-12-15 10:00:00',
        'detalle' => 'Sin observaciones',
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ]);

    $datos = array_replace($this->datos, [
        'idhorariodispo' => (int) $otroHorario->idhorariodispo,
    ]);

    $response = $this->withToken($this->token)
        ->postJson($this->endpoint, $datos);

    if ($permitido) {
        $response->assertCreated();

        $this->assertDatabaseCount('cita', 2);
        $this->assertDatabaseCount('jobs', 2);
    } else {
        $response->assertStatus(409)
            ->assertJsonPath(
                'code',
                'PATIENT_SCHEDULE_CONFLICT'
            );

        $this->assertDatabaseCount('cita', 1);
        $this->assertDatabaseCount('jobs', 0);
    }
})->with([
    [Cita::ESTADO_PENDIENTE, false],
    [Cita::ESTADO_CONFIRMADA, false],
    [Cita::ESTADO_REALIZADA, false],
    [Cita::ESTADO_NO_ASISTIO, false],
    [Cita::ESTADO_CANCELADA, true],
]);
it('allows the same patient to book different starting times', function () {
    $otroHorario = crearHorarioAlternativoPaciente(
        $this->servicio,
        $this->sede,
        '11:00:00'
    );

    $this->withToken($this->token)
        ->postJson($this->endpoint, $this->datos)
        ->assertCreated();

    $datos = array_replace($this->datos, [
        'idhorariodispo' => (int) $otroHorario->idhorariodispo,
    ]);

    $this->withToken($this->token)
        ->postJson($this->endpoint, $datos)
        ->assertCreated();

    $this->assertDatabaseCount('cita', 2);
    $this->assertDatabaseCount('jobs', 4);
});
it('allows different patients to book independent simultaneous schedules', function () {
    $otroHorario = crearHorarioAlternativoPaciente(
        $this->servicio,
        $this->sede
    );

    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $otroPaciente = Paciente::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000004',
        'telefono' => '3000000004',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);

    $gestion = app(
        GestionCitasService::class
    );

    $gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $gestion->agendar(
        $otroPaciente,
        array_replace($this->datos, [
            'idhorariodispo' => (int) $otroHorario->idhorariodispo,
        ])
    );

    $this->assertDatabaseCount('cita', 2);
    $this->assertDatabaseCount('jobs', 4);
});
it('rejects rescheduling to a time already occupied by the patient', function () {
    $otroHorario = crearHorarioAlternativoPaciente(
        $this->servicio,
        $this->sede
    );

    $horarioOriginal = Agenda::create([
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,
        'idsede' => $this->sede->idsede,
        'fecha' => '2026-12-15',
        'horainicio' => '0 11:00:00',
        'consultorio' => '101',
    ]);

    $gestion = app(
        GestionCitasService::class
    );

    $gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $cita = $gestion->agendar(
        $this->paciente,
        array_replace($this->datos, [
            'idhorariodispo' => (int) $horarioOriginal->idhorariodispo,
        ])
    );

    try {
        $gestion->actualizar(
            $cita,
            [
                'idhorariodispo' => (int) $otroHorario->idhorariodispo,
                'detalle' => 'Intento de reprogramacion',
            ],
            (int) $this->paciente->idpaciente
        );

        $this->fail('Se permitió una reprogramación simultánea.');
    } catch (AgendamientoException $e) {
        expect($e->errorCode)
            ->toBe('PATIENT_SCHEDULE_CONFLICT');
    }

    $this->assertDatabaseHas('cita', [
        'idcita' => $cita->idcita,
        'idhorariodispo' => $horarioOriginal->idhorariodispo,
        'fechacita' => '2026-12-15 11:00:00',
        'numreprogramaciones' => 0,
    ]);

    $this->assertDatabaseCount('cita', 2);
    $this->assertDatabaseCount('jobs', 4);
});

it('excludes the appointment itself when rescheduling', function () {
    $otroHorario = crearHorarioAlternativoPaciente(
        $this->servicio,
        $this->sede
    );

    $gestion = app(
        GestionCitasService::class
    );

    $cita = $gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $gestion->actualizar(
        $cita,
        [
            'idhorariodispo' => (int) $otroHorario->idhorariodispo,
            'detalle' => 'Cambio de profesional',
        ],
        (int) $this->paciente->idpaciente
    );

    $this->assertDatabaseHas('cita', [
        'idcita' => $cita->idcita,
        'idhorariodispo' => $otroHorario->idhorariodispo,
        'fechacita' => '2026-12-15 10:00:00',
        'numreprogramaciones' => 1,
    ]);

    $this->assertDatabaseCount('cita', 1);
});
