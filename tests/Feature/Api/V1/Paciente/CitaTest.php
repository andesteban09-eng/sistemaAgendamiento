<?php

use App\Jobs\EnviarNotificacionCitaReprogramada;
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

    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->paciente = crearPacienteGestionCitas(
        $this->usuario,
        '1000000001'
    );

    $this->otroUsuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->otroPaciente = crearPacienteGestionCitas(
        $this->otroUsuario,
        '1000000002'
    );

    $this->token = $this->usuario
        ->createToken(
            'SIGAC Mobile',
            ['*'],
            now()->addDays(7)
        )->plainTextToken;

    $usuarioProfesional = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
        'name' => 'Carlos',
        'last_name' => 'Rodriguez',
    ]);

    $this->profesional = ProfesionalSalud::create([
        'idusuario' => $usuarioProfesional->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '2000000001',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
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

    PerfilServicio::create([
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,
        'idservicio' => $this->servicio->idservicio,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'fechaasignacion' => now()->toDateString(),
        'estadoperfil' => 'Activo',
    ]);

    $this->endpoint = '/api/v1/paciente/citas';

    $this->agenda = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-15 10:00:00'
    );

    $this->cita = crearCitaGestionPaciente(
        $this->paciente,
        $this->servicio,
        $this->agenda
    );

    $this->urlCita = $this->endpoint
        .'/'.$this->cita->idcita;
});

afterEach(function () {
    $this->travelBack();
});

function crearPacienteGestionCitas(
    User $usuario,
    string $documento
): Paciente {
    return Paciente::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => $documento,
        'telefono' => '3000000000',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);
}

function crearHorarioGestionCitas(
    ProfesionalSalud $profesional,
    Sede $sede,
    string $fechaHora
): Agenda {
    $fecha = Carbon::parse(
        $fechaHora,
        'America/Bogota'
    );

    return Agenda::create([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,
        'idsede' => $sede->idsede,
        'fecha' => $fecha->toDateString(),
        'horainicio' => '0 '.$fecha->format('H:i:s'),
        'consultorio' => '101',
    ]);
}

function crearCitaGestionPaciente(
    Paciente $paciente,
    Servicio $servicio,
    Agenda $agenda,
    string $estado = Cita::ESTADO_PENDIENTE,
    int $reprogramaciones = 0
): Cita {
    $fecha = Carbon::parse(
        $agenda->fecha->toDateString()
            .' '.substr($agenda->horainicio, 2),
        'America/Bogota'
    );

    return Cita::create([
        'idpaciente' => $paciente->idpaciente,
        'idtiposervicio' => $servicio->idtiposervicio,
        'idservicio' => $servicio->idservicio,
        'idhorariodispo' => $agenda->idhorariodispo,
        'fechacita' => $fecha->format('Y-m-d H:i:s'),
        'detalle' => 'Observaciones originales',
        'estadocita' => $estado,
        'numreprogramaciones' => $reprogramaciones,
    ]);
}

it('rejects unauthenticated appointment operations', function (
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
    ['GET', '/1/disponibilidad'],
    ['PATCH', '/1'],
    ['PATCH', '/1/cancelar'],
]);

it('rejects unauthorized roles', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $token = $usuario
        ->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson($this->endpoint)
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
    'profesional',
]);

it('rejects inactive patient accounts', function () {
    $this->usuario->update([
        'estado' => 'inactivo',
    ]);

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertForbidden();
});

it('rejects unverified patient accounts', function () {
    $this->usuario->forceFill([
        'email_verified_at' => null,
    ])->save();

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertForbidden();
});

it('rejects expired tokens', function () {
    $token = $this->usuario->createToken(
        'Expired',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('rejects revoked tokens', function () {
    $this->usuario->tokens()->delete();

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertUnauthorized();
});

it('requires a complete patient profile', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
    ]);

    $token = $usuario
        ->createToken('Test')
        ->plainTextToken;

    $this->withToken($token)
        ->getJson($this->endpoint)
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );
});

it('lists only appointments owned by the authenticated patient', function () {
    $horario = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    crearCitaGestionPaciente(
        $this->otroPaciente,
        $this->servicio,
        $horario
    );

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath(
            'data.0.idcita',
            (int) $this->cita->idcita
        );
});

