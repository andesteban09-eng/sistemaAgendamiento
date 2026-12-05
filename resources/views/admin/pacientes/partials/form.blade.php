@php
    $paciente = $paciente ?? null;
    $usuario = $usuario ?? $paciente?->user;

    $esEdicion = $usuario !== null;
    $perfilCompleto = $paciente !== null;

    $activo = $usuario?->estado === 'activo';
    $verificado = $usuario?->hasVerifiedEmail() ?? false;

    $etiquetaEstado = $activo ? 'Activo' : 'Inactivo';
    $varianteEstado = $activo ? 'success' : 'neutral';

    $etiquetaVerificacion = $verificado ? 'Verificado' : 'Pendiente de verificación';

    $varianteVerificacion = $verificado ? 'success' : 'warning';

    $etiquetaPerfil = $perfilCompleto ? 'Registrado' : 'Sin perfil asociado';

    $variantePerfil = $perfilCompleto ? 'success' : 'warning';

    $tiposDocumento = [
        'Cedula Ciudadania' => 'Cédula de Ciudadanía',
        'Tarjeta Identidad' => 'Tarjeta de Identidad',
        'Cedula Extranjeria' => 'Cédula de Extranjería',
        'Pasaporte' => 'Pasaporte',
        'Registro Civil' => 'Registro Civil',
        'Permiso Proteccion Temporal' => 'Permiso de Protección Temporal',
        'Otro' => 'Otro',
    ];
@endphp

{{-- Datos de acceso --}}

<x-sigac.card title="Datos de acceso" subtitle="Información de la cuenta de usuario.">

    @if ($esEdicion)
        <div class="alert alert-info mb-4" role="alert">

            <strong>Seguridad de la cuenta</strong>

            <p class="mb-0 mt-2">
                Si modificas el correo electrónico,
                se cerrarán las sesiones existentes,
                se revocarán las credenciales de acceso
                y el paciente deberá verificar nuevamente
                su correo electrónico.
            </p>

        </div>
    @endif

    <div class="sigac-form-grid">

        {{-- Nombre --}}

        <div>

            <label for="name" class="form-label">
                Nombre <span class="text-danger">*</span>
            </label>

            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                value="{{ old('name', $usuario?->name) }}" maxlength="255" required>

            @error('name')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Apellido --}}

        <div>

            <label for="last_name" class="form-label">
                Apellido <span class="text-danger">*</span>
            </label>

            <input type="text" name="last_name" id="last_name"
                class="form-control @error('last_name') is-invalid @enderror"
                value="{{ old('last_name', $usuario?->last_name) }}" maxlength="255" required>

            @error('last_name')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Correo electrónico --}}

        <div>

            <label for="email" class="form-label">
                Correo electrónico
                <span class="text-danger">*</span>
            </label>

            <input type="email" name="email" id="email"
                class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $usuario?->email) }}"
                maxlength="255" required>

            @error('email')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Contraseña únicamente durante el registro --}}

        @unless ($esEdicion)

            <div>

                <label for="password" class="form-label">
                    Contraseña
                    <span class="text-danger">*</span>
                </label>

                <input type="password" name="password" id="password"
                    class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" minlength="8"
                    required>

                <div class="form-text">
                    La contraseña debe tener al menos
                    8 caracteres.
                </div>

                @error('password')
                    <div class="invalid-feedback">
                        {{ $message }}
                    </div>
                @enderror

            </div>

        @endunless

    </div>

</x-sigac.card>

{{-- Información del paciente --}}

<x-sigac.card title="Información del paciente" subtitle="Datos de identificación y contacto.">

    @if ($esEdicion && !$perfilCompleto)
        <div class="alert alert-warning mb-4" role="alert">

            <strong>Perfil pendiente de completar</strong>

            <p class="mb-0 mt-2">
                Este usuario todavía no tiene un perfil
                de paciente asociado.

                Al guardar la información se creará su perfil
                sin generar una nueva cuenta ni modificar
                su estado de acceso.
            </p>

        </div>
    @endif

    <div class="sigac-form-grid">

        {{-- Tipo de documento --}}

        <div>

            <label for="tipodoc" class="form-label">
                Tipo de documento
                <span class="text-danger">*</span>
            </label>

            <select name="tipodoc" id="tipodoc" class="form-select @error('tipodoc') is-invalid @enderror" required>

                <option value="">Seleccione...</option>

                @foreach ($tiposDocumento as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected(old('tipodoc', $paciente?->tipodoc) === $valor)>

                        {{ $etiqueta }}

                    </option>
                @endforeach

            </select>

            @error('tipodoc')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Número de documento --}}

        <div>

            <label for="numdoc" class="form-label">
                Número de documento
                <span class="text-danger">*</span>
            </label>

            <input type="text" name="numdoc" id="numdoc"
                class="form-control @error('numdoc') is-invalid @enderror"
                value="{{ old('numdoc', $paciente?->numdoc) }}" maxlength="45" required>

            @error('numdoc')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Teléfono --}}

        <div>

            <label for="telefono" class="form-label">
                Teléfono <span class="text-danger">*</span>
            </label>

            <input type="text" name="telefono" id="telefono"
                class="form-control @error('telefono') is-invalid @enderror"
                value="{{ old('telefono', $paciente?->telefono) }}" maxlength="20" required>

            @error('telefono')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Ciudad --}}

        <div>

            <label for="ciudad" class="form-label">
                Ciudad <span class="text-danger">*</span>
            </label>

            <input type="text" name="ciudad" id="ciudad"
                class="form-control @error('ciudad') is-invalid @enderror"
                value="{{ old('ciudad', $paciente?->ciudad) }}" maxlength="60" required>

            @error('ciudad')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Dirección --}}

        <div class="sigac-form-full">

            <label for="direccion" class="form-label">
                Dirección <span class="text-danger">*</span>
            </label>

            <input type="text" name="direccion" id="direccion"
                class="form-control @error('direccion') is-invalid @enderror"
                value="{{ old('direccion', $paciente?->direccion) }}" maxlength="150" required>

            @error('direccion')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

    </div>

</x-sigac.card>

{{-- Estado de la cuenta --}}

@if ($esEdicion)
    <x-sigac.card title="Estado y seguridad" subtitle="Información sobre la habilitación de la cuenta.">

        <div class="sigac-form-grid">

            <div>

                <label class="form-label">
                    Estado de la cuenta
                </label>

                <div>

                    <x-sigac.status :label="$etiquetaEstado" :variant="$varianteEstado" />

                </div>

                <div class="form-text">
                    La activación y desactivación se gestionan
                    desde el listado de pacientes.
                </div>

            </div>

            <div>

                <label class="form-label">
                    Verificación del correo
                </label>

                <div>

                    <x-sigac.status :label="$etiquetaVerificacion" :variant="$varianteVerificacion" />

                </div>

            </div>

            <div>

                <label class="form-label">
                    Perfil del paciente
                </label>

                <div>

                    <x-sigac.status :label="$etiquetaPerfil" :variant="$variantePerfil" />

                </div>

            </div>

        </div>

    </x-sigac.card>
@endif
