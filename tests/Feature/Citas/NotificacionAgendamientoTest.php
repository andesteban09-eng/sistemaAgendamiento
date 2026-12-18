<?php

use App\Exceptions\AgendamientoException;
use App\Jobs\EnviarNotificacionCitaAgendada;
use App\Jobs\EnviarNotificacionCitaReprogramada;
use App\Jobs\EnviarNotificacionPush;
use App\Models\Cita;
use App\Models\Dispositivo;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\Channels\FirebaseChannel;
use App\Notifications\CitaAgendadaNotification;
use App\Notifications\CitaReprogramadaNotification;
use App\Services\Citas\GestionCitasService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();

    // Emula únicamente los intervalos positivos de un día usados por SIGAC.
    DB::connection('sqlite')->getPdo()->sqliteCreateFunction(
        'NUMTODSINTERVAL',
        static function (int $segundos, string $unidad): string {
            if (strtoupper($unidad) !== 'SECOND' || $segundos < 0 || $segundos >= 86400) {
                throw new InvalidArgumentException('Intervalo no soportado en pruebas.');
            }

            return sprintf(
                '0 %02d:%02d:%02d',
                intdiv($segundos, 3600),
                intdiv($segundos % 3600, 60),
                $segundos % 60
            );
        },
        2
    );

    Schema::create('cita', function (Blueprint $table) {
        $table->id('idcita');

        $table->foreignId('idpaciente')
            ->constrained('paciente', 'idpaciente');

        $table->foreignId('idtiposervicio')
            ->constrained('tiposervicio', 'idtiposervicio');

        $table->foreignId('idservicio')
            ->constrained('servicio', 'idservicio');

        $table->foreignId('idhorariodispo')
            ->constrained('agenda', 'idhorariodispo');

        $table->dateTime('fechacita');

        $table->string('detalle', 100)->nullable();

        $table->enum('estadocita', [
            'Pendiente',
            'Confirmada',
            'Realizada',
            'Cancelada',
            'NoAsistio',
        ])->default('Pendiente');

        $table->unsignedInteger('numreprogramaciones')
            ->default(0);
    });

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

    DB::table('perfilservicio')->insert([
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,
        'idservicio' => $this->idservicio,
        'idtiposervicio' => $this->idtiposervicio,
        'fechaasignacion' => now('America/Bogota')->toDateString(),
        'estadoperfil' => 'Activo',
    ]);

    $this->usuarioProfesional = $usuarioProfesional;
    $fecha = now('America/Bogota')->addDays(3);
    $idhorario = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $this->profesional->idprofesionalsalud,
        'idsede' => $this->sede->idsede,
        'fecha' => $fecha->format('Y-m-d'),
        'horainicio' => '0 ' . $fecha->format('H:i:s'),
        'consultorio' => '101',
    ], 'idhorariodispo');

    $this->datos = [
        'idtiposervicio' => $this->idtiposervicio,
        'idservicio' => $this->idservicio,
        'idhorariodispo' => $idhorario,
    ];
    $this->gestion = app(GestionCitasService::class);
});

afterEach(function () {
    $this->travelBack();
});

function jobsAgendamiento(): int
{
    return DB::table('jobs')->where('queue', 'notificaciones')->count();
}

function ejecutarJobAgendamiento(Cita $cita, string $destinatario): void
{
    (new EnviarNotificacionCitaAgendada(
        (int) $cita->idcita,
        (int) $cita->idhorariodispo,
        $destinatario
    ))->handle();
}

it('persists two notification jobs with the appointment', function () {
    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    expect($cita->fresh()->estadocita)->toBe('Pendiente')
        ->and(jobsAgendamiento())->toBe(2);

    foreach (
        [
            $this->usuarioPaciente,
            $this->usuarioProfesional,
        ] as $usuario
    ) {
        Notification::assertSentTo(
            $usuario,
            CitaAgendadaNotification::class,
            function ($notification, $channels) use ($cita, $usuario) {
                return $notification->idcita === (int) $cita->idcita
                    && $notification->esProfesional === ($usuario->rol === 'profesional')
                    && $channels === [
                        'database',
                        FirebaseChannel::class,
                    ];
            }
        );

        Notification::assertSentToTimes(
            $usuario,
            CitaAgendadaNotification::class,
            1
        );
    }

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );
});

