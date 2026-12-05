@extends('layouts.admin')

@section('contenido')

    <div class="sigac-page">

        <x-sigac.page-header title="Gestión de profesionales"
            subtitle="Administra las cuentas y la habilitación operativa de los profesionales."
            eyebrow="SIGAC · ADMINISTRACIÓN">

            <x-slot:actions>

                <a href="{{ route('admin.profesionales.create') }}" class="btn sigac-btn-light">

                    <i class="bi bi-person-plus"></i>
                    Nuevo profesional

                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        @foreach (['success', 'warning', 'error'] as $tipo)
            @if (session($tipo))
                <x-sigac.alert :variant="$tipo === 'error' ? 'danger' : $tipo" class="alert alert-dismissible fade show pe-5">

                    {{ session($tipo) }}

                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar">
                    </button>

                </x-sigac.alert>
            @endif
        @endforeach

        @if ($errors->any())
            <x-sigac.alert variant="danger" title="No fue posible completar la operación">

                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach

            </x-sigac.alert>
        @endif

        <x-sigac.card title="Profesionales registrados"
            subtitle="Consulta la información personal, la cuenta y el estado operativo.">

            <div class="table-responsive">

                <table class="table sigac-table align-middle">

                    <thead>
                        <tr>
                            <th>ID usuario</th>
                            <th>Profesional</th>
                            <th>Documento</th>
                            <th>Teléfono</th>
                            <th>Cuenta</th>
                            <th>Verificación</th>
                            <th>Perfil</th>
                            <th>Estado operativo</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse ($profesionales as $usuario)
                            @php
                                $profesional = $usuario->profesional;

                                $activo = $usuario->estado === 'activo';

                                $verificado = $usuario->hasVerifiedEmail();

                                $estadoOperativo = $profesional?->estadoprofesionalsalud;

                                $varianteOperativa = match ($estadoOperativo) {
                                    'Activo' => 'success',
                                    'Pendiente' => 'warning',
                                    default => 'neutral',
                                };

                                $operativoActivo = $estadoOperativo === 'Activo';

                                $accionOperativa = $operativoActivo ? 'desactivar' : 'activar';

                                $tituloOperativo = match ($estadoOperativo) {
                                    'Activo' => 'Solicitar desactivación profesional',
                                    'Pendiente' => 'Retirar solicitud de desactivación',
                                    default => 'Habilitar profesional',
                                };

                                $confirmacionOperativa = match ($estadoOperativo) {
                                    'Activo'
                                        => '¿Desea solicitar la desactivación? El sistema evaluará las citas existentes.',
                                    'Pendiente' => '¿Desea retirar la solicitud de desactivación?',
                                    default => '¿Desea habilitar nuevamente al profesional?',
                                };
                            @endphp

                            <tr>

                                <td>{{ $usuario->id }}</td>

                                <td>
                                    <div class="sigac-table-entity">

                                        <div class="sigac-icon sigac-icon-info">
                                            <i class="bi bi-person-badge"></i>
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
                                        {{ $profesional?->tipodoc ?? 'Sin registrar' }}
                                    </div>

                                    <strong>
                                        {{ $profesional?->numdoc ?? '—' }}
                                    </strong>

                                </td>

                                <td>
                                    {{ $profesional?->telefono ?? '—' }}
                                </td>

                                <td>
                                    <x-sigac.status :label="$activo ? 'Activo' : 'Inactivo'" :variant="$activo ? 'success' : 'neutral'" />
                                </td>

                                <td>
                                    <x-sigac.status :label="$verificado ? 'Verificado' : 'Sin verificar'" :variant="$verificado ? 'success' : 'warning'" />
                                </td>

                                <td>
                                    <x-sigac.status :label="$profesional ? 'Completo' : 'Incompleto'" :variant="$profesional ? 'success' : 'warning'" />
                                </td>

                                <td>
                                    <x-sigac.status :label="$estadoOperativo ?? 'Sin registrar'" :variant="$varianteOperativa" />
                                </td>

                                <td class="text-end">

                                    <div class="sigac-table-actions">

                                        <a href="{{ route('admin.profesionales.show', $usuario) }}"
                                            class="btn btn-sm btn-outline-primary" title="Consultar profesional"
                                            aria-label="Consultar profesional">

                                            <i class="bi bi-eye"></i>

                                        </a>

                                        <a href="{{ route('admin.profesionales.edit', $usuario) }}"
                                            class="btn btn-sm btn-outline-warning" title="Editar profesional"
                                            aria-label="Editar profesional">

                                            <i class="bi bi-pencil"></i>

                                        </a>

                                        {{-- Estado de la cuenta --}}

                                        <form method="POST"
                                            action="{{ route('admin.profesionales.toggleEstado', $usuario) }}"
                                            class="d-inline">

                                            @csrf
                                            @method('PATCH')

                                            <button type="submit"
                                                class="btn btn-sm {{ $activo ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                                title="{{ $activo ? 'Desactivar cuenta' : 'Activar cuenta' }}"
                                                aria-label="{{ $activo ? 'Desactivar cuenta' : 'Activar cuenta' }}"
                                                onclick="return confirm('¿Desea cambiar el estado de esta cuenta?')">

                                                <i class="bi {{ $activo ? 'bi-person-x' : 'bi-person-check' }}"></i>

                                            </button>

                                        </form>

                                        {{-- Estado operativo --}}

                                        @if ($profesional)
                                            <form method="POST"
                                                action="{{ route('admin.profesionales.toggleEstadoOperativo', $usuario) }}"
                                                class="d-inline" onsubmit="return confirm(this.dataset.confirmacion)"
                                                data-confirmacion="{{ $confirmacionOperativa }}">

                                                @csrf
                                                @method('PATCH')

                                                <input type="hidden" name="accion" value="{{ $accionOperativa }}">

                                                <button type="submit"
                                                    class="btn btn-sm {{ $operativoActivo ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                                    title="{{ $tituloOperativo }}" aria-label="{{ $tituloOperativo }}">

                                                    <i
                                                        class="bi {{ $operativoActivo ? 'bi-calendar-x' : 'bi-calendar-check' }}"></i>

                                                </button>

                                            </form>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                title="Primero debe completar el perfil profesional"
                                                aria-label="Perfil profesional sin registrar" disabled>

                                                <i class="bi bi-calendar-x"></i>

                                            </button>
                                        @endif

                                    </div>

                                </td>

                            </tr>

                        @empty

                            <tr>

                                <td colspan="9">

                                    <x-sigac.empty-state title="No hay profesionales registrados"
                                        description="Las cuentas registradas aparecerán en este listado."
                                        icon="person-badge" />

                                </td>

                            </tr>
                        @endforelse

                    </tbody>

                </table>

            </div>

        </x-sigac.card>

    </div>

@endsection
