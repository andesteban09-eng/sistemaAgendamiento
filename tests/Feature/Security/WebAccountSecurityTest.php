<?php

use App\Models\User;
use Livewire\Volt\Volt;

it('rejects login attempts from inactive accounts', function () {
    $usuario = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    Volt::test('pages.auth.login')
        ->set('form.email', $usuario->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasErrors('form.email')
        ->assertNoRedirect();

    $this->assertGuest();
});

it('rejects authenticated inactive accounts regardless of role', function (
    string $rol
) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'inactivo',
    ]);

    $this->actingAs($usuario, 'web')
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest('web');
})->with([
    'admin',
    'paciente',
    'profesional',
    'auxiliar',
]);

it('invalidates session data when an inactive account is detected', function () {
    $usuario = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    $this->actingAs($usuario, 'web')
        ->withSession([
            'security_test_value' => 'previous_session',
        ])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing('security_test_value');

    $this->assertGuest('web');
});

it('rejects json requests from inactive web accounts', function () {
    $usuario = User::factory()->create([
        'estado' => 'inactivo',
    ]);

    $this->actingAs($usuario, 'web')
        ->getJson(route('dashboard'))
        ->assertForbidden()
        ->assertJson([
            'message' => 'La cuenta se encuentra inactiva.',
        ]);

    $this->assertGuest('web');
});

it('allows active unverified accounts to access email verification', function () {
    $usuario = User::factory()
        ->unverified()
        ->create([
            'estado' => 'activo',
        ]);

    $this->actingAs($usuario, 'web')
        ->get(route('verification.notice'))
        ->assertOk();

    $this->assertAuthenticatedAs($usuario, 'web');
});
