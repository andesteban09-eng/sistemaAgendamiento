
<?php

use App\Models\User;
use App\Rules\UserDataRules;
use App\Services\Profile\ProfileService;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SigacTestSchema;

beforeEach(function () {
    SigacTestSchema::create();
});

function apiProfileToken(User $user): string
{
    return $user->createToken(
        'SIGAC Mobile Test',
        ['*'],
        now()->addDays(7)
    )->plainTextToken;
}

function apiPatientProfileData(array $overrides = []): array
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

function apiPatientContactData(array $overrides = []): array
{
    return array_replace([
        'name' => 'Paciente actualizado',
        'last_name' => 'Prueba',
        'telefono' => '3201234567',
        'direccion' => 'Nueva direccion',
        'ciudad' => 'Duitama',
    ], $overrides);
}

// Autenticación y autorización.

test('profile endpoints require authentication', function (
    string $method,
    string $uri
) {
    $this->json($method, $uri)
        ->assertUnauthorized();
})->with([
    ['GET', '/api/v1/profile'],
    ['PUT', '/api/v1/profile'],
    ['GET', '/api/v1/profile/document-types'],
]);

test('unsupported roles cannot access profile endpoints', function (
    string $role,
    string $method,
    string $uri
) {
    $user = User::factory()->create([
        'rol' => $role,
        'estado' => 'activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->json($method, $uri)
        ->assertForbidden();
})->with([
    'administrador',
    'auxiliar',
])->with([
    ['GET', '/api/v1/profile'],
    ['PUT', '/api/v1/profile'],
    ['GET', '/api/v1/profile/document-types'],
]);

test('expired tokens cannot access the profile', function () {
    $user = User::factory()->create();

    $token = $user->createToken(
        'Expired token',
        ['*'],
        now()->subMinute()
    )->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/profile')
        ->assertUnauthorized();
});

test('revoked tokens cannot access the profile', function () {
    $user = User::factory()->create();

    $token = apiProfileToken($user);

    $user->tokens()->delete();

    $this->withToken($token)
        ->getJson('/api/v1/profile')
        ->assertUnauthorized();
});

// Consulta del perfil.

test('patient without profile can consult personal information', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $response = $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile');

    $response
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('user.rol', 'paciente')
        ->assertJsonPath('perfil_completo', false)
        ->assertJsonPath('puede_editar_documento', true)
        ->assertJsonPath('perfil', null);

    $this->assertDatabaseCount('paciente', 0);
});

test('patient can consult an existing profile', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    app(ProfileService::class)->update(
        $user,
        apiPatientProfileData()
    );

    $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('perfil_completo', true)
        ->assertJsonPath('puede_editar_documento', false)
        ->assertJsonPath('perfil.tipodoc', 'Cedula Ciudadania')
        ->assertJsonPath('perfil.numdoc', '9000000001')
        ->assertJsonPath('perfil.telefono', '3101234567')
        ->assertJsonPath('perfil.ciudad', 'Tunja')
        ->assertJsonPath('perfil.estado', 'Activo');
});

test('professional without profile can consult personal information', function () {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('user.rol', 'profesional')
        ->assertJsonPath('perfil_completo', false)
        ->assertJsonPath('puede_editar_documento', false)
        ->assertJsonPath('perfil', null);
});

test('professional can consult an existing profile', function () {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $user->profesional()->create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '8000000001',
        'telefono' => '3101234567',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('perfil_completo', true)
        ->assertJsonPath('puede_editar_documento', false)
        ->assertJsonPath('perfil.numdoc', '8000000001')
        ->assertJsonPath('perfil.estado', 'Activo')
        ->assertJsonMissingPath('perfil.ciudad')
        ->assertJsonMissingPath('perfil.direccion');
});

test('profile does not expose sensitive account attributes', function () {
    $user = User::factory()->create();

    $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonMissingPath('user.password')
        ->assertJsonMissingPath('user.remember_token')
        ->assertJsonMissingPath('user.tokens')
        ->assertJsonMissingPath('user.email_verified_at')
        ->assertJsonMissingPath('user.estado');
});

test('profile responses cannot be cached', function () {
    $user = User::factory()->create();

    $response = $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile')
        ->assertOk();

    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private');
});

// Catálogo de documentos.

