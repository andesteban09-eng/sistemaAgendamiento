<?php

use App\Jobs\EnviarNotificacionCitaCancelada;
use App\Jobs\EnviarNotificacionPush;
use App\Jobs\EnviarRecordatorioCita;
use App\Models\Cita;
use App\Models\Dispositivo;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\Channels\FirebaseChannel;
use App\Notifications\CitaCanceladaNotification;
use App\Notifications\CitaEstadoNotification;
use App\Notifications\CitaRecordatorioNotification;
use App\Services\Citas\GestionAtencionesService;
use App\Services\Citas\GestionCitasService;
use App\Services\Citas\InasistenciaCitasService;
use App\Services\Citas\RecordatoriosCitasService;
use App\Services\Notificaciones\FirebaseMessagingService;
use App\Services\Profesionales\GestionProfesionalesService;
use App\Services\Sedes\GestionSedesService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();
    SigacTestSchema::createCitas();
    config([
        'queue.connections.database.connection' => 'sqlite',
        'queue.connections.database.table' => 'jobs',
    ]);

    $this->travelTo(
        now('America/Bogota')
            ->setDate(2026, 12, 3)
            ->setTime(8, 0, 0)
    );

    $this->notificadorReal = Notification::getFacadeRoot();

    Notification::fake();

    $this->usuarioPaciente = User::factory()->create([
        'name' => 'Carlos',
        'email' => 'paciente@example.com',
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->paciente = Paciente::create([
        'idusuario' => $this->usuarioPaciente->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000000',
        'direccion' => 'Dirección de pruebas',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);

    $usuarioProfesional = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->profesional = ProfesionalSalud::create([
        'idusuario' => $usuarioProfesional->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000002',
        'telefono' => '3000000001',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->sede = Sede::create([
        'nombre' => 'Sede principal',
        'ciudad' => 'Tunja',
        'direccion' => 'Dirección de pruebas',
        'detalles' => 'Sede de pruebas',
        'estadosede' => 'Activo',
    ]);

    $this->idtiposervicio = DB::table('tiposervicio')
        ->insertGetId([
            'nombre' => 'Consulta',
            'descripcion' => 'Consultas médicas',
            'estadotiposervicio' => 'Activo',
        ], 'idtiposervicio');

    $this->idservicio = DB::table('servicio')
        ->insertGetId([
            'idtiposervicio' => $this->idtiposervicio,
            'nombre' => 'Medicina General',
            'precio' => 120000,
            'prerequisitos' => 'Ninguno',
            'estadoservicio' => 'Activo',
        ], 'idservicio');

    $this->gestionSedes = app(
        GestionSedesService::class
    );

    $this->gestionProfesionales = app(
        GestionProfesionalesService::class
    );
});

afterEach(function () {
    $this->travelBack();
});

function crearDispositivoRecordatorio(
    User $usuario
): Dispositivo {
    $sesion = $usuario->createToken(
        'SIGAC Mobile',
        ['*'],
        now()->addDays(7)
    );

    $token = 'fcm-recordatorio-' . $usuario->id;

    return $usuario->dispositivos()->create([
        'personal_access_token_id' => $sesion->accessToken->id,
        'fcm_token' => $token,
        'token_hash' => hash('sha256', $token),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);
}
function crearCitaNotificacion(
    Paciente $paciente,
    ProfesionalSalud $profesional,
    Sede $sede,
    int $idtiposervicio,
    int $idservicio,
    $fecha,
    string $estado = Cita::ESTADO_PENDIENTE
): Cita {
    $idhorario = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,

        'idsede' => $sede->idsede,

        'fecha' => $fecha->format('Y-m-d'),

        'horainicio' => '0 ' . $fecha->format('H:i:s'),

        'consultorio' => '101',
    ], 'idhorariodispo');

    return Cita::create([
        'idpaciente' => $paciente->idpaciente,
        'idtiposervicio' => $idtiposervicio,
        'idservicio' => $idservicio,
        'idhorariodispo' => $idhorario,
        'fechacita' => $fecha->format('Y-m-d H:i:s'),
        'estadocita' => $estado,
        'numreprogramaciones' => 0,
    ]);
}

function contarJobsNotificacion(): int
{
    return DB::table('jobs')
        ->where('queue', 'notificaciones')
        ->count();
}

function ejecutarJobNotificacion(Cita $cita): void
{
    (new EnviarNotificacionCitaCancelada(
        (int) $cita->idcita
    ))->handle();
}

it('queues a notification when a sede is deactivated', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    $estado = $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    expect($estado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and(contarJobsNotificacion())
        ->toBe(2);

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        Notification::assertSentTo(
            $usuario,
            CitaCanceladaNotification::class,
            function ($notification, $channels) use ($cita) {
                return $notification->idcita === (int) $cita->idcita
                    && $channels === [
                        'database',
                        FirebaseChannel::class,
                    ];
            }
        );
    }
});

it('queues a notification when a professional is deactivated', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $estado = $this->gestionProfesionales
        ->solicitarDesactivacion($this->profesional);

    expect($estado)->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and(contarJobsNotificacion())
        ->toBe(2);

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        Notification::assertSentTo(
            $usuario,
            CitaCanceladaNotification::class,
            function ($notification, $channels) use ($cita) {
                return $notification->idcita === (int) $cita->idcita
                    && $channels === [
                        'database',
                        FirebaseChannel::class,
                    ];
            }
        );
    }
});

