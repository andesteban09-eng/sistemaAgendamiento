<?php

use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::createDisponibilidad();

    $this->administrador = User::factory()->create([
        'rol' => 'administrador',
        'estado' => 'activo',
        'email_verified_at' => now(),
    ]);

    $this->tipoServicio = TipoServicio::create([
        'nombre' => 'Consultas médicas',
        'descripcion' => 'Servicios de consulta médica',
        'estadotiposervicio' => 'Activo',
    ]);

    $this->servicio = Servicio::create([
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Medicina General',
        'precio' => 120000,
        'prerequisitos' => 'Presentar documento de identidad',
        'estadoservicio' => 'Activo',
    ]);

    $this->datosServicio = [
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Consulta especializada',
        'precio' => 150000,
        'prerequisitos' => 'Presentar orden médica',
    ];
});

test('el formulario de creacion utiliza nombres de campos en minusculas', function () {
    $this->actingAs($this->administrador)
        ->get(route('admin.servicios.create'))
        ->assertOk()
        ->assertSee('name="idtiposervicio"', false)
        ->assertSee('name="nombre"', false)
        ->assertSee('name="precio"', false)
        ->assertSee('name="prerequisitos"', false)
        ->assertDontSee('name="IDTIPOSERVICIO"', false)
        ->assertDontSee('name="NOMBRE"', false)
        ->assertDontSee('name="PRECIO"', false)
        ->assertDontSee('name="PREREQUISITOS"', false);
});

test('el formulario de edicion utiliza nombres de campos en minusculas', function () {
    $this->actingAs($this->administrador)
        ->get(route('admin.servicios.edit', $this->servicio))
        ->assertOk()
        ->assertSee('name="idtiposervicio"', false)
        ->assertSee('name="nombre"', false)
        ->assertSee('name="precio"', false)
        ->assertSee('name="prerequisitos"', false)
        ->assertDontSee('name="IDTIPOSERVICIO"', false)
        ->assertDontSee('name="NOMBRE"', false)
        ->assertDontSee('name="PRECIO"', false)
        ->assertDontSee('name="PREREQUISITOS"', false);
});

test('el formulario de edicion muestra los datos actuales del servicio', function () {
    $this->actingAs($this->administrador)
        ->get(route('admin.servicios.edit', $this->servicio))
        ->assertOk()
        ->assertSee('value="Medicina General"', false)
        ->assertSee('Presentar documento de identidad')
        ->assertSee('name="_method" value="PUT"', false);
});

test('el administrador puede registrar un servicio', function () {
    $this->actingAs($this->administrador)
        ->post(
            route('admin.servicios.store'),
            $this->datosServicio
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.servicios.index'));

    $this->assertDatabaseHas('servicio', [
        ...$this->datosServicio,
        'estadoservicio' => 'Activo',
    ]);
});

test('el administrador puede actualizar un servicio', function () {
    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $this->datosServicio
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.servicios.index'));

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        ...$this->datosServicio,
        'estadoservicio' => 'Activo',
    ]);
});

test('no se puede actualizar un servicio sin los campos obligatorios', function () {
    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            []
        )
        ->assertSessionHasErrors([
            'idtiposervicio',
            'nombre',
            'precio',
        ]);

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'nombre' => 'Medicina General',
        'precio' => 120000,
    ]);
});

test('no se puede asignar un tipo de servicio inexistente', function () {
    $datos = [
        ...$this->datosServicio,
        'idtiposervicio' => 999999,
    ];

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $datos
        )
        ->assertSessionHasErrors('idtiposervicio');

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Medicina General',
    ]);
});

test('no se puede asignar un tipo de servicio inactivo', function () {
    $tipoInactivo = TipoServicio::create([
        'nombre' => 'Categoría inactiva',
        'descripcion' => 'Categoría no disponible',
        'estadotiposervicio' => 'Inactivo',
    ]);

    $datos = [
        ...$this->datosServicio,
        'idtiposervicio' => $tipoInactivo->idtiposervicio,
    ];

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $datos
        )
        ->assertSessionHasErrors('idtiposervicio');

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'idtiposervicio' => $this->tipoServicio->idtiposervicio,
        'nombre' => 'Medicina General',
    ]);
});

test('no se puede registrar un servicio con precio negativo', function () {
    $datos = [
        ...$this->datosServicio,
        'precio' => -5000,
    ];

    $this->actingAs($this->administrador)
        ->post(route('admin.servicios.store'), $datos)
        ->assertSessionHasErrors('precio');

    $this->assertDatabaseMissing('servicio', [
        'nombre' => $datos['nombre'],
    ]);
});

test('no se puede actualizar un servicio con precio negativo', function () {
    $datos = [
        ...$this->datosServicio,
        'precio' => -5000,
    ];

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $datos
        )
        ->assertSessionHasErrors('precio');

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'precio' => 120000,
    ]);
});

test('el administrador puede actualizar los prerrequisitos', function () {
    $datos = [
        ...$this->datosServicio,
        'prerequisitos' => 'Ayuno de ocho horas',
    ];

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $datos
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.servicios.index'));

    expect($this->servicio->fresh()->prerequisitos)
        ->toBe('Ayuno de ocho horas');
});

test('editar un servicio inactivo conserva su estado', function () {
    $this->servicio->update([
        'estadoservicio' => 'Inactivo',
    ]);

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $this->datosServicio
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.servicios.index'));

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'nombre' => $this->datosServicio['nombre'],
        'estadoservicio' => 'Inactivo',
    ]);
});

test('el administrador puede cambiar el tipo de servicio', function () {
    $nuevoTipo = TipoServicio::create([
        'nombre' => 'Procedimientos médicos',
        'descripcion' => 'Servicios de procedimientos',
        'estadotiposervicio' => 'Activo',
    ]);

    $datos = [
        ...$this->datosServicio,
        'idtiposervicio' => $nuevoTipo->idtiposervicio,
    ];

    $this->actingAs($this->administrador)
        ->put(
            route('admin.servicios.update', $this->servicio),
            $datos
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.servicios.index'));

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'idtiposervicio' => $nuevoTipo->idtiposervicio,
    ]);
});

test('los usuarios no administradores no pueden editar servicios', function (string $rol) {
    $usuario = User::factory()->create([
        'rol' => $rol,
        'estado' => 'activo',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($usuario)
        ->get(route('admin.servicios.edit', $this->servicio))
        ->assertForbidden();

    $this->put(
        route('admin.servicios.update', $this->servicio),
        $this->datosServicio
    )->assertForbidden();

    $this->assertDatabaseHas('servicio', [
        'idservicio' => $this->servicio->idservicio,
        'nombre' => 'Medicina General',
        'precio' => 120000,
    ]);
})->with([
    'paciente',
    'auxiliar',
    'profesional',
]);

test('un usuario no autenticado no puede editar servicios', function () {
    $this->get(route('admin.servicios.edit', $this->servicio))
        ->assertRedirect(route('login'));

    $this->put(
        route('admin.servicios.update', $this->servicio),
        $this->datosServicio
    )->assertRedirect(route('login'));
});