it('rolls back appointment and jobs together', function () {
    expect(function () {
        DB::transaction(function () {
            $this->gestion->agendar($this->paciente, $this->datos);
            expect(jobsAgendamiento())->toBe(2);
            throw new RuntimeException('Rollback de prueba.');
        });
    })->toThrow(RuntimeException::class, 'Rollback de prueba.');
    expect(Cita::count())->toBe(0)->and(jobsAgendamiento())->toBe(0);
});

it('rejects a different queue database', function () {
    config(['queue.connections.database.connection' => 'otra_conexion']);
    expect(fn() => $this->gestion->agendar($this->paciente, $this->datos))
        ->toThrow(LogicException::class);
    expect(Cita::count())->toBe(0)->and(jobsAgendamiento())->toBe(0);
});

it('does not enqueue jobs for rejected bookings', function () {
    $this->datos['idservicio'] = 999999;
    expect(fn() => $this->gestion->agendar($this->paciente, $this->datos))
        ->toThrow(RuntimeException::class);
    expect(Cita::count())->toBe(0)->and(jobsAgendamiento())->toBe(0);
});

it('notifies the correct recipients independently', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    foreach (['paciente' => $this->usuarioPaciente, 'profesional' => $this->usuarioProfesional] as $rol => $usuario) {
        ejecutarJobAgendamiento($cita, $rol);
        Notification::assertSentOnDemand(
            CitaAgendadaNotification::class,
            function ($notification, $channels, $notifiable) use ($cita, $rol, $usuario) {
                $mail = $notification->toMail($notifiable);

                return $notification->idcita === (int) $cita->idcita
                    && $notification->esProfesional === ($rol === 'profesional')
                    && $notifiable->routes['mail'] === $usuario->email
                    && $channels === ['mail']
                    && in_array('Servicio: Medicina General', $mail->introLines, true)
                    && $mail->subject === ($rol === 'profesional'
                        ? 'SIGAC | Nueva cita asignada'
                        : 'SIGAC | Cita agendada exitosamente')
                    && $mail->actionUrl === route($rol === 'profesional'
                        ? 'dashboard' : 'Paciente.citas.index');
            }
        );
    }
    Notification::assertSentOnDemandTimes(CitaAgendadaNotification::class, 2);
});

it('discards obsolete notifications', function (array $cambios) {
    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $cita->update($cambios);

    ejecutarJobAgendamiento($cita, 'paciente');
    ejecutarJobAgendamiento($cita, 'profesional');

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );
})->with([
    'cancelled' => [['estadocita' => 'Cancelada']],
    'rescheduled' => [['numreprogramaciones' => 1]],
    'completed' => [['estadocita' => 'Realizada']],
]);

it('does not notify an unverified or inactive recipient', function (array $cambios) {
    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $this->usuarioPaciente->forceFill($cambios)->save();

    ejecutarJobAgendamiento($cita, 'paciente');

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );

    ejecutarJobAgendamiento($cita, 'profesional');

    Notification::assertSentOnDemandTimes(
        CitaAgendadaNotification::class,
        1
    );

    Notification::assertSentOnDemand(
        CitaAgendadaNotification::class,
        fn($notification, $channels, $notifiable) => $notification->esProfesional
            && $channels === ['mail']
            && $notifiable->routes['mail'] === $this->usuarioProfesional->email
    );
})->with([
    'unverified' => [['email_verified_at' => null]],
    'inactive' => [['estado' => 'inactivo']],
]);

it('discards expired appointments', function () {
    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $this->travelTo(
        now('America/Bogota')->addDays(4)
    );

    ejecutarJobAgendamiento($cita, 'paciente');
    ejecutarJobAgendamiento($cita, 'profesional');

    Notification::assertNothingSentTo(
        new AnonymousNotifiable
    );
});

it('preserves the booking when SMTP fails', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP no disponible.'));
    app()->instance(Dispatcher::class, $dispatcher);
    expect(fn() => ejecutarJobAgendamiento($cita, 'paciente'))
        ->toThrow(RuntimeException::class, 'No fue posible enviar la notificación de agendamiento.');
    expect($cita->fresh()->estadocita)->toBe('Pendiente')
        ->and(jobsAgendamiento())->toBe(2);
});

