<?php

use App\Models\User;
use App\Services\Citas\GestionCitasService;
use App\Services\Profile\ProfileService;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();
});

test('verified patient without profile sees booking completion screen', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('Paciente.citas.create'))
        ->assertOk()
        ->assertViewIs('Paciente.citas.perfil-incompleto')
        ->assertSee('Completa tu perfil para agendar')
        ->assertSee('Completar mi perfil')
        ->assertSee(route('profile'));

    expect($user->paciente()->exists())->toBeFalse();
});

test('patient without profile cannot submit a booking directly', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->mock(GestionCitasService::class)
        ->shouldNotReceive('agendar');

    $this->actingAs($user)
        ->post(route('Paciente.citas.store'), [
            'idtiposervicio' => 1,
            'idservicio' => 1,
            'idhorariodispo' => 1,
            'detalle' => 'Cita de prueba',
        ])
        ->assertRedirect(route('Paciente.citas.create'));

    expect($user->paciente()->exists())->toBeFalse();
});

test('patient without profile receives json conflict when requesting availability', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->getJson(route('Paciente.citas.horarios', [
            'idservicio' => 1,
        ]))
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );
});

test('patient without profile can still access personal information', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('profile'))
        ->assertOk();
});

test('patient without profile can still access dashboard', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Completa tu perfil de paciente');
});

test('patient can access booking after completing their profile', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('Paciente.citas.create'))
        ->assertViewIs('Paciente.citas.perfil-incompleto');

    app(ProfileService::class)->update($user, [
        'name' => 'Paciente',
        'last_name' => 'Prueba',
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '9000000100',
        'telefono' => '3101234567',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
    ]);

    expect($user->paciente()->exists())->toBeTrue();

    $this->actingAs($user->fresh())
        ->get(route('Paciente.citas.create'))
        ->assertOk()
        ->assertViewIs('Paciente.citas.create');
});

test('unverified patient cannot access booking completion screen', function () {
    $user = User::factory()->unverified()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('Paciente.citas.create'))
        ->assertRedirect(route('verification.notice'));
});

test('guest cannot access booking completion screen', function () {
    $this->get(route('Paciente.citas.create'))
        ->assertRedirect(route('login'));
});

test('other roles cannot access patient booking screen', function (string $role) {
    $user = User::factory()->create([
        'rol' => $role,
        'estado' => 'activo',
    ]);

    $this->actingAs($user)
        ->get(route('Paciente.citas.create'))
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
    'profesional',
]);

test('patient without profile cannot submit a json booking request', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->mock(GestionCitasService::class)
        ->shouldNotReceive('agendar');

    $this->actingAs($user)
        ->postJson(route('Paciente.citas.store'), [
            'idtiposervicio' => 1,
            'idservicio' => 1,
            'idhorariodispo' => 1,
        ])
        ->assertStatus(409)
        ->assertJsonPath(
            'code',
            'PATIENT_PROFILE_INCOMPLETE'
        );
});
