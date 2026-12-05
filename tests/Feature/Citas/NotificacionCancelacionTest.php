<?php

use App\Jobs\EnviarNotificacionCitaCancelada;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\ProfesionalSalud;
use App\Models\Sede;
use App\Models\User;
use App\Notifications\CitaCanceladaNotification;
use App\Services\Profesionales\GestionProfesionalesService;
use App\Services\Sedes\GestionSedesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();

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
        'idprofesionalsalud' =>
        $profesional->idprofesionalsalud,

        'idsede' => $sede->idsede,

        'fecha' => $fecha->format('Y-m-d'),

        'horainicio' =>
        '0 ' . $fecha->format('H:i:s'),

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
        ->toBe(1);

    Notification::assertNothingSent();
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
        ->toBe(1);

    Notification::assertNothingSent();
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
        ->toBe(2);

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
            function ($notification, $channels, $notifiable)
            use ($idcita, $email) {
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

    Notification::assertNothingSent();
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
        ->toBe(1);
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

    expect(contarJobsNotificacion())->toBe(1);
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
                ->toBe(1);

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

    Notification::assertNothingSent();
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
        'queue.connections.database.connection'
        => 'otra_conexion',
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
        function ($notification, $channels, $notifiable)
        use ($cita, $fecha) {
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
        ->toBe(1);

    $notificaciones = \Mockery::mock(
        \Illuminate\Contracts\Notifications\Dispatcher::class
    );

    $notificaciones
        ->shouldReceive('send')
        ->once()
        ->withArgs(function ($notifiable, $notification) use ($cita) {
            return $notifiable instanceof
                \Illuminate\Notifications\AnonymousNotifiable
                && $notifiable->routes['mail']
                === $this->usuarioPaciente->email
                && $notification instanceof CitaCanceladaNotification
                && $notification->idcita === (int) $cita->idcita;
        })
        ->andThrow(
            new RuntimeException('SMTP no disponible.')
        );

    app()->instance(
        \Illuminate\Contracts\Notifications\Dispatcher::class,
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
        ->toBe(1);
});