test('supported roles can consult the shared document catalog', function (
    string $role
) {
    $user = User::factory()->create([
        'rol' => $role,
        'estado' => 'activo',
    ]);

    $expected = [];

    foreach (UserDataRules::TIPOS_DOCUMENTO as $value => $label) {
        $expected[] = [
            'value' => $value,
            'label' => $label,
        ];
    }

    $this->withToken(apiProfileToken($user))
        ->getJson('/api/v1/profile/document-types')
        ->assertOk()
        ->assertExactJson([
            'tipos_documento' => $expected,
        ]);
})->with([
    'paciente',
    'profesional',
]);

// Completitud del perfil.

test('patient can complete their profile through the API', function () {
    $user = User::factory()->create([
        'rol' => 'paciente',
        'estado' => 'activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData()
        )
        ->assertOk()
        ->assertJsonPath('perfil_completo', true)
        ->assertJsonPath('puede_editar_documento', false)
        ->assertJsonPath('user.name', 'Paciente')
        ->assertJsonPath('perfil.numdoc', '9000000001');

    $this->assertDatabaseHas('paciente', [
        'idusuario' => $user->id,
        'numdoc' => '9000000001',
        'estadopaciente' => 'Activo',
    ]);

    $this->assertDatabaseCount('paciente', 1);

    expect($user->fresh()->name)->toBe('Paciente');
});

test('patient profile completion requires mandatory fields', function (
    string $field
) {
    $user = User::factory()->create();

    $data = apiPatientProfileData();

    unset($data[$field]);

    $this->withToken(apiProfileToken($user))
        ->putJson('/api/v1/profile', $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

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

test('invalid document types are rejected by the API', function () {
    $user = User::factory()->create();

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData([
                'tipodoc' => 'Documento invalido',
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tipodoc');

    $this->assertDatabaseCount('paciente', 0);
});

test('duplicate patient documents are rejected by the API', function () {
    $firstUser = User::factory()->create();
    $secondUser = User::factory()->create();

    app(ProfileService::class)->update(
        $firstUser,
        apiPatientProfileData()
    );

    $this->withToken(apiProfileToken($secondUser))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData()
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('numdoc');

    $this->assertDatabaseCount('paciente', 1);

    expect($secondUser->paciente()->exists())->toBeFalse();
});

// Actualización del perfil.

test('patient can update contact information without changing documents', function () {
    $user = User::factory()->create();

    app(ProfileService::class)->update(
        $user,
        apiPatientProfileData()
    );

    $original = $user->paciente()->firstOrFail();

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientContactData()
        )
        ->assertOk()
        ->assertJsonPath('user.name', 'Paciente actualizado')
        ->assertJsonPath('perfil.telefono', '3201234567')
        ->assertJsonPath('perfil.ciudad', 'Duitama')
        ->assertJsonPath('perfil.numdoc', '9000000001');

    $updated = $user->paciente()->firstOrFail();

    expect($updated->idpaciente)
        ->toBe($original->idpaciente)
        ->and($updated->tipodoc)
        ->toBe($original->tipodoc)
        ->and($updated->numdoc)
        ->toBe($original->numdoc);

    $this->assertDatabaseCount('paciente', 1);
});

test('existing patient documents cannot be modified through the API', function (
    string $field,
    string $value
) {
    $user = User::factory()->create();

    app(ProfileService::class)->update(
        $user,
        apiPatientProfileData()
    );

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientContactData([
                $field => $value,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $profile = $user->paciente()->firstOrFail();

    expect($profile->tipodoc)
        ->toBe('Cedula Ciudadania')
        ->and($profile->numdoc)
        ->toBe('9000000001');

    $this->assertDatabaseCount('paciente', 1);
})->with([
    ['tipodoc', 'Pasaporte'],
    ['numdoc', '9000000002'],
]);

test('professional can update personal information preserving operational state', function (
    string $state
) {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $user->profesional()->create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '8000000001',
        'telefono' => '3101234567',
        'estadoprofesionalsalud' => $state,
    ]);

    $this->withToken(apiProfileToken($user))
        ->putJson('/api/v1/profile', [
            'name' => 'Profesional actualizado',
            'last_name' => 'Prueba',
            'telefono' => '3201234567',
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Profesional actualizado')
        ->assertJsonPath('perfil.telefono', '3201234567')
        ->assertJsonPath('perfil.estado', $state)
        ->assertJsonPath('perfil.numdoc', '8000000001');

    expect(
        $user->profesional()->firstOrFail()
            ->estadoprofesionalsalud
    )->toBe($state);
})->with([
    'Activo',
    'Pendiente',
    'Inactivo',
]);

test('professional cannot create their own professional profile', function () {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->putJson('/api/v1/profile', [
            'name' => 'Profesional',
            'last_name' => 'Prueba',
            'telefono' => '3101234567',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('profile');

    $this->assertDatabaseCount('profesionalsalud', 0);
});

test('professional cannot submit patient fields or protected profile fields', function (
    string $field,
    string $value
) {
    $user = User::factory()->create([
        'rol' => 'profesional',
        'estado' => 'activo',
    ]);

    $user->profesional()->create([
        'tipodoc' => 'Cedula Ciudadania',
        'numdoc' => '8000000001',
        'telefono' => '3101234567',
        'estadoprofesionalsalud' => 'Activo',
    ]);

    $this->withToken(apiProfileToken($user))
        ->putJson('/api/v1/profile', [
            'name' => 'Profesional',
            'last_name' => 'Prueba',
            'telefono' => '3201234567',
            $field => $value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->assertDatabaseHas('profesionalsalud', [
        'idusuario' => $user->id,
        'numdoc' => '8000000001',
        'tipodoc' => 'Cedula Ciudadania',
        'telefono' => '3101234567',
        'estadoprofesionalsalud' => 'Activo',
    ]);
})->with([
    ['ciudad', 'Tunja'],
    ['direccion', 'Nueva direccion'],
    ['tipodoc', 'Pasaporte'],
    ['numdoc', '8000000002'],
    ['estadoprofesionalsalud', 'Inactivo'],
]);

// Protección de atributos y credenciales.

test('profile API rejects protected account attributes', function (
    string $field,
    mixed $value
) {
    $user = User::factory()->create();

    $originalName = $user->name;
    $originalEmail = $user->email;
    $originalPassword = $user->password;

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData([
                $field => $value,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $user->refresh();

    expect($user->name)
        ->toBe($originalName)
        ->and($user->email)
        ->toBe($originalEmail)
        ->and($user->password)
        ->toBe($originalPassword)
        ->and($user->rol)
        ->toBe('paciente')
        ->and($user->estado)
        ->toBe('activo');

    $this->assertDatabaseCount('paciente', 0);
})->with([
    ['email', 'modified@example.com'],
    ['password', 'NewPassword123'],
    ['rol', 'administrador'],
    ['estado', 'inactivo'],
    ['estadopaciente', 'Inactivo'],
    ['email_verified_at', null],
    ['id', 999],
    ['idpaciente', 999],
    ['remember_token', 'modified'],
]);

test('patient cannot assign their profile to another user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData([
                'idusuario' => $otherUser->id,
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('idusuario');

    expect($user->paciente()->exists())
        ->toBeFalse()
        ->and($otherUser->paciente()->exists())
        ->toBeFalse();

    $this->assertDatabaseCount('paciente', 0);
});

test('profile update preserves account credentials and verification', function () {
    $user = User::factory()->create();

    $originalEmail = $user->email;
    $originalPassword = $user->password;
    $originalVerification = $user->email_verified_at;
    $originalRememberToken = $user->remember_token;

    $token = apiProfileToken($user);

    $this->withToken($token)
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData()
        )
        ->assertOk();

    $user->refresh();

    expect($user->email)
        ->toBe($originalEmail)
        ->and($user->password)
        ->toBe($originalPassword)
        ->and($user->remember_token)
        ->toBe($originalRememberToken)
        ->and($user->email_verified_at->equalTo(
            $originalVerification
        ))
        ->toBeTrue()
        ->and(Hash::check('password', $user->password))
        ->toBeTrue();

    expect($user->tokens()->count())->toBe(1);
});

test('failed profile validation does not partially update personal information', function () {
    $user = User::factory()->create([
        'name' => 'Nombre original',
        'last_name' => 'Apellido original',
    ]);

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData([
                'numdoc' => '',
            ])
        )
        ->assertUnprocessable()
        ->assertJsonValidationErrors('numdoc');

    $user->refresh();

    expect($user->name)
        ->toBe('Nombre original')
        ->and($user->last_name)
        ->toBe('Apellido original');

    $this->assertDatabaseCount('paciente', 0);
});

test('profile changes made through the API are visible to the shared service', function () {
    $user = User::factory()->create();

    $this->withToken(apiProfileToken($user))
        ->putJson(
            '/api/v1/profile',
            apiPatientProfileData()
        )
        ->assertOk();

    $profile = app(ProfileService::class)->getProfile($user);

    expect($profile->name)
        ->toBe('Paciente')
        ->and($profile->paciente->numdoc)
        ->toBe('9000000001')
        ->and($profile->paciente->ciudad)
        ->toBe('Tunja');
});