it('rejects access to another patient appointment', function (
    string $metodo,
    string $sufijo,
    array $datos
) {
    $horario = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    $citaAjena = crearCitaGestionPaciente(
        $this->otroPaciente,
        $this->servicio,
        $horario
    );

    $url = $this->endpoint
        .'/'.$citaAjena->idcita
        .$sufijo;

    $this->withToken($this->token)
        ->json($metodo, $url, $datos)
        ->assertNotFound();

    expect($citaAjena->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE);

    expect($citaAjena->fresh()->detalle)
        ->toBe('Observaciones originales');
})->with([
    ['GET', '', []],

    [
        'GET',
        '/disponibilidad?desde=2026-12-13&hasta=2026-12-20',
        [],
    ],

    [
        'PATCH',
        '',
        ['detalle' => 'Modificacion no autorizada'],
    ],

    ['PATCH', '/cancelar', []],
]);

it('returns not found for nonexistent appointments', function () {
    $this->withToken($this->token)
        ->getJson($this->endpoint.'/999999')
        ->assertNotFound();
});

it('returns appointments ordered by descending date', function () {
    $horario = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-20 10:00:00'
    );

    $cita = crearCitaGestionPaciente(
        $this->paciente,
        $this->servicio,
        $horario
    );

    $this->withToken($this->token)
        ->getJson($this->endpoint)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath(
            'data.0.idcita',
            (int) $cita->idcita
        )
        ->assertJsonPath(
            'data.1.idcita',
            (int) $this->cita->idcita
        );
});