it('queues a job for each cancelled appointment', function () {
    $otroUsuario = User::factory()->create([
        'email' => 'otro-paciente@example.com',
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $otroPaciente = Paciente::create([
        'idusuario' => $otroUsuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000003',
        'telefono' => '3000000002',
        'direccion' => 'Otra dirección',
        'ciudad' => 'Tunja',
        'estadopaciente' => 'Activo',
        'fecharegistro' => now(),
    ]);

    $primera = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(2)
    );

    $segunda = crearCitaNotificacion(
        $otroPaciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    expect($primera->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and($segunda->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and(contarJobsNotificacion())
        ->toBe(4);

    ejecutarJobNotificacion($primera);
    ejecutarJobNotificacion($segunda);

    Notification::assertSentOnDemandTimes(
        CitaCanceladaNotification::class,
        2
    );

    foreach (
        [
            $primera->idcita => $this->usuarioPaciente->email,
            $segunda->idcita => $otroUsuario->email,
        ] as $idcita => $email
    ) {
        Notification::assertSentOnDemand(
            CitaCanceladaNotification::class,
            function ($notification, $channels, $notifiable) use ($idcita, $email) {
                return $notification->idcita === (int) $idcita
                    && $notifiable->routes['mail'] === $email;
            }
        );
    }
});

it('does not queue notifications while blockers exist', function (
    string $estado,
    int $horas
) {
    crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours($horas),
        $estado
    );

    $futura = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $resultado = $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    expect($resultado)->toBe('Pendiente')
        ->and($futura->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and(contarJobsNotificacion())
        ->toBe(0);

    Notification::assertNothingSent();
})->with([
    'pending within 24 hours' => ['Pendiente', 23],
    'confirmed appointment' => ['Confirmada', 1],
]);

it('does not notify historical or expired appointments', function (
    string $estado,
    string $estadoEsperado
) {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->subHour(),
        $estado
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    expect($cita->fresh()->estadocita)
        ->toBe($estadoEsperado)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    Notification::assertNotSentTo(
        $this->usuarioPaciente,
        CitaCanceladaNotification::class
    );

    Notification::assertNotSentTo(
        $this->profesional->user,
        CitaCanceladaNotification::class
    );

    Notification::assertNotSentTo(
        $this->profesional->user,
        CitaEstadoNotification::class
    );

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );
})->with([
    'expired' => ['Pendiente', 'NoAsistio'],
    'cancelled' => ['Cancelada', 'Cancelada'],
    'completed' => ['Realizada', 'Realizada'],
    'no show' => ['NoAsistio', 'NoAsistio'],
]);

it('queues notifications when pending deactivation is completed', function () {
    $bloqueante = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->subHour(),
        'Confirmada'
    );

    $futura = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionProfesionales
        ->solicitarDesactivacion($this->profesional);

    expect(contarJobsNotificacion())->toBe(0);

    $bloqueante->update([
        'estadocita' => 'Realizada',
    ]);

    expect(
        $this->gestionProfesionales->procesarPendientes()
    )->toBe(1);

    expect($futura->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and(contarJobsNotificacion())
        ->toBe(2);
});

it('does not enqueue duplicate jobs on repeated deactivation', function () {
    crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    $this->gestionProfesionales
        ->solicitarDesactivacion($this->profesional);

    $this->gestionSedes->procesarPendientes();

    $this->gestionProfesionales->procesarPendientes();

    expect(contarJobsNotificacion())->toBe(2);
});

it('rolls back cancellation and queued notification together', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    expect(function () use ($cita) {
        DB::transaction(function () use ($cita) {
            $this->gestionSedes
                ->solicitarDesactivacion($this->sede);

            expect($cita->fresh()->estadocita)
                ->toBe('Cancelada')
                ->and(contarJobsNotificacion())
                ->toBe(2);

            throw new RuntimeException(
                'Rollback de prueba.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de prueba.'
    );

    expect($cita->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and($this->sede->fresh()->estadosede)
        ->toBe('Activo')
        ->and(contarJobsNotificacion())
        ->toBe(0);

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );
});

it('rejects a queue using another database connection', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    config([
        'queue.connections.database.connection' => 'otra_conexion',
    ]);

    expect(fn() => $this->gestionSedes
        ->solicitarDesactivacion($this->sede))
        ->toThrow(LogicException::class);

    expect($cita->fresh()->estadocita)
        ->toBe('Pendiente')
        ->and($this->sede->fresh()->estadosede)
        ->toBe('Activo')
        ->and(contarJobsNotificacion())
        ->toBe(0);
});

it('sends cancellation information to the correct patient', function () {
    $fecha = now('America/Bogota')->addDays(3);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        $fecha,
        'Cancelada'
    );

    ejecutarJobNotificacion($cita);

    Notification::assertSentOnDemand(
        CitaCanceladaNotification::class,
        function ($notification, $channels, $notifiable) use ($cita, $fecha) {
            $mail = $notification->toMail($notifiable);

            return $notification->idcita === (int) $cita->idcita
                && $notifiable->routes['mail']
                === $this->usuarioPaciente->email
                && $channels === ['mail']
                && $mail->subject
                === 'SIGAC | Notificación de cancelación de cita'
                && in_array(
                    'Fecha: ' . $fecha->format('d/m/Y'),
                    $mail->introLines,
                    true
                )
                && in_array(
                    'Hora: ' . $fecha->format('g:i A'),
                    $mail->introLines,
                    true
                )
                && in_array(
                    'Sede: Sede principal',
                    $mail->introLines,
                    true
                );
        }
    );
});

it('does not send a notification for an appointment that is not cancelled', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    ejecutarJobNotificacion($cita);

    Notification::assertNothingSent();
});

it('does not send appointment information to an unverified email', function () {
    $this->usuarioPaciente->forceFill([
        'email_verified_at' => null,
    ])->save();

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3),
        'Cancelada'
    );

    ejecutarJobNotificacion($cita);

    Notification::assertNothingSent();
});

it('preserves cancellation when notification delivery fails', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    expect($cita->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and($this->sede->fresh()->estadosede)
        ->toBe('Inactivo')
        ->and(contarJobsNotificacion())
        ->toBe(2);

    $notificaciones = Mockery::mock(
        Dispatcher::class
    );

    $notificaciones
        ->shouldReceive('send')
        ->once()
        ->withArgs(function ($notifiable, $notification) use ($cita) {
            return $notifiable instanceof AnonymousNotifiable
                && $notifiable->routes['mail']
                === $this->usuarioPaciente->email
                && $notification instanceof CitaCanceladaNotification
                && $notification->idcita === (int) $cita->idcita;
        })
        ->andThrow(
            new RuntimeException('SMTP no disponible.')
        );

    app()->instance(
        Dispatcher::class,
        $notificaciones
    );

    expect(fn() => ejecutarJobNotificacion($cita))
        ->toThrow(
            RuntimeException::class,
            'No fue posible enviar la notificación de cancelación.'
        );

    expect($cita->fresh()->estadocita)
        ->toBe('Cancelada')
        ->and($this->sede->fresh()->estadosede)
        ->toBe('Inactivo')
        ->and(contarJobsNotificacion())
        ->toBe(2);
});

it('stores cancellation history for both recipients', function (
    string $motivo
) {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    if ($motivo === 'sede') {
        $this->gestionSedes
            ->solicitarDesactivacion($this->sede);
    } else {
        $this->gestionProfesionales
            ->solicitarDesactivacion($this->profesional);
    }

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA)
        ->and(contarJobsNotificacion())
        ->toBe(2)
        ->and(DB::table('notifications')->count())
        ->toBe(2);

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        $notificacion = $usuario->notifications()
            ->sole();

        expect($notificacion->data['tipo'])
            ->toBe('cita_cancelada')
            ->and($notificacion->data['motivo'])
            ->toBe($motivo)
            ->and($notificacion->data['idcita'])
            ->toBe((int) $cita->idcita)
            ->and($notificacion->read_at)
            ->toBeNull();
    }
})->with([
    'sede',
    'profesional',
]);
it('rolls back cancellation history and jobs atomically', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    expect(function () use ($cita) {
        DB::transaction(function () use ($cita) {
            $this->gestionSedes
                ->solicitarDesactivacion($this->sede);

            expect($cita->fresh()->estadocita)
                ->toBe(Cita::ESTADO_CANCELADA)
                ->and(contarJobsNotificacion())
                ->toBe(2)
                ->and(DB::table('notifications')->count())
                ->toBe(2);

            throw new RuntimeException(
                'Rollback de prueba.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de prueba.'
    );

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE)
        ->and($this->sede->fresh()->estadosede)
        ->toBe('Activo')
        ->and(contarJobsNotificacion())
        ->toBe(0)
        ->and(DB::table('notifications')->count())
        ->toBe(0);
});

it('sends cancellation email to the assigned professional', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3),
        Cita::ESTADO_CANCELADA
    );

    (new EnviarNotificacionCitaCancelada(
        idcita: (int) $cita->idcita,
        motivo: CitaCanceladaNotification::MOTIVO_PACIENTE,
        destinatario: 'profesional'
    ))->handle();

    Notification::assertSentOnDemand(
        CitaCanceladaNotification::class,
        function ($notification, $channels, $notifiable) use ($cita) {
            return $notification->idcita === (int) $cita->idcita
                && $notification->esProfesional
                && $notification->motivo === 'paciente'
                && $channels === ['mail']
                && $notifiable->routes['mail']
                === $this->profesional->user->email;
        }
    );

    Notification::assertSentOnDemandTimes(
        CitaCanceladaNotification::class,
        1
    );
});
it('does not duplicate cancellation history on repeated deactivation', function () {
    Notification::swap($this->notificadorReal);

    crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    $this->gestionProfesionales
        ->solicitarDesactivacion($this->profesional);

    $this->gestionSedes->procesarPendientes();

    $this->gestionProfesionales->procesarPendientes();

    expect(contarJobsNotificacion())
        ->toBe(2)
        ->and(DB::table('notifications')->count())
        ->toBe(2);
});
it('stores notifications when a patient cancels an appointment', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    app(GestionCitasService::class)->cancelar(
        $cita,
        (int) $this->paciente->idpaciente
    );

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA)
        ->and(contarJobsNotificacion())
        ->toBe(2)
        ->and(DB::table('notifications')->count())
        ->toBe(2);

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        $notificacion = $usuario->notifications()->sole();

        expect($notificacion->data['tipo'])
            ->toBe('cita_cancelada')
            ->and($notificacion->data['motivo'])
            ->toBe('paciente')
            ->and($notificacion->data['idcita'])
            ->toBe((int) $cita->idcita);
    }
});
it('links cancellation push messages to stored notifications', function () {
    Notification::swap($this->notificadorReal);

    Bus::fake([
        EnviarNotificacionPush::class,
    ]);

    $usuario = $this->usuarioPaciente;

    $token = $usuario->createToken(
        'Android',
        ['*'],
        now()->addDays(7)
    )->accessToken;

    $dispositivo = Dispositivo::create([
        'user_id' => $usuario->id,
        'personal_access_token_id' => $token->id,
        'fcm_token' => 'token-fcm-cancelacion',
        'token_hash' => hash(
            'sha256',
            'token-fcm-cancelacion'
        ),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3)
    );

    $this->gestionSedes
        ->solicitarDesactivacion($this->sede);

    $notificacion = $usuario->notifications()->sole();

    Bus::assertDispatched(
        EnviarNotificacionPush::class,
        function ($job) use ($dispositivo, $notificacion) {
            return $job->idDispositivo === (int) $dispositivo->id
                && $job->datos['tipo'] === 'cita_cancelada'
                && $job->datos['notificacion_id']
                === (string) $notificacion->id;
        }
    );

    Bus::assertDispatchedTimes(
        EnviarNotificacionPush::class,
        1
    );

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CANCELADA)
        ->and(DB::table('notifications')->count())
        ->toBe(2)
        ->and(contarJobsNotificacion())
        ->toBe(2);
});

