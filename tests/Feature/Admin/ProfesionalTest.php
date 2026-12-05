<?php

use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();

    config([
        'session.driver' => 'database',
        'session.connection' => null,
        'session.table' => 'sessions',
    ]);

    Carbon::setTestNow(
        Carbon::parse(
            '2026-12-03 08:00:00',
            'America/Bogota'
        )
    );

    Schema::create('cita', function (Blueprint $table) {
        $table->id('idcita');

        $table->foreignId('idhorariodispo')
            ->constrained('agenda', 'idhorariodispo');

        $table->dateTime('fechacita');

        $table->enum('estadocita', [
            'Pendiente',
            'Confirmada',
            'Realizada',
            'Cancelada',
            'NoAsistio',
        ]);
    });

    $this->admin = User::factory()->create([
        'rol' => 'administrador',
        'estado' => 'activo',
    ]);

    $this->usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->perfil = ProfesionalSalud::create([
        'idusuario' => $this->usuario->id,
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000000',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->idtiposervicio = DB::table('tiposervicio')
        ->insertGetId([
            'nombre' => 'Consulta médica',
            'descripcion' => 'Consultas de prueba',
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
        'idprofesionalsalud' =>
        $this->perfil->idprofesionalsalud,

        'idservicio' => $this->idservicio,

        'idtiposervicio' => $this->idtiposervicio,

        'fechaasignacion' => now()->toDateString(),

        'estadoperfil' => 'Activo',
    ]);

    $this->idsede = DB::table('sede')
        ->insertGetId([
            'nombre' => 'Sede de prueba',
            'ciudad' => 'Tunja',
            'direccion' => 'Dirección de prueba',
            'detalles' => 'Sede para pruebas',
            'estadosede' => 'Activo',
        ], 'idsede');
});

afterEach(function () {
    Carbon::setTestNow();
});

function datosProfesionalAdministrativo(
    User $usuario,
    array $cambios = []
): array {
    $perfil = $usuario->profesional;

    $servicios = $perfil
        ? $perfil->perfilesServicio()
        ->where('estadoperfil', 'Activo')
        ->pluck('idservicio')
        ->toArray()
        : [];

    return array_replace([
        'name' => $usuario->name,
        'last_name' => $usuario->last_name,
        'email' => $usuario->email,

        'tipodoc' => $perfil?->tipodoc
            ?? 'Cedula Ciudadania',

        'numdoc' => $perfil?->numdoc
            ?? '1000000002',

        'telefono' => $perfil?->telefono
            ?? '3000000001',

        'servicios' => $servicios,
    ], $cambios);
}

function crearCitaProfesionalAdministrativa(
    ProfesionalSalud $profesional,
    int $idsede,
    Carbon $fecha,
    string $estado = 'Pendiente'
): Cita {
    $idhorario = DB::table('agenda')->insertGetId([
        'idprofesionalsalud' =>
        $profesional->idprofesionalsalud,

        'idsede' => $idsede,

        'fecha' => $fecha->toDateString(),

        'horainicio' => '0 ' . $fecha->format('H:i:s'),

        'consultorio' => 'Consultorio 1',
    ], 'idhorariodispo');

    return Cita::create([
        'idhorariodispo' => $idhorario,

        'fechacita' => $fecha->format('Y-m-d H:i:s'),

        'estadocita' => $estado,
    ]);
}

it('allows administrators to register professionals', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.profesionales.store'), [
            'name' => 'Profesional',
            'last_name' => 'Nuevo',
            'email' => 'nuevo-profesional@example.com',
            'password' => 'Password2026!',
            'tipodoc' => 'Cedula Ciudadania',
            'numdoc' => '1000000003',
            'telefono' => '3000000002',
            'servicios' => [$this->idservicio],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = User::query()
        ->where('email', 'nuevo-profesional@example.com')
        ->firstOrFail();

    expect($usuario->rol)->toBe('profesional')
        ->and($usuario->estado)->toBe('activo')
        ->and($usuario->email_verified_at)->toBeNull()
        ->and($usuario->profesional->estadoprofesionalsalud)
        ->toBe('Activo');

    $this->assertDatabaseHas('perfilservicio', [
        'idprofesionalsalud' =>
        $usuario->profesional->idprofesionalsalud,

        'idservicio' => $this->idservicio,

        'estadoperfil' => 'Activo',
    ]);
});

it('allows administrators to deactivate professional accounts', function () {
    $this->usuario->createToken('mobile');

    $rememberToken = $this->usuario->remember_token;

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.profesionales.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->estado)->toBe('inactivo')
        ->and($usuario->tokens()->count())->toBe(0)
        ->and($usuario->remember_token)->not->toBe($rememberToken)
        ->and($usuario->hasVerifiedEmail())->toBeTrue()
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
});

it('revokes persisted professional sessions', function () {
    DB::table('sessions')->insert([
        'id' => 'professional-session',
        'user_id' => $this->usuario->id,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test Browser',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.profesionales.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $this->assertDatabaseMissing('sessions', [
        'id' => 'professional-session',
    ]);
});

