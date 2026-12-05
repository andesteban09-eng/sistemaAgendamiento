<?php

use App\Models\Paciente;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use Illuminate\Support\Facades\DB;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();

    config([
        'session.driver' => 'database',
        'session.connection' => null,
        'session.table' => 'sessions',
    ]);

    $this->admin = User::factory()->create([
        'rol' => 'administrador',
        'estado' => 'activo',
    ]);

    $this->usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->perfil = Paciente::create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '1000000001',
        'telefono' => '3000000000',
        'direccion' => 'Dirección de prueba',
        'ciudad' => 'Tunja',
        'fecharegistro' => now(),
        'estadopaciente' => 'Activo',
        'idusuario' => $this->usuario->id,
    ]);
});

function datosPacienteAdministrativo(
    User $usuario,
    array $cambios = []
): array {
    $perfil = $usuario->paciente;

    return array_replace([
        'name' => $usuario->name,
        'last_name' => $usuario->last_name,
        'email' => $usuario->email,
        'tipodoc' => $perfil?->tipodoc ?? 'Cedula Ciudadania',
        'numdoc' => $perfil?->numdoc ?? '1000000002',
        'telefono' => $perfil?->telefono ?? '3000000001',
        'direccion' => $perfil?->direccion ?? 'Dirección de prueba',
        'ciudad' => $perfil?->ciudad ?? 'Tunja',
    ], $cambios);
}

it('allows administrators to register patients', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.pacientes.store'), [
            'name' => 'Paciente',
            'last_name' => 'Nuevo',
            'email' => 'nuevo-paciente@example.com',
            'password' => 'Password2026!',
            'tipodoc' => 'Cedula Ciudadania',
            'numdoc' => '1000000003',
            'telefono' => '3000000002',
            'direccion' => 'Dirección de prueba',
            'ciudad' => 'Tunja',
        ])
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $usuario = User::query()
        ->where('email', 'nuevo-paciente@example.com')
        ->firstOrFail();

    expect($usuario->rol)->toBe('paciente')
        ->and($usuario->estado)->toBe('activo')
        ->and($usuario->email_verified_at)->toBeNull()
        ->and($usuario->paciente->estadopaciente)
        ->toBe('Activo');
});

it('synchronizes patient state during deactivation', function () {
    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('inactivo')
        ->and($this->perfil->fresh()->estadopaciente)
        ->toBe('Inactivo')
        ->and($this->usuario->tokens()->count())
        ->toBe(0);
});

it('preserves patient records during administrative deletion', function () {
    $this->actingAs($this->admin)
        ->delete(route(
            'admin.pacientes.destroy',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->usuario->id,
        'estado' => 'inactivo',
    ]);

    $this->assertDatabaseHas('paciente', [
        'idpaciente' => $this->perfil->idpaciente,
        'idusuario' => $this->usuario->id,
        'estadopaciente' => 'Inactivo',
    ]);
});

it('synchronizes patient state during reactivation', function () {
    app(AccountSecurityService::class)
        ->deactivate($this->usuario);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->perfil->fresh()->estadopaciente)
        ->toBe('Activo');
});

it('allows deactivation of patients without profiles', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($usuario->fresh()->estado)
        ->toBe('inactivo')
        ->and($usuario->fresh()->paciente)
        ->toBeNull()
        ->and($usuario->tokens()->count())
        ->toBe(0);
});

it('allows reactivation of patients without profiles', function () {
    $usuario = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'inactivo',
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($usuario->fresh()->estado)
        ->toBe('activo')
        ->and($usuario->fresh()->paciente)
        ->toBeNull();
});

it('creates missing patient profiles preserving account state', function (
    string $estado,
    string $estadoPerfil
) {
    $usuario = User::factory()->unverified()->create([
        'rol' => 'paciente',
        'estado' => $estado,
    ]);

    $cantidadUsuarios = User::count();

    $this->actingAs($this->admin)
        ->put(
            route('admin.pacientes.update', $usuario),
            datosPacienteAdministrativo($usuario)
        )
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $actualizado = $usuario->fresh();

    expect($actualizado->estado)->toBe($estado)
        ->and($actualizado->paciente)->not->toBeNull()
        ->and($actualizado->paciente->estadopaciente)
        ->toBe($estadoPerfil)
        ->and($actualizado->email_verified_at)
        ->toBeNull()
        ->and(User::count())
        ->toBe($cantidadUsuarios);
})->with([
    'active account' => ['activo', 'Activo'],
    'inactive account' => ['inactivo', 'Inactivo'],
]);