it('filters appointments by status', function (
    string $estado
) {
    $this->cita->update([
        'estadocita' => $estado,
    ]);

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?estado='.$estado
        )
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath(
            'data.0.estadocita',
            $estado
        );
})->with([
    Cita::ESTADO_PENDIENTE,
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('returns an empty result when filters do not match', function () {
    $this->withToken($this->token)
        ->getJson($this->endpoint.'?estado=Realizada')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});

it('filters appointments by inclusive date range', function () {
    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-15&hasta=2026-12-15'
        )
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('excludes appointments outside the date range', function () {
    $this->withToken($this->token)
        ->getJson(
            $this->endpoint
                .'?desde=2026-12-16&hasta=2026-12-20'
        )
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('supports an upper date limit without a lower limit', function () {
    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?hasta=2026-12-15'
        )
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('paginates patient appointments', function () {
    foreach ([16, 17, 18] as $dia) {
        $horario = crearHorarioGestionCitas(
            $this->profesional,
            $this->sede,
            "2026-12-{$dia} 10:00:00"
        );

        crearCitaGestionPaciente(
            $this->paciente,
            $this->servicio,
            $horario
        );
    }

    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?page=2&per_page=2'
        )
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 4);
});

it('rejects invalid appointment filters', function (
    string $consulta,
    string $campo
) {
    $this->withToken($this->token)
        ->getJson(
            $this->endpoint.'?'.$consulta
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    ['estado=Invalido', 'estado'],
    ['desde=incorrecto', 'desde'],
    ['hasta=incorrecto', 'hasta'],
    ['desde=2026-12-20&hasta=2026-12-15', 'hasta'],
    ['page=0', 'page'],
    ['per_page=51', 'per_page'],
    ['per_page=0', 'per_page'],
    ['idpaciente=999', 'idpaciente'],
    ['idusuario=999', 'idusuario'],
]);

it('returns appointment details and management permissions', function () {
    $this->withToken($this->token)
        ->getJson($this->urlCita)
        ->assertOk()
        ->assertJsonPath(
            'cita.idcita',
            (int) $this->cita->idcita
        )
        ->assertJsonPath(
            'cita.idhorariodispo',
            (int) $this->agenda->idhorariodispo
        )
        ->assertJsonPath(
            'cita.fechacita',
            '2026-12-15T10:00:00-05:00'
        )
        ->assertJsonPath(
            'cita.detalle',
            'Observaciones originales'
        )
        ->assertJsonPath('cita.numreprogramaciones', 0)
        ->assertJsonPath('cita.reprogramaciones_restantes', 3)
        ->assertJsonPath('cita.puede_reprogramar', true)
        ->assertJsonPath('cita.puede_cancelar', true)
        ->assertJsonPath('cita.puede_editar_detalle', true)
        ->assertJsonPath(
            'cita.servicio.nombre',
            'Medicina General'
        )
        ->assertJsonPath(
            'cita.profesional.nombre',
            'Carlos Rodriguez'
        );
});

it('disables management permissions for non pending appointments', function (
    string $estado
) {
    $this->cita->update([
        'estadocita' => $estado,
    ]);

    $this->withToken($this->token)
        ->getJson($this->urlCita)
        ->assertOk()
        ->assertJsonPath('cita.puede_reprogramar', false)
        ->assertJsonPath('cita.puede_cancelar', false)
        ->assertJsonPath('cita.puede_editar_detalle', false);
})->with([
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('allows cancellation after reaching the rescheduling limit', function () {
    $this->cita->update([
        'numreprogramaciones' => 3,
    ]);

    $this->withToken($this->token)
        ->getJson($this->urlCita)
        ->assertOk()
        ->assertJsonPath('cita.reprogramaciones_restantes', 0)
        ->assertJsonPath('cita.puede_reprogramar', false)
        ->assertJsonPath('cita.puede_cancelar', true)
        ->assertJsonPath('cita.puede_editar_detalle', true);
});

it('prevents caching of appointment details', function () {
    $respuesta = $this->withToken($this->token)
        ->getJson($this->urlCita)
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

it('updates observations without consuming a rescheduling attempt', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Nuevas observaciones',
        ])
        ->assertOk()
        ->assertJsonPath(
            'cita.detalle',
            'Nuevas observaciones'
        )
        ->assertJsonPath('cita.numreprogramaciones', 0)
        ->assertJsonPath(
            'cita.idhorariodispo',
            (int) $this->agenda->idhorariodispo
        );

    $this->assertDatabaseHas('cita', [
        'idcita' => $this->cita->idcita,
        'detalle' => 'Nuevas observaciones',
        'numreprogramaciones' => 0,
    ]);

    $this->assertDatabaseCount('jobs', 0);
});

it('normalizes empty observations', function (
    ?string $detalle
) {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => $detalle,
        ])
        ->assertOk()
        ->assertJsonPath(
            'cita.detalle',
            'Sin observaciones'
        );
})->with([
    [null],
    [''],
    ['   '],
]);

it('allows editing observations after three reschedulings', function () {
    $this->cita->update([
        'numreprogramaciones' => 3,
    ]);

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Observaciones actualizadas',
        ])
        ->assertOk()
        ->assertJsonPath('cita.numreprogramaciones', 3)
        ->assertJsonPath(
            'cita.detalle',
            'Observaciones actualizadas'
        );
});

it('rejects empty appointment updates', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('solicitud');
});

it('rejects observations longer than 100 characters', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => str_repeat('a', 101),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('detalle');
});

it('rejects manipulation of protected appointment attributes', function (
    string $campo,
    mixed $valor
) {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Intento de modificacion',
            $campo => $valor,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($this->cita->fresh()->detalle)
        ->toBe('Observaciones originales');
})->with([
    ['idpaciente', 999],
    ['idusuario', 999],
    ['idservicio', 999],
    ['idtiposervicio', 999],
    ['estadocita', 'Realizada'],
    ['numreprogramaciones', 0],
    ['fechacita', '2027-01-01 10:00:00'],
    ['rol', 'administrador'],
]);

it('reschedules an appointment preserving its observations', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 11:00:00'
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => $destino->idhorariodispo,
        ])
        ->assertOk()
        ->assertJsonPath(
            'cita.idhorariodispo',
            (int) $destino->idhorariodispo
        )
        ->assertJsonPath(
            'cita.fechacita',
            '2026-12-16T11:00:00-05:00'
        )
        ->assertJsonPath(
            'cita.detalle',
            'Observaciones originales'
        )
        ->assertJsonPath('cita.numreprogramaciones', 1)
        ->assertJsonPath('cita.reprogramaciones_restantes', 2)
        ->assertJsonPath('cita.estadocita', 'Pendiente');

    $this->assertDatabaseCount('cita', 1);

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
            ->toBe(EnviarNotificacionCitaReprogramada::class);
    }
});

