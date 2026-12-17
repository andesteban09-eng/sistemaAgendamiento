<?php

use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\PerfilServicio;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    $this->endpoint =
        '/api/v1/paciente/servicios/'
        .$this->servicio->idservicio
        .'/disponibilidad';
});

afterEach(function () {
    $this->travelBack();
});

function crearHorarioApi(
    ProfesionalSalud $profesional,
    Sede $sede,
    string $fecha,
    string $hora
): Agenda {
    return Agenda::create([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,

        'idsede' => $sede->idsede,

        'fecha' => $fecha,

        'horainicio' => '0 '.$hora,

        'consultorio' => '101',
    ]);
}

it('returns available schedules with their date and relations', function () {
    $agenda = crearHorarioApi(
        $this->profesional,
        $this->sede,
        '2026-12-15',
        '10:00:00'
    );

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
        )
        ->assertOk()
        ->assertExactJson([
            'idservicio' => (int) $this->servicio->idservicio,
            'desde' => '2026-12-12',
            'hasta' => '2026-12-31',
            'zona_horaria' => 'America/Bogota',

            'fechas_disponibles' => [
                '2026-12-15',
            ],

            'horarios' => [
                [
                    'idhorariodispo' => (int) $agenda->idhorariodispo,

                    'fecha' => '2026-12-15',

                    'fechahora' => '2026-12-15T10:00:00-05:00',

                    'profesional' => [
                        'idprofesionalsalud' => (int) $this->profesional
                            ->idprofesionalsalud,

                        'nombre' => 'Carlos Rodriguez',
                    ],

                    'sede' => [
                        'idsede' => (int) $this->sede->idsede,
                        'nombre' => 'Sede Principal',
                        'ciudad' => 'Tunja',
                        'direccion' => 'Direccion de prueba',
                    ],

                    'consultorio' => '101',
                ],
            ],
        ]);
});

it('excludes expired schedules including the current time', function () {
    foreach (
        [
            '07:00:00',
            '08:00:00',
            '09:00:00',
        ] as $hora
    ) {
        crearHorarioApi(
            $this->profesional,
            $this->sede,
            '2026-12-12',
            $hora
        );
    }

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-12'
        )
        ->assertOk()
        ->assertJsonCount(1, 'horarios')
        ->assertJsonPath(
            'horarios.0.fechahora',
            '2026-12-12T09:00:00-05:00'
        );
});

it('only returns schedules within the requested date range', function () {
    foreach (
        [
            '2026-12-14',
            '2026-12-15',
            '2026-12-16',
            '2026-12-17',
        ] as $fecha
    ) {
        crearHorarioApi(
            $this->profesional,
            $this->sede,
            $fecha,
            '10:00:00'
        );
    }

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-15&hasta=2026-12-16'
        )
        ->assertOk()
        ->assertJsonCount(2, 'horarios')
        ->assertJsonPath('fechas_disponibles', [
            '2026-12-15',
            '2026-12-16',
        ]);
});

it('determines availability according to appointment status', function (
    string $estado,
    int $cantidad
) {
    $agenda = crearHorarioApi(
        $this->profesional,
        $this->sede,
        '2026-12-15',
        '10:00:00'
    );

    Cita::create([
        'idpaciente' => $this->paciente->idpaciente,

        'idtiposervicio' => $this->tipoServicio->idtiposervicio,

        'idservicio' => $this->servicio->idservicio,

        'idhorariodispo' => $agenda->idhorariodispo,

        'fechacita' => '2026-12-15 10:00:00',

        'detalle' => 'Sin observaciones',

        'estadocita' => $estado,

        'numreprogramaciones' => 0,
    ]);

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
        )
        ->assertOk()
        ->assertJsonCount($cantidad, 'horarios');
})->with([
    [Cita::ESTADO_PENDIENTE, 0],
    [Cita::ESTADO_CONFIRMADA, 0],
    [Cita::ESTADO_REALIZADA, 0],
    [Cita::ESTADO_NO_ASISTIO, 0],
    [Cita::ESTADO_CANCELADA, 1],
]);

