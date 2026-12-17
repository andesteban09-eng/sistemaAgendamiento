@php
    $profesional = $profesional ?? null;
    $usuario = $usuario ?? $profesional?->user;

    $esEdicion = $usuario !== null;

    $tiposDocumento = \App\Rules\UserDataRules::TIPOS_DOCUMENTO;

    $activo = $usuario?->estado === 'activo';
    $verificado = $usuario?->hasVerifiedEmail() ?? false;

    $etiquetaEstado = $activo ? 'Activo' : 'Inactivo';
    $varianteEstado = $activo ? 'success' : 'neutral';

    $etiquetaVerificacion = $verificado ? 'Verificado' : 'Sin verificar';

    $varianteVerificacion = $verificado ? 'success' : 'warning';

    $serviciosSeleccionados = (array) old('servicios', session()->hasOldInput() ? [] : $serviciosAsignados ?? []);

    $estadoOperativo = $profesional?->estadoprofesionalsalud;

    $etiquetaOperativa = $estadoOperativo ?? 'Sin registrar';

    $varianteOperativa = match ($estadoOperativo) {
        'Activo' => 'success',
        'Pendiente' => 'warning',
        default => 'neutral',
    };
@endphp

{{-- Datos de acceso --}}

<x-sigac.card title="Datos de acceso" subtitle="Información de la cuenta del profesional.">

    <div class="sigac-form-grid">

        <div>
            <label for="name" class="form-label">
                Nombre <span class="text-danger">*</span>
            </label>

            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror"
                value="{{ old('name', $usuario?->name) }}" maxlength="255" required>

            @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label for="last_name" class="form-label">
                Apellido <span class="text-danger">*</span>
            </label>

            <input type="text" name="last_name" id="last_name"
                class="form-control @error('last_name') is-invalid @enderror"
                value="{{ old('last_name', $usuario?->last_name) }}" maxlength="255" required>

            @error('last_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label for="email" class="form-label">
                Correo electrónico <span class="text-danger">*</span>
            </label>

            <input type="email" name="email" id="email"
                class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $usuario?->email) }}"
                maxlength="255" required>

            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label for="password" class="form-label">

                @if ($esEdicion)
                    Nueva contraseña
                @else
                    Contraseña <span class="text-danger">*</span>
                @endif

            </label>

            <input type="password" name="password" id="password"
                class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" minlength="8"
                @required(!$esEdicion)>

            @if ($esEdicion)
                <div class="form-text">
                    Déjalo vacío si no deseas cambiar la contraseña.
                </div>
            @endif

            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        @if ($esEdicion)
            <div>
                <label class="form-label">
                    Estado de la cuenta
                </label>

                <div>
                    <x-sigac.status :label="$etiquetaEstado" :variant="$varianteEstado" />
                </div>

                <div class="form-text">
                    Se administra desde el listado de profesionales.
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
        @endif

    </div>

</x-sigac.card>

{{-- Información profesional --}}

<x-sigac.card title="Información profesional" subtitle="Datos de identificación y contacto.">

    <div class="sigac-form-grid">

        <div>
            <label for="tipodoc" class="form-label">
                Tipo de documento <span class="text-danger">*</span>
            </label>

            <select name="tipodoc" id="tipodoc" class="form-select @error('tipodoc') is-invalid @enderror" required>

                <option value="">Seleccione...</option>

                @foreach ($tiposDocumento as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected(old('tipodoc', $profesional?->tipodoc) === $valor)>
                        {{ $etiqueta }}
                    </option>
                @endforeach

            </select>

            @error('tipodoc')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label for="numdoc" class="form-label">
                Número de documento <span class="text-danger">*</span>
            </label>

            <input type="text" name="numdoc" id="numdoc"
                class="form-control @error('numdoc') is-invalid @enderror"
                value="{{ old('numdoc', $profesional?->numdoc) }}" maxlength="45" required>

            @error('numdoc')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div>
            <label for="telefono" class="form-label">
                Teléfono <span class="text-danger">*</span>
            </label>

            <input type="text" name="telefono" id="telefono"
                class="form-control @error('telefono') is-invalid @enderror"
                value="{{ old('telefono', $profesional?->telefono) }}" maxlength="20" required>

            @error('telefono')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        @if ($esEdicion)
            <div>
                <label class="form-label">
                    Estado operativo
                </label>

                <div>
                    <x-sigac.status :label="$etiquetaOperativa" :variant="$varianteOperativa" />
                </div>

                <div class="form-text">
                    La habilitación profesional se administra
                    mediante las acciones del listado.
                </div>
            </div>
        @endif

    </div>

</x-sigac.card>

{{-- Servicios asignados --}}

<x-sigac.card title="Servicios que puede prestar"
    subtitle="Selecciona los servicios que este profesional está autorizado para prestar.">

    @error('servicios')
        <x-sigac.alert variant="danger">
            {{ $message }}
        </x-sigac.alert>
    @enderror

    @error('servicios.*')
        <x-sigac.alert variant="danger">
            {{ $message }}
        </x-sigac.alert>
    @enderror

    @forelse ($servicios->groupBy('tipoServicio.nombre') as $nombreTipo => $serviciosTipo)

        <fieldset class="mb-4">

            <legend class="fs-6 fw-semibold border-bottom pb-2 mb-3">
                {{ $nombreTipo }}
            </legend>

            <div class="row g-3">

                @foreach ($serviciosTipo as $servicio)
                    <div class="col-12 col-md-6 col-lg-4">

                        <div class="border rounded-3 p-3 h-100">

                            <div class="form-check mb-0">

                                <input type="checkbox" class="form-check-input" name="servicios[]"
                                    value="{{ $servicio->idservicio }}" id="servicio{{ $servicio->idservicio }}"
                                    @checked(in_array($servicio->idservicio, $serviciosSeleccionados))>

                                <label class="form-check-label" for="servicio{{ $servicio->idservicio }}">

                                    {{ $servicio->nombre }}

                                </label>

                            </div>

                        </div>

                    </div>
                @endforeach

            </div>

        </fieldset>

    @empty

        <x-sigac.empty-state title="No hay servicios disponibles"
            description="No hay servicios activos disponibles para asignar." icon="clipboard-x" />

    @endforelse

</x-sigac.card>