function horarioReprogramacion($contexto, int $dias = 5, ?int $idprofesional = null): int
{
    return DB::table('agenda')->insertGetId([
        'idprofesionalsalud' => $idprofesional ?? $contexto->profesional->idprofesionalsalud,
        'idsede' => $contexto->sede->idsede,
        'fecha' => now('America/Bogota')->addDays($dias)->toDateString(),
        'horainicio' => '0 10:00:00',
        'consultorio' => '101',
    ], 'idhorariodispo');
}

function trabajosReprogramacion(): array
{
    return DB::table('jobs')->where('queue', 'notificaciones')->orderBy('id')->get()
        ->map(fn($fila) => unserialize(json_decode($fila->payload, true)['data']['command']))
        ->filter(fn($job) => $job instanceof EnviarNotificacionCitaReprogramada)->values()->all();
}

it('persists and sends two rescheduling notifications', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->gestion->actualizar($cita, ['idhorariodispo' => horarioReprogramacion($this)]);
    expect($cita->fresh()->numreprogramaciones)->toBe(1)->and(jobsAgendamiento())->toBe(4);
    foreach (trabajosReprogramacion() as $job) {
        $job->handle();
    }
    Notification::assertSentOnDemandTimes(CitaReprogramadaNotification::class, 2);
    Notification::assertSentOnDemand(CitaReprogramadaNotification::class, function ($n, $channels, $notifiable) {
        return $n->tipo === 'paciente' && $notifiable->routes['mail'] === $this->usuarioPaciente->email
            && in_array('Servicio: Medicina General', $n->toMail($notifiable)->introLines, true)
            && in_array('Reprogramaciones disponibles: 2', $n->toMail($notifiable)->introLines, true);
    });
});

it('does not notify observation-only edits', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->gestion->actualizar($cita, ['idhorariodispo' => $cita->idhorariodispo, 'detalle' => 'Cambio']);
    expect(jobsAgendamiento())->toBe(2)->and($cita->fresh()->numreprogramaciones)->toBe(0);
});

it('rolls back rescheduling and its jobs together', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $destino = horarioReprogramacion($this);
    expect(function () use ($cita, $destino) {
        DB::transaction(function () use ($cita, $destino) {
            $this->gestion->actualizar($cita, ['idhorariodispo' => $destino]);
            expect(jobsAgendamiento())->toBe(4);
            throw new RuntimeException('Rollback reprogramación');
        });
    })->toThrow(RuntimeException::class, 'Rollback reprogramación');
    expect(jobsAgendamiento())->toBe(2)->and($cita->fresh()->numreprogramaciones)->toBe(0);
});

it('discards superseded rescheduling assignments', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->gestion->actualizar($cita, ['idhorariodispo' => horarioReprogramacion($this)]);
    $this->gestion->actualizar($cita, ['idhorariodispo' => horarioReprogramacion($this, 6)]);
    foreach (trabajosReprogramacion() as $job) {
        $job->handle();
    }
    Notification::assertSentOnDemandTimes(CitaReprogramadaNotification::class, 2);
});

it('notifies the former and new professional when assignment changes', function () {
    $usuario = User::factory()->create(['rol' => 'profesional', 'estado' => 'activo']);
    $profesional = ProfesionalSalud::create([
        'idusuario' => $usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000003',
        'telefono' => '3000000002',
        'estadoprofesionalsalud' => 'Activo',
    ]);
    DB::table('perfilservicio')->insert([
        'idprofesionalsalud' => $profesional->idprofesionalsalud,
        'idservicio' => $this->idservicio,
        'idtiposervicio' => $this->idtiposervicio,
        'fechaasignacion' => now('America/Bogota')->toDateString(),
        'estadoperfil' => 'Activo',
    ]);
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->gestion->actualizar($cita, ['idhorariodispo' => horarioReprogramacion($this, 5, (int) $profesional->idprofesionalsalud)]);
    expect(jobsAgendamiento())->toBe(5);
    foreach (trabajosReprogramacion() as $job) {
        $job->handle();
    }
    Notification::assertSentOnDemandTimes(CitaReprogramadaNotification::class, 3);
    Notification::assertSentOnDemand(CitaReprogramadaNotification::class, fn($n, $c, $r) => $n->tipo === 'retirada' && $r->routes['mail'] === $this->usuarioProfesional->email);
    Notification::assertSentOnDemand(CitaReprogramadaNotification::class, fn($n, $c, $r) => $n->tipo === 'profesional' && $r->routes['mail'] === $usuario->email);
});

