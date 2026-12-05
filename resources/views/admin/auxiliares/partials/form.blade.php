@php
    $auxiliar = $auxiliar ?? null;
    $esEdicion = $auxiliar !== null;

    $activo = $auxiliar?->estado === 'activo';
    $verificado = $auxiliar?->hasVerifiedEmail() ?? false;

    $etiquetaEstado = $activo ? 'Activo' : 'Inactivo';
    $varianteEstado = $activo ? 'success' : 'neutral';

    $etiquetaVerificacion = $verificado ? 'Verificado' : 'Pendiente de verificación';

    $varianteVerificacion = $verificado ? 'success' : 'warning';
@endphp

<x-sigac.card title="Datos del auxiliar" subtitle="Información personal y credenciales de acceso al sistema.">

    @if ($esEdicion)
        <div class="alert alert-info mb-4" role="alert">

            <strong>Seguridad de la cuenta</strong>

            <p class="mb-0 mt-2">
                Si modificas el correo electrónico o la contraseña,
                se cerrarán las sesiones existentes y se revocarán
                los tokens de acceso del auxiliar.
            </p>

            <p class="mb-0 mt-2">
                Si modificas el correo electrónico, el auxiliar
                deberá verificar nuevamente su dirección de correo.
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
                value="{{ old('name', $auxiliar?->name) }}" maxlength="255" required>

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
                value="{{ old('last_name', $auxiliar?->last_name) }}" maxlength="255" required>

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
                class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $auxiliar?->email) }}"
                maxlength="255" required>

            @error('email')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        {{-- Contraseña --}}

        <div>

            <label for="password" class="form-label">

                @if ($esEdicion)
                    Nueva contraseña
                @else
                    Contraseña
                    <span class="text-danger">*</span>
                @endif

            </label>

            <input type="password" name="password" id="password"
                class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" minlength="8"
                @required(!$esEdicion)>

            <div class="form-text">

                @if ($esEdicion)
                    Déjalo vacío si no deseas cambiar la contraseña.
                    La nueva contraseña debe tener al menos
                    8 caracteres.
                @else
                    La contraseña debe tener al menos 8 caracteres.
                @endif

            </div>

            @error('password')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror

        </div>

        @if ($esEdicion)
            {{-- Estado de la cuenta --}}

            <div>

                <label class="form-label">
                    Estado de la cuenta
                </label>

                <div>

                    <x-sigac.status :label="$etiquetaEstado" :variant="$varianteEstado" />

                </div>

                <div class="form-text">
                    La activación y desactivación se gestionan
                    mediante las acciones administrativas.
                </div>

            </div>

            {{-- Verificación del correo --}}

            <div>

                <label class="form-label">
                    Verificación del correo
                </label>

                <div>

                    <x-sigac.status :label="$etiquetaVerificacion" :variant="$varianteVerificacion" />

                </div>

            </div>
        @endif

    </div>

</x-sigac.card>