it('supports legacy cancellation jobs without recipient or reason', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addDays(3),
        Cita::ESTADO_CANCELADA
    );

    $clase = new ReflectionClass(
        EnviarNotificacionCitaCancelada::class
    );

    $job = $clase->newInstanceWithoutConstructor();

    $clase->getProperty('idcita')->setValue(
        $job,
        (int) $cita->idcita
    );

    $job = unserialize(serialize($job));

    $job->handle();

    Notification::assertSentOnDemand(
        CitaCanceladaNotification::class,
        function ($notification, $channels, $notifiable) {
            return $notification->motivo === 'disponibilidad'
                && ! $notification->esProfesional
                && $channels === ['mail']
                && $notifiable->routes['mail']
                === $this->usuarioPaciente->email;
        }
    );

    Notification::assertSentOnDemandTimes(
        CitaCanceladaNotification::class,
        1
    );
});

it('notifies both recipients when arrival is confirmed', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHour()
    );

    $resultado = app(GestionAtencionesService::class)
        ->confirmar($cita);

    expect($resultado)
        ->toBeTrue()
        ->and($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_CONFIRMADA)
        ->and(DB::table('notifications')->count())
        ->toBe(2)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        $notificacion = $usuario->notifications()->sole();

        expect($notificacion->data['tipo'])
            ->toBe('cita_confirmada')
            ->and($notificacion->data['idcita'])
            ->toBe((int) $cita->idcita)
            ->and($notificacion->read_at)
            ->toBeNull();
    }
});
it('notifies the patient when confirming an expired appointment', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->subMinute()
    );

    $resultado = app(GestionAtencionesService::class)
        ->confirmar($cita);

    expect($resultado)
        ->toBeFalse()
        ->and($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO)
        ->and(DB::table('notifications')->count())
        ->toBe(1)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    expect($notificacion->data['tipo'])
        ->toBe('cita_no_asistio')
        ->and($this->profesional->user->notifications()->count())
        ->toBe(0);
});
it('notifies only the patient when an appointment is completed', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->subMinute(),
        Cita::ESTADO_CONFIRMADA
    );

    $resultado = app(GestionAtencionesService::class)
        ->realizar(
            $this->profesional->user,
            (int) $cita->idcita
        );

    expect($resultado)
        ->toBeInstanceOf(Cita::class)
        ->and($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_REALIZADA)
        ->and(DB::table('notifications')->count())
        ->toBe(1)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    expect($notificacion->data['tipo'])
        ->toBe('cita_realizada')
        ->and($this->profesional->user->notifications()->count())
        ->toBe(0);

    expect(
        app(GestionAtencionesService::class)->realizar(
            $this->profesional->user,
            (int) $cita->idcita
        )
    )->toBeNull();

    expect(DB::table('notifications')->count())
        ->toBe(1);
});

