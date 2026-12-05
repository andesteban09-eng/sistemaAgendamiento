@extends('layouts.admin')

@section('contenido')
    @php
        $activo = $auxiliar->estado === 'activo';

        $verificado = $auxiliar->hasVerifiedEmail();
    @endphp

    <div class="sigac-page">

        <x-sigac.page-header title="Información del auxiliar"
            subtitle="Consulta detallada de la información personal y de acceso." eyebrow="SIGAC · GESTIÓN DE AUXILIARES">

            <x-slot:actions>

                <a href="{{ route('admin.auxiliares.index') }}" class="btn sigac-btn-light">

                    <i class="bi bi-arrow-left"></i>
                    Volver
                </a>

                <a href="{{ route('admin.auxiliares.edit', $auxiliar) }}"
                    class="btn sigac-btn-light">

                    <i class="bi bi-pencil"></i>
                    Editar auxiliar
                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        {{-- Estado de la cuenta --}}

        @unless ($activo)
            <x-sigac.alert variant="warning" title="Cuenta inactiva">

                Este auxiliar no puede acceder al sistema.
                Su información permanece registrada y puede
                reactivarse desde la gestión de auxiliares.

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
                        {{ $auxiliar->name }}
                        {{ $auxiliar->last_name }}
                    </h2>

                    <p class="sigac-description mb-0">
                        Auxiliar #{{ $auxiliar->id }}
                    </p>

                </div>

                <x-sigac.status :label="$activo ? 'Activo' : 'Inactivo'" :variant="$activo ? 'success' : 'neutral'" />

            </div>

            <hr>

            <dl class="sigac-details">

                <div>
                    <dt>Nombre completo</dt>

                    <dd>
                        {{ $auxiliar->name }}
                        {{ $auxiliar->last_name }}
                    </dd>
                </div>

                <div>
                    <dt>Correo electrónico</dt>
                    <dd>{{ $auxiliar->email }}</dd>
                </div>

                <div>
                    <dt>Rol</dt>
                    <dd>{{ ucfirst($auxiliar->rol) }}</dd>
                </div>

            </dl>

        </x-sigac.card>

        {{-- Seguridad --}}

        <x-sigac.card title="Seguridad de la cuenta" subtitle="Estado de acceso y verificación de identidad.">

            <dl class="sigac-details">

                <div>
                    <dt>Estado de la cuenta</dt>

                    <dd>
                        <x-sigac.status :label="$activo ? 'Activo' : 'Inactivo'" :variant="$activo ? 'success' : 'neutral'" />
                    </dd>
                </div>

                <div>
                    <dt>Verificación del correo</dt>

                    <dd>
                        <x-sigac.status :label="$verificado ? 'Verificado' : 'Pendiente de verificación'" :variant="$verificado ? 'success' : 'warning'" />
                    </dd>
                </div>

                <div>
                    <dt>Fecha de verificación</dt>

                    <dd>
                        {{ $auxiliar->email_verified_at?->format('d/m/Y H:i') ?? 'Sin verificar' }}
                    </dd>
                </div>

                <div>
                    <dt>Acceso al sistema</dt>

                    <dd>

                        @if (!$activo)
                            <x-sigac.status label="Bloqueado" variant="danger" />
                        @elseif (!$verificado)
                            <x-sigac.status label="Limitado a verificación" variant="warning" />
                        @else
                            <x-sigac.status label="Habilitado" variant="success" />
                        @endif

                    </dd>
                </div>

            </dl>

        </x-sigac.card>

        {{-- Información del registro --}}

        <x-sigac.card title="Información del registro" subtitle="Datos de creación y actualización de la cuenta.">

            <dl class="sigac-details">

                <div>
                    <dt>ID usuario</dt>
                    <dd>{{ $auxiliar->id }}</dd>
                </div>

                <div>
                    <dt>Fecha de registro</dt>

                    <dd>
                        {{ $auxiliar->created_at?->format('d/m/Y H:i') ?? 'No registrada' }}
                    </dd>
                </div>

                <div>
                    <dt>Última actualización</dt>

                    <dd>
                        {{ $auxiliar->updated_at?->format('d/m/Y H:i') ?? 'No registrada' }}
                    </dd>
                </div>

            </dl>

        </x-sigac.card>

    </div>
@endsection
