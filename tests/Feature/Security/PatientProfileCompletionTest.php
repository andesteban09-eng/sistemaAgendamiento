<?php

use App\Models\User;
use App\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();
});

function patientCompletionData(array $overrides = []): array
{
    return array_replace([
        'name' => 'Paciente',
        'last_name' => 'Prueba',
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '9000000001',
        'telefono' => '3101234567',
        'direccion' => 'Direccion de prueba',
        'ciudad' => 'Tunja',
    ], $overrides);
}

test('verified patient can complete their own profile', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    expect($user->paciente()->exists())->toBeFalse();

    app(ProfileService::class)->update(
        $user,
        patientCompletionData()
    );

    $paciente = $user->paciente()->firstOrFail();

    expect($paciente->numdoc)->toBe('9000000001')
        ->and($paciente->tipodoc)->toBe('Cedula Ciudadania')
        ->and($paciente->telefono)->toBe('3101234567')
        ->and($paciente->direccion)->toBe('Direccion de prueba')
        ->and($paciente->ciudad)->toBe('Tunja')
        ->and($paciente->estadopaciente)->toBe('Activo')
        ->and($paciente->fecharegistro)->not->toBeNull()
        ->and((string) $paciente->idusuario)->toBe((string) $user->id);

    expect($user->fresh()->name)->toBe('Paciente')
        ->and($user->fresh()->last_name)->toBe('Prueba');

    $this->assertDatabaseCount('paciente', 1);
});

test('unverified patient cannot complete a profile', function () {
    $user = User::factory()->unverified()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    expect(fn() => app(ProfileService::class)->update(
        $user,
        patientCompletionData()
    ))->toThrow(HttpException::class);

    $this->assertDatabaseCount('paciente', 0);
});

test('inactive patient cannot complete a profile', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'inactivo',
    ]);

    expect(fn() => app(ProfileService::class)->update(
        $user,
        patientCompletionData()
    ))->toThrow(HttpException::class);

    $this->assertDatabaseCount('paciente', 0);
});

test('patient profile requires all mandatory fields', function (string $field) {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $data = patientCompletionData();

    unset($data[$field]);

    try {
        app(ProfileService::class)->update($user, $data);

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    $this->assertDatabaseCount('paciente', 0);
})->with([
    'name',
    'last_name',
    'tipodoc',
    'numdoc',
    'telefono',
    'direccion',
    'ciudad',
]);

test('invalid document type is rejected', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    try {
        app(ProfileService::class)->update(
            $user,
            patientCompletionData([
                'tipodoc' => 'Documento invalido',
            ])
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('tipodoc');
    }

    $this->assertDatabaseCount('paciente', 0);
});

test('duplicate patient document is rejected', function () {
    $firstUser = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $secondUser = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $service = app(ProfileService::class);

    $service->update(
        $firstUser,
        patientCompletionData()
    );

    try {
        $service->update(
            $secondUser,
            patientCompletionData()
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('numdoc');
    }

    $this->assertDatabaseCount('paciente', 1);

    expect($secondUser->paciente()->exists())->toBeFalse()
        ->and($firstUser->paciente()->exists())->toBeTrue();
});

test('repeated profile completion cannot create duplicate profiles', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $service = app(ProfileService::class);

    $service->update(
        $user,
        patientCompletionData()
    );

    $original = $user->paciente()->firstOrFail();

    $service->update(
        $user,
        patientCompletionData([
            'tipodoc' => 'Pasaporte',
            'numdoc' => '9000000002',
            'telefono' => '3201234567',
        ])
    );

    $updated = $user->paciente()->firstOrFail();

    expect($updated->idpaciente)->toBe($original->idpaciente)
        ->and($updated->tipodoc)->toBe('Cedula Ciudadania')
        ->and($updated->numdoc)->toBe('9000000001')
        ->and($updated->telefono)->toBe('3201234567');

    $this->assertDatabaseCount('paciente', 1);
});

test('profile completion ignores unauthorized attributes', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $otherUser = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $originalEmail = $user->email;

    app(ProfileService::class)->update(
        $user,
        patientCompletionData([
            'idusuario' => $otherUser->id,
            'rol' => 'administrador',
            'estado' => 'inactivo',
            'estadopaciente' => 'Inactivo',
            'email' => 'modified@example.com',
        ])
    );

    $user->refresh();

    $paciente = $user->paciente()->firstOrFail();

    expect($user->rol)->toBe('paciente')
        ->and($user->estado)->toBe('activo')
        ->and($user->email)->toBe($originalEmail)
        ->and($paciente->estadopaciente)->toBe('Activo')
        ->and((string) $paciente->idusuario)->toBe((string) $user->id)
        ->and($otherUser->paciente()->exists())->toBeFalse();

    $this->assertDatabaseCount('paciente', 1);
});

test('failed profile validation does not update account names', function () {
    $user = User::factory()->create([
        'name' => 'Nombre original',
        'last_name' => 'Apellido original',
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    expect(fn() => app(ProfileService::class)->update(
        $user,
        patientCompletionData([
            'numdoc' => '',
        ])
    ))->toThrow(ValidationException::class);

    $user->refresh();

    expect($user->name)->toBe('Nombre original')
        ->and($user->last_name)->toBe('Apellido original');

    $this->assertDatabaseCount('paciente', 0);
});

test('professional without profile cannot register as a patient', function () {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    try {
        app(ProfileService::class)->update(
            $user,
            patientCompletionData()
        );

        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('profile');
    }

    $this->assertDatabaseCount('paciente', 0);

    expect($user->fresh()->rol)->toBe('profesional');
});

test('non patient roles cannot create patient profiles', function (string $role) {
    $user = User::factory()->create([
        'rol' => $role,
        'estado' => 'activo',
    ]);

    app(ProfileService::class)->update(
        $user,
        patientCompletionData()
    );

    expect($user->paciente()->exists())->toBeFalse()
        ->and($user->fresh()->rol)->toBe($role);

    $this->assertDatabaseCount('paciente', 0);
})->with([
    'administrador',
    'auxiliar',
]);