it('stores only one notification when processing expired appointments repeatedly', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->subMinute()
    );

    $inasistencias = app(InasistenciaCitasService::class);

    expect($inasistencias->procesarVencidas())
        ->toBe(1)
        ->and($inasistencias->procesarVencidas())
        ->toBe(0)
        ->and($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_NO_ASISTIO)
        ->and(DB::table('notifications')->count())
        ->toBe(1);

    expect(
        $this->usuarioPaciente
            ->notifications()
            ->sole()
            ->data['tipo']
    )->toBe('cita_no_asistio');
});

it('rolls back arrival confirmation and notification history together', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHour()
    );

    expect(function () use ($cita) {
        DB::transaction(function () use ($cita) {
            app(GestionAtencionesService::class)
                ->confirmar($cita);

            expect($cita->fresh()->estadocita)
                ->toBe(Cita::ESTADO_CONFIRMADA)
                ->and(DB::table('notifications')->count())
                ->toBe(2);

            throw new RuntimeException(
                'Rollback de prueba.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de prueba.'
    );

    expect($cita->fresh()->estadocita)
        ->toBe(Cita::ESTADO_PENDIENTE)
        ->and(DB::table('notifications')->count())
        ->toBe(0);
});

it('processes a reminder exactly twenty four hours before an appointment', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    $resultado = app(RecordatoriosCitasService::class)
        ->procesar($cita);

    expect($resultado)
        ->toBeTrue()
        ->and($cita->recordatorios()->count())
        ->toBe(1)
        ->and(DB::table('notifications')->count())
        ->toBe(1)
        ->and(contarJobsNotificacion())
        ->toBe(1);

    $recordatorio = $cita->recordatorios()->sole();

    expect($recordatorio->version)
        ->toBe(0)
        ->and($recordatorio->anticipacion)
        ->toBe(1440);

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    expect($notificacion->data['tipo'])
        ->toBe('cita_recordatorio')
        ->and($notificacion->data['anticipacion'])
        ->toBe(1440)
        ->and($notificacion->data['idcita'])
        ->toBe((int) $cita->idcita)
        ->and($this->profesional->user->notifications()->count())
        ->toBe(0);
});
it('notifies both recipients exactly two hours before an appointment', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(2)
    );

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeTrue();

    expect($cita->recordatorios()->count())
        ->toBe(1)
        ->and(DB::table('notifications')->count())
        ->toBe(2)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    foreach (
        [
            $this->usuarioPaciente,
            $this->profesional->user,
        ] as $usuario
    ) {
        $notificacion = $usuario->notifications()->sole();

        expect($notificacion->data['tipo'])
            ->toBe('cita_recordatorio')
            ->and($notificacion->data['anticipacion'])
            ->toBe(120);
    }
});

