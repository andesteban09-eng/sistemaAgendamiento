<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    config([
        'session.driver' => 'database',
        'session.connection' => null,
        'session.table' => 'sessions',
    ]);

    $this->admin = User::factory()->create([
        'rol' => 'administrador',
        'estado' => 'activo',
    ]);

    $this->auxiliar = User::factory()->create([
        'rol' => 'auxiliar',
        'estado' => 'activo',
    ]);
});

it('allows administrators to deactivate auxiliary accounts', function () {
    $this->auxiliar->createToken('mobile');

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.auxiliares.toggleEstado',
            $this->auxiliar
        ))
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    expect($this->auxiliar->fresh()->estado)
        ->toBe('inactivo')
        ->and($this->auxiliar->tokens()->count())
        ->toBe(0);
});

it('preserves auxiliary accounts when deleted administratively', function () {
    $this->auxiliar->createToken('mobile');

    $this->actingAs($this->admin)
        ->delete(route(
            'admin.auxiliares.destroy',
            $this->auxiliar
        ))
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    $this->assertDatabaseHas('users', [
        'id' => $this->auxiliar->id,
        'rol' => 'auxiliar',
        'estado' => 'inactivo',
    ]);

    expect($this->auxiliar->tokens()->count())
        ->toBe(0);
});

it('allows administrators to reactivate auxiliary accounts', function () {
    $this->auxiliar->update([
        'estado' => 'inactivo',
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.auxiliares.toggleEstado',
            $this->auxiliar
        ))
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    expect($this->auxiliar->fresh()->estado)
        ->toBe('activo');
});

it('preserves credentials when updating personal information', function () {
    $this->auxiliar->createToken('mobile');

    $rememberToken = $this->auxiliar->remember_token;

    $this->actingAs($this->admin)
        ->put(route(
            'admin.auxiliares.update',
            $this->auxiliar
        ), [
            'name' => 'Nombre actualizado',
            'last_name' => $this->auxiliar->last_name,
            'email' => $this->auxiliar->email,
        ])
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    $usuario = $this->auxiliar->fresh();

    expect($usuario->name)
        ->toBe('Nombre actualizado')
        ->and($usuario->tokens()->count())
        ->toBe(1)
        ->and($usuario->remember_token)
        ->toBe($rememberToken)
        ->and($usuario->hasVerifiedEmail())
        ->toBeTrue();
});

it('revokes credentials and verification when changing email', function () {
    $this->auxiliar->createToken('mobile');

    $this->actingAs($this->admin)
        ->put(route(
            'admin.auxiliares.update',
            $this->auxiliar
        ), [
            'name' => $this->auxiliar->name,
            'last_name' => $this->auxiliar->last_name,
            'email' => 'nuevo@example.com',
        ])
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    $usuario = $this->auxiliar->fresh();

    expect($usuario->email)
        ->toBe('nuevo@example.com')
        ->and($usuario->email_verified_at)
        ->toBeNull()
        ->and($usuario->tokens()->count())
        ->toBe(0);
});

it('revokes credentials when changing password', function () {
    $this->auxiliar->createToken('mobile');

    $this->actingAs($this->admin)
        ->put(route(
            'admin.auxiliares.update',
            $this->auxiliar
        ), [
            'name' => $this->auxiliar->name,
            'last_name' => $this->auxiliar->last_name,
            'email' => $this->auxiliar->email,
            'password' => 'NuevaPassword2026!',
        ])
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    $usuario = $this->auxiliar->fresh();

    expect(
        Hash::check(
            'NuevaPassword2026!',
            $usuario->password
        )
    )->toBeTrue()
        ->and($usuario->tokens()->count())
        ->toBe(0)
        ->and($usuario->hasVerifiedEmail())
        ->toBeTrue();
});

it('does not reactivate inactive accounts when editing them', function () {
    $this->auxiliar->update([
        'estado' => 'inactivo',
    ]);

    $this->actingAs($this->admin)
        ->put(route(
            'admin.auxiliares.update',
            $this->auxiliar
        ), [
            'name' => 'Nombre actualizado',
            'last_name' => $this->auxiliar->last_name,
            'email' => $this->auxiliar->email,
            'estado' => 'activo',
        ])
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    expect($this->auxiliar->fresh()->estado)
        ->toBe('inactivo');
});

it('rejects auxiliary operations targeting other roles', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($this->admin);

    $this->get(route(
        'admin.auxiliares.show',
        $usuario
    ))->assertNotFound();

    $this->get(route(
        'admin.auxiliares.edit',
        $usuario
    ))->assertNotFound();

    $this->put(route(
        'admin.auxiliares.update',
        $usuario
    ), [])->assertNotFound();

    $this->patch(route(
        'admin.auxiliares.toggleEstado',
        $usuario
    ))->assertNotFound();

    $this->delete(route(
        'admin.auxiliares.destroy',
        $usuario
    ))->assertNotFound();

    expect($usuario->fresh()->estado)
        ->toBe('activo');
})->with([
    'admin',
    'paciente',
    'profesional',
]);

it('prevents non administrators from deactivating auxiliaries', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
    ]);

    $this->actingAs($usuario)
        ->patch(route(
            'admin.auxiliares.toggleEstado',
            $this->auxiliar
        ))
        ->assertForbidden();

    expect($this->auxiliar->fresh()->estado)
        ->toBe('activo');
})->with([
    'paciente',
    'profesional',
    'auxiliar',
]);

it('prevents guests from deactivating auxiliaries', function () {
    $this->patch(route(
        'admin.auxiliares.toggleEstado',
        $this->auxiliar
    ))->assertRedirect(route('login'));

    expect($this->auxiliar->fresh()->estado)
        ->toBe('activo');
});

it('revokes persisted sessions through the administrative endpoint', function () {
    DB::table('sessions')->insert([
        'id' => 'auxiliary-session',
        'user_id' => $this->auxiliar->id,
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Test Browser',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)
        ->patch(route(
            'admin.auxiliares.toggleEstado',
            $this->auxiliar
        ))
        ->assertRedirect(
            route('admin.auxiliares.index')
        );

    $this->assertDatabaseMissing('sessions', [
        'id' => 'auxiliary-session',
    ]);
});