it('allows three reschedulings and rejects the fourth', function () {
    foreach ([16, 17, 18, 19] as $indice => $dia) {
        $destino = crearHorarioGestionCitas(
            $this->profesional,
            $this->sede,
            "2026-12-{$dia} 10:00:00"
        );

        $respuesta = $this->withToken($this->token)
            ->patchJson($this->urlCita, [
                'idhorariodispo' => $destino->idhorariodispo,
            ]);

        if ($indice < 3) {
            $respuesta
                ->assertOk()
                ->assertJsonPath(
                    'cita.numreprogramaciones',
                    $indice + 1
                )
                ->assertJsonPath(
                    'cita.reprogramaciones_restantes',
                    2 - $indice
                );
        } else {
            $respuesta
                ->assertStatus(409)
                ->assertJsonPath(
                    'code',
                    'RESCHEDULE_LIMIT_REACHED'
                );
        }
    }

    expect(
        (int) $this->cita->fresh()->numreprogramaciones
    )->toBe(3);

    expect(
        $this->cita->fresh()->fechaHoraInicio()
            ->toDateString()
    )->toBe('2026-12-18');

    $this->assertDatabaseCount('cita', 1);
    $this->assertDatabaseCount('jobs', 6);
});

it('does not consume an attempt when retaining the current schedule', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => $this->agenda->idhorariodispo,
            'detalle' => 'Observaciones actualizadas',
        ])
        ->assertOk()
        ->assertJsonPath('cita.numreprogramaciones', 0);

    $this->assertDatabaseCount('jobs', 0);
});

it('rejects rescheduling to an occupied schedule', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    crearCitaGestionPaciente(
        $this->otroPaciente,
        $this->servicio,
        $destino
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => $destino->idhorariodispo,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SCHEDULE_UNAVAILABLE');

    expect(
        (int) $this->cita->fresh()->numreprogramaciones
    )->toBe(0);
});

it('rejects rescheduling to a nonexistent schedule', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => 999999,
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SCHEDULE_UNAVAILABLE');
});

it('rolls back rescheduling when queue configuration is invalid', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    config([
        'queue.connections.database.connection' => 'invalid_connection',
    ]);

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => $destino->idhorariodispo,
        ])
        ->assertStatus(500);

    expect(
        (int) $this->cita->fresh()->idhorariodispo
    )->toBe((int) $this->agenda->idhorariodispo);

    expect(
        (int) $this->cita->fresh()->numreprogramaciones
    )->toBe(0);

    $this->assertDatabaseCount('jobs', 0);
});

it('allows editing exactly 24 hours before the appointment', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:00',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Dentro del plazo',
        ])
        ->assertOk();
});

it('rejects editing one second after the deadline', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:01',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Fuera del plazo',
        ])
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'APPOINTMENT_DEADLINE_EXCEEDED'
        );
});

it('disables all management permissions after the deadline', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:01',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->getJson($this->urlCita)
        ->assertOk()
        ->assertJsonPath('cita.puede_cancelar', false)
        ->assertJsonPath('cita.puede_reprogramar', false)
        ->assertJsonPath('cita.puede_editar_detalle', false);
});

it('rejects modification of non pending appointments', function (
    string $estado
) {
    $this->cita->update([
        'estadocita' => $estado,
    ]);

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'detalle' => 'Modificacion no permitida',
        ])
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'INVALID_APPOINTMENT_STATE'
        );
})->with([
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('returns eligible schedules for rescheduling', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-12 15:00:00'
    );

    $this->withToken($this->token)
        ->getJson(
            $this->urlCita
                .'/disponibilidad'
                .'?desde=2026-12-12&hasta=2026-12-20'
        )
        ->assertOk()
        ->assertJsonPath(
            'idcita',
            (int) $this->cita->idcita
        )
        ->assertJsonCount(1, 'horarios')
        ->assertJsonPath(
            'horarios.0.idhorariodispo',
            (int) $destino->idhorariodispo
        )
        ->assertJsonPath(
            'fechas_disponibles.0',
            '2026-12-16'
        );
});