it('does not process the same appointment reminder twice', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    $recordatorios = app(RecordatoriosCitasService::class);

    expect($recordatorios->procesarProximas())
        ->toBe(1)
        ->and($recordatorios->procesarProximas())
        ->toBe(0)
        ->and($recordatorios->procesarProximas())
        ->toBe(0)
        ->and($cita->recordatorios()->count())
        ->toBe(1)
        ->and(DB::table('notifications')->count())
        ->toBe(1)
        ->and(contarJobsNotificacion())
        ->toBe(1);
});
it('does not process reminders for ineligible appointments', function (
    string $estado,
    int $minutos
) {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addMinutes($minutos),
        $estado
    );

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeFalse();

    expect($cita->recordatorios()->count())
        ->toBe(0)
        ->and(DB::table('notifications')->count())
        ->toBe(0)
        ->and(contarJobsNotificacion())
        ->toBe(0);
})->with([
    'outside reminder window' => [
        Cita::ESTADO_PENDIENTE,
        1441,
    ],
    'exact appointment start' => [
        Cita::ESTADO_PENDIENTE,
        0,
    ],
    'expired appointment' => [
        Cita::ESTADO_PENDIENTE,
        -1,
    ],
    'confirmed appointment' => [
        Cita::ESTADO_CONFIRMADA,
        60,
    ],
    'completed appointment' => [
        Cita::ESTADO_REALIZADA,
        60,
    ],
    'cancelled appointment' => [
        Cita::ESTADO_CANCELADA,
        60,
    ],
    'missed appointment' => [
        Cita::ESTADO_NO_ASISTIO,
        -60,
    ],
]);