it('filters available schedules by sede', function () {
    $otraSede = Sede::create([
        'nombre' => 'Sede Duitama',
        'ciudad' => 'Duitama',
        'direccion' => 'Direccion de prueba',
        'detalles' => 'Otra sede',
        'estadosede' => 'Activo',
    ]);

    crearHorarioApi(
        $this->profesional,
        $this->sede,
        '2026-12-15',
        '10:00:00'
    );

    crearHorarioApi(
        $this->profesional,
        $otraSede,
        '2026-12-15',
        '11:00:00'
    );

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
                .'&idsede='.$otraSede->idsede
        )
        ->assertOk()
        ->assertJsonCount(1, 'horarios')
        ->assertJsonPath(
            'horarios.0.sede.idsede',
            (int) $otraSede->idsede
        );
});

it('rejects invalid date ranges', function (
    string $consulta
) {
    $this->withToken($this->token)
        ->getJson($this->endpoint.$consulta)
        ->assertUnprocessable();
})->with([
    '',
    '?desde=2026-12-11&hasta=2026-12-31',
    '?desde=2026-12-15&hasta=2026-12-14',
    '?desde=2026-12-12&hasta=2027-01-12',
    '?desde=12/12/2026&hasta=2026-12-31',
    '?desde=2026-12-12&hasta=2026-12-31&idsede=0',
]);

it('rejects unauthenticated availability requests', function () {
    $this->getJson(
        $this->endpoint
            .'?desde=2026-12-12&hasta=2026-12-31'
    )->assertUnauthorized();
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
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
        )
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
    'profesional',
]);

it('requires a complete patient profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $token = $usuario->createToken(
        'SIGAC Mobile'
    )->plainTextToken;

    $this->withToken($token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
        )
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );
});

it('rejects unavailable services', function () {
    $this->servicio->update([
        'estadoservicio' => 'Inactivo',
    ]);

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-12&hasta=2026-12-31'
        )
        ->assertNotFound();
});
it('filters simultaneous schedules according to the patients appointments', function (
    string $estado,
    int $cantidad
) {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $otroProfesional = ProfesionalSalud::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000003',
        'telefono' => '3000000003',
        'estadoprofesionalsalud' => 'Activo',
        'idusuario' => $usuario->id,
    ]);

    $otroServicio = Servicio::create([
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Odontologia',
        'precio' => 60000,
        'prerequisitos' => 'Ninguno',
        'estadoservicio' => 'Activo',
    ]);

    PerfilServicio::create([
        'idprofesionalsalud' => $otroProfesional->idprofesionalsalud,
        'idservicio' => $otroServicio->idservicio,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'fechaasignacion' => now()->toDateString(),
        'estadoperfil' => 'Activo',
    ]);

    $horarioOcupado = crearHorarioApi(
        $otroProfesional,
        $this->sede,
        '2026-12-15',
        '10:00:00'
    );

    crearHorarioApi(
        $this->profesional,
        $this->sede,
        '2026-12-15',
        '10:00:00'
    );

    Cita::create([
        'idpaciente' => $this->paciente->idpaciente,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'idservicio' => $otroServicio->idservicio,
        'idhorariodispo' => $horarioOcupado->idhorariodispo,
        'fechacita' => '2026-12-15 10:00:00',
        'detalle' => 'Sin observaciones',
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ]);

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-15&hasta=2026-12-15'
        )
        ->assertOk()
        ->assertJsonCount($cantidad, 'horarios')
        ->assertJsonCount($cantidad, 'fechas_disponibles');
})->with([
    [Cita::ESTADO_PENDIENTE, 0],
    [Cita::ESTADO_CONFIRMADA, 0],
    [Cita::ESTADO_REALIZADA, 0],
    [Cita::ESTADO_NO_ASISTIO, 0],
    [Cita::ESTADO_CANCELADA, 1],
]);
