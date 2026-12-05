@extends('layouts.admin')

@section('contenido')
    @php
        $activo = $usuario->estado === 'activo';

        $verificado = $usuario->hasVerifiedEmail();

        $perfilCompleto = $paciente !== null;

        $estadoCuenta = ucfirst($usuario->estado);

        $varianteCuenta = $activo ? 'success' : 'neutral';

        $estadoPerfil = $paciente?->estadopaciente ?? 'Sin perfil asociado';

        $varianteEstadoPerfil = match ($estadoPerfil) {
            'Activo' => 'success',
            'Inactivo' => 'neutral',
            default => 'warning',
        };

        $etiquetaVerificacion = $verificado ? 'Verificado' : 'Sin verificar';

        $varianteVerificacion = $verificado ? 'success' : 'warning';

        $etiquetaPerfil = $perfilCompleto ? 'Completo' : 'Incompleto';

        $variantePerfil = $perfilCompleto ? 'success' : 'warning';

        $estadoEsperado = $activo ? 'Activo' : 'Inactivo';

        $estadosSincronizados = !$perfilCompleto || $estadoPerfil === $estadoEsperado;
    @endphp

    <div class="sigac-page">

        <x-sigac.page-header title="Información del paciente"
            subtitle="Consulta detallada de la cuenta y el perfil del paciente." eyebrow="SIGAC · GESTIÓN DE PACIENTES">

            <x-slot:actions>

                <a href="{{ route('admin.pacientes.index') }}" class="btn sigac-btn-light">

                    <i class="bi bi-arrow-left"></i>
                    Volver

                </a>

                <a href="{{ route('admin.pacientes.edit', $usuario) }}" class="btn sigac-btn-light">

                    <i class="bi bi-pencil"></i>
                    Editar paciente

                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        {{-- Estado del registro --}}

        @unless ($perfilCompleto)
            <x-sigac.alert variant="warning" title="Perfil pendiente de completar">

                Esta cuenta todavía no tiene un perfil de paciente
                asociado. Puedes completar su información mediante
                la opción Editar paciente.

            </x-sigac.alert>
        @endunless

        @unless ($estadosSincronizados)
            <x-sigac.alert variant="warning" title="Inconsistencia en el estado del paciente">

                El estado de la cuenta no coincide con el estado
                del perfil registrado.

                Al guardar la información del paciente desde
                la opción de edición, el perfil se sincronizará
                con el estado actual de la cuenta.

            </x-sigac.alert>
        @endunless

        {{-- Información personal --}}

        <x-sigac.card>

            <div class="sigac-identity">

                <div class="sigac-icon sigac-icon-info">

                    <i class="bi bi-person" aria-hidden="true"></i>

                </div>

                <div class="sigac-identity-content">

                    <h2>

                        {{ $usuario->name }}
                        {{ $usuario->last_name }}

                    </h2>

                    <p class="sigac-description mb-0">

                        @if ($perfilCompleto)
                            Paciente #{{ $paciente->idpaciente }}
                        @else
                            Usuario #{{ $usuario->id }}
                            · Sin perfil asociado
                        @endif

                    </p>

                </div>

                <x-sigac.status :label="$estadoCuenta" :variant="$varianteCuenta" />

            </div>

            <hr>

            <dl class="sigac-details">

                <div>

                    <dt>Nombre completo</dt>

                    <dd>

                        {{ $usuario->name }}
                        {{ $usuario->last_name }}

                    </dd>

                </div>

                <div>

                    <dt>Correo electrónico</dt>

                    <dd>{{ $usuario->email }}</dd>

                </div>

                <div>

                    <dt>Tipo de documento</dt>

                    <dd>

                        {{ $paciente?->tipodoc ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>Número de documento</dt>

                    <dd>

                        {{ $paciente?->numdoc ?? 'No registrado' }}

                    </dd>

                </div>

            </dl>

        </x-sigac.card>

        {{-- Información de contacto --}}

        <x-sigac.card title="Información de contacto" subtitle="Datos registrados por el paciente o el administrador.">

            <dl class="sigac-details">

                <div>

                    <dt>Teléfono</dt>

                    <dd>

                        {{ $paciente?->telefono ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>Ciudad</dt>

                    <dd>

                        {{ $paciente?->ciudad ?? 'No registrado' }}

                    </dd>

                </div>

                <div class="sigac-details-full">

                    <dt>Dirección</dt>

                    <dd>

                        {{ $paciente?->direccion ?? 'No registrado' }}

                    </dd>

                </div>

            </dl>

        </x-sigac.card>

        {{-- Información del registro --}}

        <x-sigac.card title="Información del registro" subtitle="Identificadores y datos de registro en SIGAC.">

            <dl class="sigac-details">

                <div>

                    <dt>ID paciente</dt>

                    <dd>

                        {{ $paciente?->idpaciente ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>ID usuario</dt>

                    <dd>{{ $usuario->id }}</dd>

                </div>

                <div>

                    <dt>Fecha de registro del perfil</dt>

                    <dd>

                        {{ $paciente?->fecharegistro ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>Registro del perfil</dt>

                    <dd>

                        <x-sigac.status :label="$etiquetaPerfil" :variant="$variantePerfil" />

                    </dd>

                </div>

            </dl>

        </x-sigac.card>

        {{-- Seguridad de la cuenta --}}

        <x-sigac.card title="Estado y seguridad" subtitle="Información sobre el acceso y la habilitación del paciente.">

            <dl class="sigac-details">

                <div>

                    <dt>Estado de la cuenta</dt>

                    <dd>

                        <x-sigac.status :label="$estadoCuenta" :variant="$varianteCuenta" />

                    </dd>

                </div>

                <div>

                    <dt>Estado del paciente</dt>

                    <dd>

                        <x-sigac.status :label="$estadoPerfil" :variant="$varianteEstadoPerfil" />

                    </dd>

                </div>

                <div>

                    <dt>Verificación del correo</dt>

                    <dd>

                        <x-sigac.status :label="$etiquetaVerificacion" :variant="$varianteVerificacion" />

                    </dd>

                </div>

                <div>

                    <dt>Fecha de verificación</dt>

                    <dd>

                        {{ $usuario->email_verified_at?->format('d/m/Y H:i') ?? 'Pendiente de verificación' }}

                    </dd>

                </div>

            </dl>

            <hr>

            <p class="text-muted mb-0">

                La desactivación de una cuenta impide el acceso
                al sistema y revoca sus credenciales existentes,
                pero conserva la información del paciente y
                su historial de citas.

            </p>

        </x-sigac.card>

    </div>
@endsection