it('processes both reminder windows for the same appointment version', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    $recordatorios = app(RecordatoriosCitasService::class);

    expect($recordatorios->procesar($cita))
        ->toBeTrue();

    $this->travel(22)->hours();

    expect($recordatorios->procesar($cita))
        ->toBeTrue()
        ->and($recordatorios->procesar($cita))
        ->toBeFalse()
        ->and($cita->recordatorios()->count())
        ->toBe(2)
        ->and(DB::table('notifications')->count())
        ->toBe(3)
        ->and(contarJobsNotificacion())
        ->toBe(1);

    expect(
        $cita->recordatorios()
            ->orderBy('anticipacion')
            ->pluck('anticipacion')
            ->map(fn($valor) => (int) $valor)
            ->all()
    )->toBe([120, 1440]);
});

it('allows a new reminder after the appointment version changes', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    $recordatorios = app(RecordatoriosCitasService::class);

    expect($recordatorios->procesar($cita))
        ->toBeTrue();

    $cita->update([
        'numreprogramaciones' => 1,
    ]);

    expect($recordatorios->procesar($cita))
        ->toBeTrue()
        ->and($recordatorios->procesar($cita))
        ->toBeFalse()
        ->and($cita->recordatorios()->count())
        ->toBe(2)
        ->and(DB::table('notifications')->count())
        ->toBe(2)
        ->and(contarJobsNotificacion())
        ->toBe(2);

    expect(
        $cita->recordatorios()
            ->orderBy('version')
            ->pluck('version')
            ->map(fn($valor) => (int) $valor)
            ->all()
    )->toBe([0, 1]);
});