it('persists booking notifications for both recipients', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    expect(DB::table('notifications')->count())->toBe(2)
        ->and(jobsAgendamiento())->toBe(2);

    foreach (
        [
            $this->usuarioPaciente,
            $this->usuarioProfesional,
        ] as $usuario
    ) {
        $notificacion = $usuario->notifications()->sole();

        expect($notificacion->type)
            ->toBe(CitaAgendadaNotification::class)
            ->and($notificacion->read_at)->toBeNull()
            ->and($notificacion->data['tipo'])->toBe('cita_agendada')
            ->and($notificacion->data['idcita'])->toBe((int) $cita->idcita)
            ->and($notificacion->data['servicio'])->toBe('Medicina General')
            ->and($notificacion->data['sede'])->toBe('Sede principal')
            ->and($notificacion->data['titulo'])->toBe(
                $usuario->rol === 'profesional'
                    ? 'Nueva cita asignada'
                    : 'Cita agendada exitosamente'
            );
    }
});
it('rolls back booking history and notification jobs together', function () {
    Notification::swap($this->notificadorReal);

    expect(function () {
        DB::transaction(function () {
            $this->gestion->agendar(
                $this->paciente,
                $this->datos
            );

            expect(DB::table('notifications')->count())->toBe(2)
                ->and(jobsAgendamiento())->toBe(2);

            throw new RuntimeException('Rollback de notificaciones.');
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de notificaciones.'
    );

    expect(Cita::count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(jobsAgendamiento())->toBe(0);
});
it('does not create booking history for an unverified recipient', function () {
    Notification::swap($this->notificadorReal);

    $this->usuarioProfesional->forceFill([
        'email_verified_at' => null,
    ])->save();

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    expect($cita->exists)->toBeTrue()
        ->and($this->usuarioProfesional->notifications()->count())->toBe(0)
        ->and($this->usuarioPaciente->notifications()->count())->toBe(1)
        ->and(jobsAgendamiento())->toBe(2);
});

it('does not persist appointments or notifications for inactive professionals', function () {
    Notification::swap($this->notificadorReal);

    $this->usuarioProfesional->forceFill([
        'estado' => 'inactivo',
    ])->save();

    expect(fn() => $this->gestion->agendar(
        $this->paciente,
        $this->datos
    ))->toThrow(
        AgendamientoException::class,
        'El profesional no está habilitado para recibir nuevas reservas.'
    );

    expect(Cita::count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(jobsAgendamiento())->toBe(0);
});

it('queues push notifications linked to the persisted history', function () {
    Notification::swap($this->notificadorReal);

    Bus::fake([
        EnviarNotificacionPush::class,
    ]);

    $token = $this->usuarioPaciente->createToken(
        'SIGAC Móvil',
        ['*'],
        now()->addDays(7)
    )->accessToken;

    $dispositivo = Dispositivo::create([
        'user_id' => $this->usuarioPaciente->id,
        'personal_access_token_id' => $token->id,
        'fcm_token' => 'fcm-token-agendamiento-prueba',
        'token_hash' => hash(
            'sha256',
            'fcm-token-agendamiento-prueba'
        ),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $notificacion = $this->usuarioPaciente
        ->notifications()
        ->sole();

    Bus::assertDispatched(
        EnviarNotificacionPush::class,
        function ($job) use ($dispositivo, $notificacion) {
            return $job->idDispositivo === (int) $dispositivo->id
                && $job->idUsuario === (int) $this->usuarioPaciente->id
                && $job->tokenHash === $dispositivo->token_hash
                && $job->datos['tipo'] === 'cita_agendada'
                && $job->datos['notificacion_id'] === $notificacion->id
                && $job->connection === 'database'
                && $job->queue === 'notificaciones'
                && $job->afterCommit === false;
        }
    );

    Bus::assertDispatchedTimes(
        EnviarNotificacionPush::class,
        1
    );

    expect(jobsAgendamiento())->toBe(2)
        ->and(DB::table('notifications')->count())->toBe(2);
});
it('rolls back push jobs together with booking history', function () {
    Notification::swap($this->notificadorReal);

    $token = $this->usuarioPaciente->createToken(
        'SIGAC Móvil',
        ['*'],
        now()->addDays(7)
    )->accessToken;

    Dispositivo::create([
        'user_id' => $this->usuarioPaciente->id,
        'personal_access_token_id' => $token->id,
        'fcm_token' => 'fcm-token-rollback-prueba',
        'token_hash' => hash(
            'sha256',
            'fcm-token-rollback-prueba'
        ),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    expect(function () {
        DB::transaction(function () {
            $this->gestion->agendar(
                $this->paciente,
                $this->datos
            );

            expect(jobsAgendamiento())->toBe(3)
                ->and(DB::table('notifications')->count())->toBe(2);

            throw new RuntimeException('Rollback de push.');
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de push.'
    );

    expect(Cita::count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(jobsAgendamiento())->toBe(0);
});

it('preserves booking and rescheduling notification history', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $destino = horarioReprogramacion($this);

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => $destino,
    ]);

    expect(DB::table('notifications')->count())->toBe(4)
        ->and(jobsAgendamiento())->toBe(4);

    foreach (
        [
            $this->usuarioPaciente,
            $this->usuarioProfesional,
        ] as $usuario
    ) {
        expect($usuario->notifications()->count())->toBe(2);

        $notificacion = $usuario->notifications()
            ->where('type', CitaReprogramadaNotification::class)
            ->sole();

        $datos = $notificacion->data;

        expect($notificacion->read_at)->toBeNull()
            ->and($datos['tipo'])->toBe('cita_reprogramada')
            ->and($datos['idcita'])->toBe((int) $cita->idcita)
            ->and($datos['anterior']['fecha'])->toBe('06/12/2026')
            ->and($datos['anterior']['hora'])->toBe('8:00 AM')
            ->and($datos['nueva']['fecha'])->toBe('08/12/2026')
            ->and($datos['nueva']['hora'])->toBe('10:00 AM');

        if ($usuario->rol === 'paciente') {
            expect($datos['numreprogramaciones'])->toBe(1)
                ->and($datos['reprogramaciones_restantes'])->toBe(2);
        } else {
            expect($datos)->not->toHaveKey('numreprogramaciones')
                ->not->toHaveKey('reprogramaciones_restantes');
        }
    }
});

it('restricts rescheduling history according to professional assignment', function () {
    Notification::swap($this->notificadorReal);

    $usuarioNuevo = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $profesionalNuevo = ProfesionalSalud::create([
        'idusuario' => $usuarioNuevo->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000003',
        'telefono' => '3000000002',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    DB::table('perfilservicio')->insert([
        'idprofesionalsalud' => $profesionalNuevo->idprofesionalsalud,
        'idservicio' => $this->idservicio,
        'idtiposervicio' => $this->idtiposervicio,
        'fechaasignacion' => now('America/Bogota')->toDateString(),
        'estadoperfil' => 'Activo',
    ]);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => horarioReprogramacion(
            $this,
            5,
            (int) $profesionalNuevo->idprofesionalsalud
        ),
    ]);

    $paciente = $this->usuarioPaciente->notifications()
        ->where('type', CitaReprogramadaNotification::class)
        ->sole();

    $retirada = $this->usuarioProfesional->notifications()
        ->where('type', CitaReprogramadaNotification::class)
        ->sole();

    $asignada = $usuarioNuevo->notifications()
        ->where('type', CitaReprogramadaNotification::class)
        ->sole();

    expect($paciente->data)
        ->toHaveKeys(['anterior', 'nueva']);

    expect($retirada->data['tipo'])->toBe('cita_retirada')
        ->and($retirada->data)->toHaveKey('anterior')
        ->not->toHaveKey('nueva');

    expect($asignada->data['tipo'])->toBe('cita_reprogramada')
        ->and($asignada->data)->toHaveKey('nueva')
        ->not->toHaveKey('anterior');

    expect(DB::table('notifications')->count())->toBe(5)
        ->and(jobsAgendamiento())->toBe(5);
});
it('does not create notification history for observation-only edits', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => $cita->idhorariodispo,
        'detalle' => 'Observaciones actualizadas',
    ]);

    expect(DB::table('notifications')->count())->toBe(2)
        ->and(jobsAgendamiento())->toBe(2)
        ->and($cita->fresh()->numreprogramaciones)->toBe(0);

    expect(
        DB::table('notifications')
            ->where('type', CitaReprogramadaNotification::class)
            ->count()
    )->toBe(0);
});
it('preserves each successive rescheduling event', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => horarioReprogramacion($this, 5),
    ]);

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => horarioReprogramacion($this, 6),
    ]);

    $notificaciones = $this->usuarioPaciente->notifications()
        ->where('type', CitaReprogramadaNotification::class)
        ->get()
        ->sortBy(fn($n) => $n->data['numreprogramaciones'])
        ->values();

    expect($notificaciones)->toHaveCount(2)
        ->and($notificaciones[0]->data['numreprogramaciones'])->toBe(1)
        ->and($notificaciones[1]->data['numreprogramaciones'])->toBe(2)
        ->and($notificaciones[0]->data['nueva']['fecha'])->toBe('08/12/2026')
        ->and($notificaciones[1]->data['anterior']['fecha'])->toBe('08/12/2026')
        ->and($notificaciones[1]->data['nueva']['fecha'])->toBe('09/12/2026')
        ->and($notificaciones[1]->data['reprogramaciones_restantes'])->toBe(1)
        ->and(DB::table('notifications')->count())->toBe(6);
});
it('queues rescheduling push linked to notification history', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    Bus::fake([
        EnviarNotificacionPush::class,
    ]);

    $token = $this->usuarioPaciente->createToken(
        'SIGAC Móvil',
        ['*'],
        now()->addDays(7)
    )->accessToken;

    $dispositivo = Dispositivo::create([
        'user_id' => $this->usuarioPaciente->id,
        'personal_access_token_id' => $token->id,
        'fcm_token' => 'fcm-token-reprogramacion-prueba',
        'token_hash' => hash(
            'sha256',
            'fcm-token-reprogramacion-prueba'
        ),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    $this->gestion->actualizar($cita, [
        'idhorariodispo' => horarioReprogramacion($this),
    ]);

    $notificacion = $this->usuarioPaciente->notifications()
        ->where('type', CitaReprogramadaNotification::class)
        ->sole();

    Bus::assertDispatched(
        EnviarNotificacionPush::class,
        function ($job) use ($dispositivo, $notificacion) {
            return $job->idDispositivo === (int) $dispositivo->id
                && $job->idUsuario === (int) $this->usuarioPaciente->id
                && $job->tokenHash === $dispositivo->token_hash
                && $job->datos['tipo'] === 'cita_reprogramada'
                && $job->datos['notificacion_id'] === (string) $notificacion->id
                && $job->datos['titulo'] === $notificacion->data['titulo']
                && $job->datos['mensaje'] === $notificacion->data['mensaje']
                && $job->connection === 'database'
                && $job->queue === 'notificaciones'
                && $job->afterCommit === false;
        }
    );

    Bus::assertDispatchedTimes(
        EnviarNotificacionPush::class,
        1
    );

    expect(DB::table('notifications')->count())->toBe(4)
        ->and(jobsAgendamiento())->toBe(4);
});
it('rolls back rescheduling history and push jobs together', function () {
    Notification::swap($this->notificadorReal);

    $cita = $this->gestion->agendar(
        $this->paciente,
        $this->datos
    );

    $horarioOriginal = (int) $cita->idhorariodispo;

    $token = $this->usuarioPaciente->createToken(
        'SIGAC Móvil',
        ['*'],
        now()->addDays(7)
    )->accessToken;

    Dispositivo::create([
        'user_id' => $this->usuarioPaciente->id,
        'personal_access_token_id' => $token->id,
        'fcm_token' => 'fcm-token-reprogramacion-rollback',
        'token_hash' => hash(
            'sha256',
            'fcm-token-reprogramacion-rollback'
        ),
        'plataforma' => 'android',
        'ultima_actividad' => now(),
    ]);

    $destino = horarioReprogramacion($this);

    expect(function () use ($cita, $destino) {
        DB::transaction(function () use ($cita, $destino) {
            $this->gestion->actualizar($cita, [
                'idhorariodispo' => $destino,
            ]);

            expect(DB::table('notifications')->count())->toBe(4)
                ->and(jobsAgendamiento())->toBe(5);

            throw new RuntimeException(
                'Rollback de reprogramación y push.'
            );
        });
    })->toThrow(
        RuntimeException::class,
        'Rollback de reprogramación y push.'
    );

    $cita->refresh();

    expect((int) $cita->idhorariodispo)->toBe($horarioOriginal)
        ->and($cita->numreprogramaciones)->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(2)
        ->and(jobsAgendamiento())->toBe(2);
});
