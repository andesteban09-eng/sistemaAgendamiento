@extends('layouts.admin')

@section('contenido')

    <div class="sigac-page">

        <x-sigac.page-header title="Gestión de auxiliares"
            subtitle="Consulta y administra las cuentas de los auxiliares registrados." eyebrow="SIGAC · ADMINISTRACIÓN">

            <x-slot:actions>

                <a href="{{ route('admin.auxiliares.create') }}" class="btn sigac-btn-light">

                    <i class="bi bi-person-plus"></i>
                    Nuevo auxiliar
                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        {{-- Mensajes --}}

        @if (session('success'))
            <x-sigac.alert variant="success">
                {{ session('success') }}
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

        {{-- Indicadores --}}

        <section class="sigac-metrics">

            <x-sigac.metric-card label="Auxiliares registrados" :value="$auxiliares->count()" icon="people" color="navy" />

            <x-sigac.metric-card label="Cuentas activas" :value="$auxiliares->where('estado', 'activo')->count()" icon="person-check" color="success" />

            <x-sigac.metric-card label="Cuentas inactivas" :value="$auxiliares->where('estado', 'inactivo')->count()" icon="person-x" color="neutral" />

        </section>

        {{-- Listado --}}

        <x-sigac.card title="Auxiliares registrados"
            subtitle="Información personal, estado de cuenta y verificación del correo.">

            <div class="table-responsive">

                <table class="table sigac-table align-middle">

                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Auxiliar</th>
                            <th scope="col">Correo electrónico</th>
                            <th scope="col">Cuenta</th>
                            <th scope="col">Verificación</th>
                            <th scope="col" class="text-end">
                                Acciones
                            </th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse ($auxiliares as $auxiliar)
                            @php
                                $activo = $auxiliar->estado === 'activo';

                                $verificado = $auxiliar->hasVerifiedEmail();
                            @endphp

                            <tr>

                                <td>{{ $auxiliar->id }}</td>

                                <td>
                                    <div class="sigac-table-entity">

                                        <div class="sigac-icon sigac-icon-info">
                                            <i class="bi bi-person"></i>
                                        </div>

                                        <div>
                                            <div class="fw-semibold">
                                                {{ $auxiliar->name }}
                                                {{ $auxiliar->last_name }}
                                            </div>

                                            <small class="text-muted">
                                                Auxiliar
                                            </small>
                                        </div>

                                    </div>
                                </td>

                                <td>{{ $auxiliar->email }}</td>

                                <td>
                                    <x-sigac.status :label="$activo ? 'Activo' : 'Inactivo'" :variant="$activo ? 'success' : 'neutral'" />
                                </td>

                                <td>
                                    <x-sigac.status :label="$verificado ? 'Verificado' : 'Pendiente'" :variant="$verificado ? 'success' : 'warning'" />
                                </td>

                                <td>

                                    <div
                                        class="d-flex justify-content-end
                                        align-items-center gap-2 flex-wrap">

                                        {{-- Consultar --}}

                                        <a href="{{ route('admin.auxiliares.show', $auxiliar) }}"
                                            class="btn btn-sm btn-outline-primary" title="Consultar auxiliar"
                                            aria-label="Consultar auxiliar">

                                            <i class="bi bi-eye"></i>
                                        </a>

                                        {{-- Editar --}}

                                        <a href="{{ route('admin.auxiliares.edit', $auxiliar) }}"
                                            class="btn btn-sm btn-outline-warning" title="Editar auxiliar"
                                            aria-label="Editar auxiliar">

                                            <i class="bi bi-pencil"></i>
                                        </a>

                                        {{-- Activar o desactivar --}}

                                        <form method="POST"
                                            action="{{ route('admin.auxiliares.toggleEstado', $auxiliar) }}"
                                            class="m-0"
                                            onsubmit="return confirm(
                                                '{{ $activo
                                                    ? '¿Desactivar esta cuenta? Se cerrarán sus sesiones y se revocarán sus credenciales de acceso.'
                                                    : '¿Reactivar esta cuenta? El auxiliar deberá autenticarse nuevamente.' }}'
                                            );">

                                            @csrf
                                            @method('PATCH')

                                            <button type="submit"
                                                class="btn btn-sm {{ $activo ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                                title="{{ $activo ? 'Desactivar cuenta' : 'Reactivar cuenta' }}"
                                                aria-label="{{ $activo ? 'Desactivar cuenta' : 'Reactivar cuenta' }}">

                                                <i
                                                    class="bi {{ $activo ? 'bi-person-x' : 'bi-person-check' }}">
                                                </i>

                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        @empty

                            <tr>
                                <td colspan="6" class="text-center py-5">

                                    <div class="text-muted">

                                        <i class="bi bi-people fs-2"></i>

                                        <p class="mt-3 mb-0">
                                            No hay auxiliares registrados.
                                        </p>

                                    </div>

                                </td>
                            </tr>
                        @endforelse

                    </tbody>

                </table>

            </div>

        </x-sigac.card>

        <x-sigac.alert variant="info">

            Las cuentas inactivas se conservan para mantener
            la información histórica de los auxiliares.
            Pueden reactivarse posteriormente mediante las
            acciones administrativas.

        </x-sigac.alert>

    </div>

@endsection