it('rolls back reminder processing history and queued emails together', function () {
    Notification::swap($this->notificadorReal);

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    expect(function () use ($cita) {
        DB::transaction(function () use ($cita) {
            expect(
                app(RecordatoriosCitasService::class)
                    ->procesar($cita)
            )->toBeTrue();

            expect($cita->recordatorios()->count())
                ->toBe(1)
                ->and(DB::table('notifications')->count())
                ->toBe(1)
                ->and(contarJobsNotificacion())
                ->toBe(1);

            throw new RuntimeException(
                'Rollback de recordatorio.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de recordatorio.'
    );

    expect($cita->recordatorios()->count())
        ->toBe(0)
        ->and(DB::table('notifications')->count())
        ->toBe(0)
        ->and(contarJobsNotificacion())
        ->toBe(0);

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeTrue();
});

it('sends the email reminder for a valid appointment', function () {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    (new EnviarRecordatorioCita(
        idcita: (int) $cita->idcita,
        version: 0,
        idUsuario: (int) $this->usuarioPaciente->id
    ))->handle();

    Notification::assertSentOnDemand(
        CitaRecordatorioNotification::class,
        function ($notificacion, $canales, $destinatario) use ($cita) {
            return $notificacion->idcita === (int) $cita->idcita
                && $notificacion->anticipacion === 1440
                && $canales === ['mail']
                && $destinatario->routes['mail']
                === $this->usuarioPaciente->email;
        }
    );
});

it('does not send obsolete appointment reminder emails', function (
    string $estado,
    int $version,
    int $minutos
) {
    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addMinutes($minutos),
        $estado
    );

    $cita->update([
        'numreprogramaciones' => $version,
    ]);

    (new EnviarRecordatorioCita(
        idcita: (int) $cita->idcita,
        version: 0,
        idUsuario: (int) $this->usuarioPaciente->id
    ))->handle();

    Notification::assertNothingSent();
})->with([
    'cancelled' => [
        Cita::ESTADO_CANCELADA,
        0,
        1440,
    ],
    'rescheduled' => [
        Cita::ESTADO_PENDIENTE,
        1,
        1440,
    ],
    'confirmed' => [
        Cita::ESTADO_CONFIRMADA,
        0,
        1440,
    ],
    'expired' => [
        Cita::ESTADO_PENDIENTE,
        0,
        -1,
    ],
    'inside two hour window' => [
        Cita::ESTADO_PENDIENTE,
        0,
        120,
    ],
    'outside reminder window' => [
        Cita::ESTADO_PENDIENTE,
        0,
        1441,
    ],
]);

it('sends a push notification for a valid appointment reminder', function () {
    Notification::swap($this->notificadorReal);

    $dispositivo = crearDispositivoRecordatorio(
        $this->usuarioPaciente
    );

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeTrue();

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    $datos = [
        'tipo' => 'cita_recordatorio',
        'titulo' => 'Recordatorio de cita',
        'mensaje' => 'Tienes una cita médica próxima.',
        'notificacion_id' => (string) $notificacion->id,
    ];

    $trabajo = new EnviarNotificacionPush(
        (int) $dispositivo->id,
        (int) $this->usuarioPaciente->id,
        $dispositivo->token_hash,
        $datos
    );

    $trabajo->withFakeQueueInteractions();

    $firebase = Mockery::mock(
        FirebaseMessagingService::class
    );

    $firebase->shouldReceive('enviar')
        ->once()
        ->with(
            $dispositivo->fcm_token,
            'Recordatorio de cita',
            'Tienes una cita médica próxima.',
            [
                'tipo' => 'cita_recordatorio',
                'notificacion_id' => (string) $notificacion->id,
            ]
        )
        ->andReturn([
            'name' => 'projects/sigac-testing/messages/123',
        ]);

    $trabajo->handle($firebase);

    $trabajo->assertNotFailed();
    $trabajo->assertNotReleased();

    expect(contarJobsNotificacion())->toBe(2);
});

it('discards obsolete appointment reminder push notifications', function (
    string $estado,
    int $version,
    int $horasTranscurridas
) {
    Notification::swap($this->notificadorReal);

    $dispositivo = crearDispositivoRecordatorio(
        $this->usuarioPaciente
    );

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeTrue();

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    $cita->update([
        'estadocita' => $estado,
        'numreprogramaciones' => $version,
    ]);

    $this->travel($horasTranscurridas)->hours();

    $trabajo = new EnviarNotificacionPush(
        (int) $dispositivo->id,
        (int) $this->usuarioPaciente->id,
        $dispositivo->token_hash,
        [
            'tipo' => 'cita_recordatorio',
            'notificacion_id' => (string) $notificacion->id,
        ]
    );

    $trabajo->withFakeQueueInteractions();

    $firebase = Mockery::mock(
        FirebaseMessagingService::class
    );

    $firebase->shouldNotReceive('enviar');

    $trabajo->handle($firebase);

    $trabajo->assertNotFailed();
    $trabajo->assertNotReleased();

    expect(
        $this->usuarioPaciente->notifications()->count()
    )->toBe(1);
})->with([
    'cancelled' => [
        Cita::ESTADO_CANCELADA,
        0,
        0,
    ],
    'rescheduled' => [
        Cita::ESTADO_PENDIENTE,
        1,
        0,
    ],
    'confirmed' => [
        Cita::ESTADO_CONFIRMADA,
        0,
        0,
    ],
    'completed' => [
        Cita::ESTADO_REALIZADA,
        0,
        0,
    ],
    'expired' => [
        Cita::ESTADO_PENDIENTE,
        0,
        24,
    ],
    'reminder window changed' => [
        Cita::ESTADO_PENDIENTE,
        0,
        22,
    ],
]);

it('does not send a reminder belonging to another user', function () {
    Notification::swap($this->notificadorReal);

    $usuarioProfesional = $this->profesional->user;

    $dispositivo = crearDispositivoRecordatorio(
        $usuarioProfesional
    );

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    expect(
        app(RecordatoriosCitasService::class)
            ->procesar($cita)
    )->toBeTrue();

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    $trabajo = new EnviarNotificacionPush(
        (int) $dispositivo->id,
        (int) $usuarioProfesional->id,
        $dispositivo->token_hash,
        [
            'tipo' => 'cita_recordatorio',
            'notificacion_id' => (string) $notificacion->id,
        ]
    );

    $trabajo->withFakeQueueInteractions();

    $firebase = Mockery::mock(
        FirebaseMessagingService::class
    );

    $firebase->shouldNotReceive('enviar');

    $trabajo->handle($firebase);

    $trabajo->assertNotFailed();
    $trabajo->assertNotReleased();
});

it('rolls back reminder history and all delivery jobs together', function () {
    Notification::swap($this->notificadorReal);

    crearDispositivoRecordatorio(
        $this->usuarioPaciente
    );

    $cita = crearCitaNotificacion(
        $this->paciente,
        $this->profesional,
        $this->sede,
        $this->idtiposervicio,
        $this->idservicio,
        now('America/Bogota')->addHours(24)
    );

    expect(function () use ($cita) {
        DB::transaction(function () use ($cita) {
            expect(
                app(RecordatoriosCitasService::class)
                    ->procesar($cita)
            )->toBeTrue();

            expect($cita->recordatorios()->count())
                ->toBe(1)
                ->and(DB::table('notifications')->count())
                ->toBe(1)
                ->and(contarJobsNotificacion())
                ->toBe(2);

            throw new RuntimeException(
                'Rollback de correo y push.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de correo y push.'
    );

    expect($cita->recordatorios()->count())
        ->toBe(0)
        ->and(DB::table('notifications')->count())
        ->toBe(0)
        ->and(contarJobsNotificacion())
        ->toBe(0)
        ->and(Dispositivo::count())
        ->toBe(1);
});
