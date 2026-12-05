<?php

use App\Jobs\EnviarNotificacionCitaAgendada;
use App\Jobs\EnviarNotificacionCitaReprogramada;
use App\Notifications\CitaReprogramadaNotification;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\CitaAgendadaNotification;
use App\Services\Citas\GestionCitasService;
use Illuminate\Database\Schema\Blueprint;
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

            return sprintf('0 %02d:%02d:%02d',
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
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    expect($cita->fresh()->estadocita)->toBe('Pendiente')
        ->and(jobsAgendamiento())->toBe(2);
    Notification::assertNothingSent();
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
    expect(fn () => $this->gestion->agendar($this->paciente, $this->datos))
        ->toThrow(LogicException::class);
    expect(Cita::count())->toBe(0)->and(jobsAgendamiento())->toBe(0);
});

it('does not enqueue jobs for rejected bookings', function () {
    $this->datos['idservicio'] = 999999;
    expect(fn () => $this->gestion->agendar($this->paciente, $this->datos))
        ->toThrow(RuntimeException::class);
    expect(Cita::count())->toBe(0)->and(jobsAgendamiento())->toBe(0);
});

it('notifies the correct recipients independently', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    foreach (['paciente' => $this->usuarioPaciente, 'profesional' => $this->usuarioProfesional] as $rol => $usuario) {
        ejecutarJobAgendamiento($cita, $rol);
        Notification::assertSentOnDemand(CitaAgendadaNotification::class,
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
            });
    }
    Notification::assertSentOnDemandTimes(CitaAgendadaNotification::class, 2);
});

it('discards obsolete notifications', function (array $cambios) {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $cita->update($cambios);
    ejecutarJobAgendamiento($cita, 'paciente');
    ejecutarJobAgendamiento($cita, 'profesional');
    Notification::assertNothingSent();
})->with([
    'cancelled' => [['estadocita' => 'Cancelada']],
    'rescheduled' => [['numreprogramaciones' => 1]],
    'completed' => [['estadocita' => 'Realizada']],
]);

it('does not notify an unverified or inactive recipient', function (array $cambios) {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->usuarioPaciente->forceFill($cambios)->save();
    ejecutarJobAgendamiento($cita, 'paciente');
    Notification::assertNothingSent();
    ejecutarJobAgendamiento($cita, 'profesional');
    Notification::assertSentOnDemandTimes(CitaAgendadaNotification::class, 1);
})->with([
    'unverified' => [['email_verified_at' => null]],
    'inactive' => [['estado' => 'inactivo']],
]);

it('discards expired appointments', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->travelTo(now('America/Bogota')->addDays(4));
    ejecutarJobAgendamiento($cita, 'paciente');
    ejecutarJobAgendamiento($cita, 'profesional');
    Notification::assertNothingSent();
});

it('preserves the booking when SMTP fails', function () {
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $dispatcher = \Mockery::mock(\Illuminate\Contracts\Notifications\Dispatcher::class);
    $dispatcher->shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP no disponible.'));
    app()->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, $dispatcher);
    expect(fn () => ejecutarJobAgendamiento($cita, 'paciente'))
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
        ->map(fn ($fila) => unserialize(json_decode($fila->payload, true)['data']['command']))
        ->filter(fn ($job) => $job instanceof EnviarNotificacionCitaReprogramada)->values()->all();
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
        'idusuario' => $usuario->id, 'tipodoc' => 'Cedula Ciudadania', 'numdoc' => '1000000003',
        'telefono' => '3000000002', 'estadoprofesionalsalud' => 'Activo',
    ]);
    DB::table('perfilservicio')->insert([
        'idprofesionalsalud' => $profesional->idprofesionalsalud, 'idservicio' => $this->idservicio,
        'idtiposervicio' => $this->idtiposervicio, 'fechaasignacion' => now('America/Bogota')->toDateString(),
        'estadoperfil' => 'Activo',
    ]);
    $cita = $this->gestion->agendar($this->paciente, $this->datos);
    $this->gestion->actualizar($cita, ['idhorariodispo' => horarioReprogramacion($this, 5, (int) $profesional->idprofesionalsalud)]);
    expect(jobsAgendamiento())->toBe(5);
    foreach (trabajosReprogramacion() as $job) {
        $job->handle();
    }
    Notification::assertSentOnDemandTimes(CitaReprogramadaNotification::class, 3);
    Notification::assertSentOnDemand(CitaReprogramadaNotification::class, fn ($n, $c, $r) => $n->tipo === 'retirada' && $r->routes['mail'] === $this->usuarioProfesional->email);
    Notification::assertSentOnDemand(CitaReprogramadaNotification::class, fn ($n, $c, $r) => $n->tipo === 'profesional' && $r->routes['mail'] === $usuario->email);
});