it('excludes occupied schedules from rescheduling availability', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    crearCitaGestionPaciente(
        $this->otroPaciente,
        $this->servicio,
        $destino
    );

    $this->withToken($this->token)
        ->getJson(
            $this->urlCita
                .'/disponibilidad'
                .'?desde=2026-12-15&hasta=2026-12-20'
        )
        ->assertOk()
        ->assertJsonCount(0, 'horarios');
});

it('rejects availability after reaching the rescheduling limit', function () {
    $this->cita->update([
        'numreprogramaciones' => 3,
    ]);

    $this->withToken($this->token)
        ->getJson(
            $this->urlCita
                .'/disponibilidad'
                .'?desde=2026-12-15&hasta=2026-12-20'
        )
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'RESCHEDULE_LIMIT_REACHED'
        );
});

it('rejects availability after the appointment deadline', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:01',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->getJson(
            $this->urlCita
                .'/disponibilidad'
                .'?desde=2026-12-15&hasta=2026-12-20'
        )
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'APPOINTMENT_DEADLINE_EXCEEDED'
        );
});

it('cancels a pending appointment preserving its history', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertOk()
        ->assertJsonPath('cita.estadocita', 'Cancelada')
        ->assertJsonPath('cita.puede_cancelar', false)
        ->assertJsonPath('cita.puede_reprogramar', false)
        ->assertJsonPath('cita.puede_editar_detalle', false);

    $this->assertDatabaseCount('cita', 1);

    $this->assertDatabaseHas('cita', [
        'idcita' => $this->cita->idcita,
        'estadocita' => Cita::ESTADO_CANCELADA,
        'idhorariodispo' => $this->agenda->idhorariodispo,
    ]);
});

it('allows cancellation after three reschedulings', function () {
    $this->cita->update([
        'numreprogramaciones' => 3,
    ]);

    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertOk()
        ->assertJsonPath('cita.estadocita', 'Cancelada')
        ->assertJsonPath('cita.numreprogramaciones', 3);
});

it('allows cancellation exactly 24 hours before the appointment', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:00',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertOk();
});

it('rejects cancellation one second after the deadline', function () {
    $this->travelTo(
        Carbon::parse(
            '2026-12-14 10:00:01',
            'America/Bogota'
        )
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'APPOINTMENT_DEADLINE_EXCEEDED'
        );
});

it('rejects cancellation of non pending appointments', function (
    string $estado
) {
    $this->cita->update([
        'estadocita' => $estado,
    ]);

    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'INVALID_APPOINTMENT_STATE'
        );
})->with([
    Cita::ESTADO_CONFIRMADA,
    Cita::ESTADO_REALIZADA,
    Cita::ESTADO_CANCELADA,
    Cita::ESTADO_NO_ASISTIO,
]);

it('rejects additional cancellation attributes', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar', [
            'estadocita' => 'Realizada',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('solicitud');
});

it('releases the schedule after cancellation', function () {
    $this->withToken($this->token)
        ->patchJson($this->urlCita.'/cancelar')
        ->assertOk();

    $this->withToken($this->token)
        ->postJson($this->endpoint, [
            'idtiposervicio' => $this->tipoServicio->idtiposervicio,
            'idservicio' => $this->servicio->idservicio,
            'idhorariodispo' => $this->agenda->idhorariodispo,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('cita', 2);

    expect($this->cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA);
});

it('releases the previous schedule after rescheduling', function () {
    $destino = crearHorarioGestionCitas(
        $this->profesional,
        $this->sede,
        '2026-12-16 10:00:00'
    );

    $this->withToken($this->token)
        ->patchJson($this->urlCita, [
            'idhorariodispo' => $destino->idhorariodispo,
        ])
        ->assertOk();

    $this->withToken($this->token)
        ->postJson($this->endpoint, [
            'idtiposervicio' => $this->tipoServicio->idtiposervicio,
            'idservicio' => $this->servicio->idservicio,
            'idhorariodispo' => $this->agenda->idhorariodispo,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('cita', 2);
});