it('preserves operational state when deactivating accounts', function (
    string $estado
) {
    $this->perfil->update([
        'estadoprofesionalsalud' => $estado,
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.profesionales.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('inactivo')
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe($estado);
})->with([
    'Activo',
    'Pendiente',
    'Inactivo',
]);

it('reactivates accounts without changing operational state', function () {
    $this->perfil->update([
        'estadoprofesionalsalud' => 'Inactivo',
    ]);

    $this->usuario->createToken('mobile');

    app(AccountSecurityService::class)
        ->deactivate($this->usuario);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.profesionales.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Inactivo')
        ->and($this->usuario->tokens()->count())
        ->toBe(0);
});

it('preserves professional records during administrative deletion', function () {
    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->delete(route(
            'admin.profesionales.destroy',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->usuario->id,
        'estado' => 'inactivo',
    ]);

    $this->assertDatabaseHas('profesionalsalud', [
        'idprofesionalsalud' =>
        $this->perfil->idprofesionalsalud,

        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->assertDatabaseHas('perfilservicio', [
        'idprofesionalsalud' =>
        $this->perfil->idprofesionalsalud,

        'idservicio' => $this->idservicio,

        'estadoperfil' => 'Activo',
    ]);

    expect($this->usuario->tokens()->count())
        ->toBe(0);
});

it('preserves credentials when updating professional personal data', function () {
    $this->usuario->createToken('mobile');

    $rememberToken = $this->usuario->remember_token;

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                [
                    'name' => 'Nombre actualizado',
                    'telefono' => '3110000000',
                ]
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->name)->toBe('Nombre actualizado')
        ->and($usuario->profesional->telefono)
        ->toBe('3110000000')
        ->and($usuario->tokens()->count())->toBe(1)
        ->and($usuario->remember_token)->toBe($rememberToken)
        ->and($usuario->hasVerifiedEmail())->toBeTrue();
});

it('revokes credentials when changing professional email', function () {
    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                ['email' => 'nuevo-correo@example.com']
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->email)
        ->toBe('nuevo-correo@example.com')
        ->and($usuario->email_verified_at)->toBeNull()
        ->and($usuario->tokens()->count())->toBe(0)
        ->and($usuario->estado)->toBe('activo')
        ->and($usuario->profesional->estadoprofesionalsalud)
        ->toBe('Activo');
});

it('revokes credentials when changing professional password', function () {
    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                ['password' => 'NuevaPassword2026!']
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect(Hash::check(
        'NuevaPassword2026!',
        $usuario->password
    ))->toBeTrue()
        ->and($usuario->tokens()->count())->toBe(0)
        ->and($usuario->hasVerifiedEmail())->toBeTrue()
        ->and($usuario->estado)->toBe('activo');
});

it('preserves credentials when the password remains unchanged', function () {
    $this->usuario->createToken('mobile');

    $passwordOriginal = $this->usuario->password;

    $rememberToken = $this->usuario->remember_token;

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                ['password' => 'password']
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->password)->toBe($passwordOriginal)
        ->and($usuario->tokens()->count())->toBe(1)
        ->and($usuario->remember_token)->toBe($rememberToken);
});

it('does not reactivate inactive accounts through editing', function () {
    app(AccountSecurityService::class)
        ->deactivate($this->usuario);

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                ['estado' => 'activo']
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('inactivo');
});

it('does not change operational state through editing', function (
    string $estado
) {
    $this->perfil->update([
        'estadoprofesionalsalud' => $estado,
    ]);

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.profesionales.update',
                $this->usuario
            ),
            datosProfesionalAdministrativo(
                $this->usuario,
                ['estadoprofesionalsalud' => 'Activo']
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe($estado);
})->with([
    'Pendiente',
    'Inactivo',
]);

it('completes missing professional profiles preserving account state', function (
    string $estado
) {
    $usuario = User::factory()->unverified()->create([
        'rol' => 'profesional',
        'estado' => $estado,
    ]);

    $cantidadUsuarios = User::count();

    $this->actingAs($this->admin)
        ->put(
            route('admin.profesionales.update', $usuario),
            datosProfesionalAdministrativo(
                $usuario,
                ['servicios' => [$this->idservicio]]
            )
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $actualizado = $usuario->fresh();

    expect($actualizado->estado)->toBe($estado)
        ->and($actualizado->profesional)->not->toBeNull()
        ->and($actualizado->profesional->estadoprofesionalsalud)
        ->toBe('Activo')
        ->and($actualizado->email_verified_at)->toBeNull()
        ->and(User::count())->toBe($cantidadUsuarios);
})->with([
    'activo',
    'inactivo',
]);

it('deactivates professional operations without disabling the account', function () {
    $this->usuario->createToken('mobile');

    $rememberToken = $this->usuario->remember_token;

    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $this->usuario
            ),
            ['accion' => 'desactivar']
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->estado)->toBe('activo')
        ->and($usuario->tokens()->count())->toBe(1)
        ->and($usuario->remember_token)->toBe($rememberToken)
        ->and($usuario->hasVerifiedEmail())->toBeTrue()
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Inactivo');
});