it('preserves credentials when updating patient personal data', function () {
    $this->usuario->createToken('mobile');

    $rememberToken = $this->usuario->remember_token;

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.pacientes.update',
                $this->usuario
            ),
            datosPacienteAdministrativo(
                $this->usuario,
                [
                    'name' => 'Nombre actualizado',
                    'telefono' => '3110000000',
                ]
            )
        )
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->name)
        ->toBe('Nombre actualizado')
        ->and($usuario->paciente->telefono)
        ->toBe('3110000000')
        ->and($usuario->tokens()->count())
        ->toBe(1)
        ->and($usuario->remember_token)
        ->toBe($rememberToken)
        ->and($usuario->hasVerifiedEmail())
        ->toBeTrue();
});

it('revokes credentials when changing patient email', function () {
    $this->usuario->createToken('mobile');

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.pacientes.update',
                $this->usuario
            ),
            datosPacienteAdministrativo(
                $this->usuario,
                ['email' => 'correo-nuevo@example.com']
            )
        )
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $usuario = $this->usuario->fresh();

    expect($usuario->email)
        ->toBe('correo-nuevo@example.com')
        ->and($usuario->email_verified_at)
        ->toBeNull()
        ->and($usuario->tokens()->count())
        ->toBe(0)
        ->and($usuario->estado)
        ->toBe('activo');
});

it('does not reactivate patients through profile editing', function () {
    app(AccountSecurityService::class)
        ->deactivate($this->usuario);

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.pacientes.update',
                $this->usuario
            ),
            datosPacienteAdministrativo(
                $this->usuario,
                [
                    'estado' => 'activo',
                    'estadopaciente' => 'Activo',
                ]
            )
        )
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($this->usuario->fresh()->estado)
        ->toBe('inactivo')
        ->and($this->perfil->fresh()->estadopaciente)
        ->toBe('Inactivo');
});

it('does not change patient passwords through administrative editing', function () {
    $passwordOriginal = $this->usuario->password;

    $this->actingAs($this->admin)
        ->put(
            route(
                'admin.pacientes.update',
                $this->usuario
            ),
            datosPacienteAdministrativo(
                $this->usuario,
                ['password' => 'OtraPassword2026!']
            )
        )
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    expect($this->usuario->fresh()->password)
        ->toBe($passwordOriginal);
});

it('rolls back both patient states when credential revocation fails', function () {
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
        ->and($this->perfil->fresh()->estadopaciente)
        ->toBe('Activo')
        ->and($this->usuario->tokens()->count())
        ->toBe(1);
});

it('revokes persisted patient sessions through the administrative endpoint', function () {
    DB::table('sessions')->insert([
        'id' => 'patient-session',
        'user_id' => $this->usuario->id,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test Browser',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $this->usuario
        ))
        ->assertRedirect(
            route('admin.pacientes.index')
        );

    $this->assertDatabaseMissing('sessions', [
        'id' => 'patient-session',
    ]);
});

it('rejects patient operations targeting other roles', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($this->admin);

    $this->get(route(
        'admin.pacientes.show',
        $usuario
    ))->assertNotFound();

    $this->get(route(
        'admin.pacientes.edit',
        $usuario
    ))->assertNotFound();

    $this->put(route(
        'admin.pacientes.update',
        $usuario
    ), [])->assertNotFound();

    $this->patch(route(
        'admin.pacientes.toggleEstado',
        $usuario
    ))->assertNotFound();

    $this->delete(route(
        'admin.pacientes.destroy',
        $usuario
    ))->assertNotFound();

    expect($usuario->fresh()->estado)
        ->toBe('activo');
})->with([
    'administrador',
    'auxiliar',
    'profesional',
]);

it('prevents non administrators from deactivating patients', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($usuario)
        ->patch(route(
            'admin.pacientes.toggleEstado',
            $this->usuario
        ))
        ->assertForbidden();

    expect($this->usuario->fresh()->estado)
        ->toBe('activo')
        ->and($this->perfil->fresh()->estadopaciente)
        ->toBe('Activo');
})->with([
    'paciente',
    'auxiliar',
    'profesional',
]);

it('prevents guests from deactivating patients', function () {
    $this->patch(route(
        'admin.pacientes.toggleEstado',
        $this->usuario
    ))->assertRedirect(route('login'));

    expect($this->usuario->fresh()->estado)
        ->toBe('activo');
});
