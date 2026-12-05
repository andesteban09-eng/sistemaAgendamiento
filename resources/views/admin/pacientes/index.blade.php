@extends('layouts.admin')

@section('contenido')

    <div class="sigac-page">

        <x-sigac.page-header title="Gestión de pacientes"
            subtitle="Consulta y administra los pacientes registrados en el sistema." eyebrow="SIGAC · ADMINISTRACIÓN">

            <x-slot:actions>

                <a href="{{ route('admin.pacientes.create') }}" class="btn sigac-btn-light">

                    <i class="bi bi-person-plus"></i>
                    Nuevo paciente

                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        {{-- Mensajes --}}

        @if (session('success'))
            <x-sigac.alert variant="success" class="alert alert-dismissible fade show pe-5">

                {{ session('success') }}

                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar">
                </button>

            </x-sigac.alert>
        @endif

        @if (session('error'))
            <x-sigac.alert variant="danger">

                {{ session('error') }}

            </x-sigac.alert>
        @endif

        @if ($errors->any())
            <x-sigac.alert variant="danger" title="No fue posible completar la operación">

                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach

            </x-sigac.alert>
        @endif

        {{-- Listado --}}

        <x-sigac.card title="Pacientes registrados"
            subtitle="Información personal, estado de acceso y registro del perfil.">

            <div class="table-responsive">

                <table class="table sigac-table align-middle">

                    <thead>

                        <tr>
                            <th>ID usuario</th>
                            <th>Paciente</th>
                            <th>Documento</th>
                            <th>Teléfono</th>
                            <th>Ciudad</th>
                            <th>Cuenta</th>
                            <th>Verificación</th>
                            <th>Perfil</th>
                            <th class="text-end">Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        @forelse ($pacientes as $usuario)
                            @php
                                $paciente = $usuario->paciente;

                                $activo = $usuario->estado === 'activo';

                                $verificado = $usuario->hasVerifiedEmail();

                                $etiquetaEstado = $activo ? 'Activo' : 'Inactivo';

                                $varianteEstado = $activo ? 'success' : 'neutral';

                                $etiquetaVerificacion = $verificado ? 'Verificado' : 'Sin verificar';

                                $varianteVerificacion = $verificado ? 'success' : 'warning';

                                $etiquetaPerfil = $paciente ? 'Completo' : 'Incompleto';

                                $variantePerfil = $paciente ? 'success' : 'warning';

                                $tituloAccion = $activo ? 'Desactivar cuenta' : 'Activar cuenta';

                                $claseAccion = $activo ? 'btn-outline-danger' : 'btn-outline-success';

                                $iconoAccion = $activo ? 'bi-person-x' : 'bi-person-check';

                                $mensajeConfirmacion = $activo
                                    ? '¿Desea desactivar esta cuenta? Se cerrarán sus sesiones y se revocarán sus credenciales. El paciente y sus citas permanecerán registrados.'
                                    : '¿Desea activar esta cuenta? El paciente deberá autenticarse nuevamente y cumplir los requisitos de acceso.';
                            @endphp

                            <tr>

                                <td>{{ $usuario->id }}</td>

                                <td>

                                    <div class="sigac-table-entity">

                                        <div class="sigac-icon sigac-icon-info">

                                            <i class="bi bi-person"></i>

                                        </div>

                                        <div>

                                            <strong>
                                                {{ $usuario->name }}
                                                {{ $usuario->last_name }}
                                            </strong>

                                            <div class="text-muted">

                                                {{ $usuario->email }}

                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <td>

                                    <div class="text-muted">

                                        {{ $paciente?->tipodoc ?? 'Sin registrar' }}

                                    </div>

                                    <strong>

                                        {{ $paciente?->numdoc ?? '—' }}

                                    </strong>

                                </td>

                                <td>

                                    {{ $paciente?->telefono ?? '—' }}

                                </td>

                                <td>

                                    {{ $paciente?->ciudad ?? '—' }}

                                </td>

                                <td>

                                    <x-sigac.status :label="$etiquetaEstado" :variant="$varianteEstado" />

                                </td>

                                <td>

                                    <x-sigac.status :label="$etiquetaVerificacion" :variant="$varianteVerificacion" />

                                </td>

                                <td>

                                    <x-sigac.status :label="$etiquetaPerfil" :variant="$variantePerfil" />

                                </td>

                                <td class="text-end">

                                    <div class="sigac-table-actions">

                                        {{-- Consultar --}}

                                        <a href="{{ route('admin.pacientes.show', $usuario) }}"
                                            class="btn btn-sm btn-outline-primary" title="Consultar paciente"
                                            aria-label="Consultar paciente">

                                            <i class="bi bi-eye"></i>

                                        </a>

                                        {{-- Editar --}}

                                        <a href="{{ route('admin.pacientes.edit', $usuario) }}"
                                            class="btn btn-sm btn-outline-warning" title="Editar paciente"
                                            aria-label="Editar paciente">

                                            <i class="bi bi-pencil"></i>

                                        </a>

                                        {{-- Activar o desactivar --}}

                                        <form method="POST" action="{{ route('admin.pacientes.toggleEstado', $usuario) }}"
                                            class="d-inline">

                                            @csrf
                                            @method('PATCH')

                                            <button type="submit" class="btn btn-sm {{ $claseAccion }}"
                                                title="{{ $tituloAccion }}" aria-label="{{ $tituloAccion }}"
                                                data-confirm="{{ $mensajeConfirmacion }}"
                                                onclick="return confirm(this.dataset.confirm)">

                                                <i class="bi {{ $iconoAccion }}"></i>

                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        @empty

                            <tr>

                                <td colspan="9">

                                    <x-sigac.empty-state title="No hay pacientes registrados"
                                        description="Las cuentas registradas aparecerán en este listado." icon="people" />

                                </td>

                            </tr>
                        @endforelse

                    </tbody>

                </table>

            </div>

        </x-sigac.card>

    </div>

@endsection