it('keeps operational deactivation pending when appointments prevent closure', function () {
    $cita = crearCitaProfesionalAdministrativa(
        $this->perfil,
        $this->idsede,
        now('America/Bogota')->addHours(2)
    );

    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $this->usuario
            ),
            ['accion' => 'desactivar']
        )
        ->assertSessionHas('warning')
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Pendiente')
        ->and($cita->fresh()->estadocita)->toBe('Pendiente')
        ->and($this->usuario->fresh()->estado)->toBe('activo')
        ->and($this->usuario->tokens()->count())->toBe(1);
});

it('cancels eligible appointments during operational deactivation', function () {
    $cita = crearCitaProfesionalAdministrativa(
        $this->perfil,
        $this->idsede,
        now('America/Bogota')->addDays(2)
    );

    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $this->usuario
            ),
            ['accion' => 'desactivar']
        )
        ->assertSessionHas('success')
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Inactivo')
        ->and($cita->fresh()->estadocita)->toBe('Cancelada')
        ->and($this->usuario->fresh()->estado)->toBe('activo');
});

it('preserves confirmed appointments during account deactivation', function () {
    $cita = crearCitaProfesionalAdministrativa(
        $this->perfil,
        $this->idsede,
        now('America/Bogota')->subHour(),
        'Confirmada'
    );

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.profesionales.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($cita->fresh()->estadocita)->toBe('Confirmada')
        ->and($this->usuario->fresh()->estado)->toBe('inactivo')
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
});

it('reactivates professional operations without activating the account', function () {
    $this->perfil->update([
        'estadoprofesionalsalud' => 'Inactivo',
    ]);

    app(AccountSecurityService::class)
        ->deactivate($this->usuario);

    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $this->usuario
            ),
            ['accion' => 'activar']
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo')
        ->and($this->usuario->fresh()->estado)
        ->toBe('inactivo');
});

it('rejects operational actions on users without professional profiles', function () {
    $usuario = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $usuario
            ),
            ['accion' => 'desactivar']
        )
        ->assertSessionHasErrors('profesional')
        ->assertRedirect(
            route('admin.profesionales.index')
        );

    expect($usuario->fresh()->profesional)->toBeNull()
        ->and($usuario->fresh()->estado)->toBe('activo');
});

it('rejects invalid operational actions', function () {
    $this->actingAs($this->admin)
        ->patch(
            route(
                'admin.profesionales.toggleEstadoOperativo',
                $this->usuario
            ),
            ['accion' => 'eliminar']
        )
        ->assertSessionHasErrors('accion');

    expect($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
});

it('allows administrators to consult professionals without profiles', function () {
    $usuario = User::factory()->unverified()->create([
        'rol' => 'profesional',
        'estado' => 'inactivo',
    ]);

    $this->actingAs($this->admin)
        ->get(route(
            'admin.profesionales.show',
            $usuario
        ))
        ->assertOk()
        ->assertSee('Perfil profesional incompleto');
});

it('rejects professional operations targeting other roles', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($this->admin);

    $this->get(route(
        'admin.profesionales.show',
        $usuario
    ))->assertNotFound();

    $this->get(route(
        'admin.profesionales.edit',
        $usuario
    ))->assertNotFound();

    $this->put(route(
        'admin.profesionales.update',
        $usuario
    ), [])->assertNotFound();

    $this->patch(route(
        'admin.profesionales.toggleEstado',
        $usuario
    ))->assertNotFound();

    $this->patch(
        route(
            'admin.profesionales.toggleEstadoOperativo',
            $usuario
        ),
        ['accion' => 'desactivar']
    )->assertNotFound();

    $this->delete(route(
        'admin.profesionales.destroy',
        $usuario
    ))->assertNotFound();

    expect($usuario->fresh()->estado)
        ->toBe('activo');
})->with([
    'administrador',
    'paciente',
    'auxiliar',
]);

it('prevents non administrators from managing professionals', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($usuario);

    $this->patch(route(
        'admin.profesionales.toggleEstado',
        $this->usuario
    ))->assertForbidden();

    $this->patch(
        route(
            'admin.profesionales.toggleEstadoOperativo',
            $this->usuario
        ),
        ['accion' => 'desactivar']
    )->assertForbidden();

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
})->with([
    'paciente',
    'auxiliar',
    'profesional',
]);

it('prevents guests from managing professionals', function () {
    $this->patch(route(
        'admin.profesionales.toggleEstado',
        $this->usuario
    ))->assertRedirect(route('login'));

    $this->patch(
        route(
            'admin.profesionales.toggleEstadoOperativo',
            $this->usuario
        ),
        ['accion' => 'desactivar']
    )->assertRedirect(route('login'));

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
});

it('rolls back account deactivation when credential revocation fails', function () {
    $this->usuario->createToken('mobile');

    config([
        'session.driver' => 'array',
    ]);

    expect(
        fn() => app(AccountSecurityService::class)
            ->deactivate($this->usuario)
    )->toThrow(RuntimeException::class);

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->usuario->tokens()->count())
        ->toBe(1)
        ->and($this->perfil->fresh()->estadoprofesionalsalud)
        ->toBe('Activo');
});
