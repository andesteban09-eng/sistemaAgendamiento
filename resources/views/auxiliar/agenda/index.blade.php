@extends('layouts.admin')

@section('contenido')

    <div class="sigac-page">

        <x-sigac.page-header title="Gestión de agenda" subtitle="Disponibilidad de los profesionales de la salud."
            eyebrow="SIGAC · GESTIÓN OPERATIVA">

            <x-slot:actions>

                <a href="{{ route('dashboard') }}" class="btn sigac-btn-light">

                    <i class="bi bi-arrow-left"></i>
                    Volver

                </a>

                <a href="{{ route('auxiliar.agenda.create') }}" class="btn sigac-btn-light">

                    <i class="bi bi-plus-lg"></i>
                    Nueva disponibilidad

                </a>

            </x-slot:actions>

        </x-sigac.page-header>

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

        <x-sigac.card title="Buscar disponibilidades" subtitle="Consulta los horarios mediante los siguientes filtros.">

            <form method="GET" action="{{ route('auxiliar.agenda.index') }}">

                <div class="row g-3 align-items-end">

                    <div class="col-12 col-lg-6">

                        <label for="buscar" class="form-label">
                            Buscar
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-search"></i>
                            </span>

                            <input type="search" name="buscar" id="buscar" class="form-control"
                                value="{{ $buscar ?? '' }}" placeholder="Profesional, documento, sede o consultorio"
                                maxlength="100">

                        </div>

                    </div>

                    <div class="col-12 col-md-6 col-lg-3">

                        <label for="fecha" class="form-label">
                            Fecha
                        </label>

                        <input type="date" name="fecha" id="fecha" class="form-control"
                            value="{{ $fecha ?? '' }}">

                    </div>

                    <div class="col-12 col-md-6 col-lg-3">

                        <div class="d-flex gap-2">

                            <button type="submit" class="btn sigac-btn-primary flex-fill">

                                <i class="bi bi-search"></i>
                                Buscar

                            </button>

                            <a href="{{ route('auxiliar.agenda.index') }}" class="btn btn-outline-secondary"
                                title="Limpiar filtros" aria-label="Limpiar filtros">

                                <i class="bi bi-arrow-counterclockwise"></i>

                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </x-sigac.card>

        <x-sigac.alert variant="info" title="Gestión de disponibilidades">

            Los horarios registrados no pueden modificarse.
            Para corregir una disponibilidad, elimínala y registra
            una nueva, siempre que no tenga citas asociadas.

        </x-sigac.alert>

        <x-sigac.card title="Disponibilidades registradas"
            subtitle="Consulta y administra los horarios de los profesionales.">

            <div class="d-flex justify-content-between
                align-items-center flex-wrap gap-2 mb-3">

                <span class="text-muted small">

                    {{ $agendas->total() }}
                    disponibilidad(es) encontrada(s)

                </span>

                @if ($agendas->total() > 0)
                    <span class="text-muted small">

                        Mostrando {{ $agendas->firstItem() }}
                        a {{ $agendas->lastItem() }}

                    </span>
                @endif

            </div>

            <div class="table-responsive">

                <table class="table sigac-table align-middle">

                    <thead>

                        <tr>
                            <th scope="col">Profesional</th>
                            <th scope="col">Sede</th>
                            <th scope="col">Fecha</th>
                            <th scope="col">Hora</th>
                            <th scope="col">Consultorio</th>
                            <th scope="col">Historial</th>
                            <th scope="col" class="text-end">
                                Acciones
                            </th>
                        </tr>

                    </thead>

                    <tbody>

                        @forelse ($agendas as $agenda)
                            @php
                                $tieneCitas = (int) $agenda->cita_count > 0;

                                $horaOriginal = (string) $agenda->horainicio;

                                preg_match('/(\d{2}):(\d{2}):(\d{2})/', $horaOriginal, $partesHora);

                                $horaFormateada = isset($partesHora[1], $partesHora[2])
                                    ? $partesHora[1] . ':' . $partesHora[2]
                                    : $horaOriginal;
                            @endphp

                            <tr>

                                <td>

                                    <div class="sigac-table-entity">

                                        <div class="sigac-icon sigac-icon-info">

                                            <i class="bi bi-person-badge" aria-hidden="true"></i>

                                        </div>

                                        <div>

                                            <strong>
                                                {{ $agenda->profesional?->user?->name }}
                                                {{ $agenda->profesional?->user?->last_name }}
                                            </strong>

                                            <div class="text-muted small">

                                                {{ $agenda->profesional?->numdoc }}

                                            </div>

                                        </div>

                                    </div>

                                </td>

                                <td>

                                    {{ $agenda->sede?->nombre ?? 'Sin sede' }}

                                </td>

                                <td class="text-nowrap">

                                    {{ $agenda->fecha->format('d/m/Y') }}

                                </td>

                                <td class="text-nowrap">

                                    {{ $horaFormateada }}

                                </td>

                                <td>

                                    {{ $agenda->consultorio }}

                                </td>

                                <td>

                                    @if ($tieneCitas)
                                        <x-sigac.status label="Con citas" variant="warning" />
                                    @else
                                        <x-sigac.status label="Sin citas" variant="neutral" />
                                    @endif

                                </td>

                                <td>

                                    <div class="sigac-table-actions">

                                        @if ($tieneCitas)
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled
                                                aria-label="Disponibilidad protegida">

                                                <i class="bi bi-lock"></i>

                                            </button>

                                            <span class="small text-muted">
                                                Protegida
                                            </span>
                                        @else
                                            <form action="{{ route('auxiliar.agenda.destroy', $agenda) }}" method="POST"
                                                class="d-inline"
                                                onsubmit="return confirm('¿Está seguro de eliminar esta disponibilidad? Esta acción no se puede deshacer.');">

                                                @csrf
                                                @method('DELETE')

                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    title="Eliminar disponibilidad" aria-label="Eliminar disponibilidad">

                                                    <i class="bi bi-trash"></i>

                                                </button>

                                            </form>
                                        @endif

                                    </div>

                                </td>

                            </tr>

                        @empty

                            <tr>

                                <td colspan="7">

                                    @if (!empty($buscar) || !empty($fecha))
                                        <x-sigac.empty-state title="No se encontraron disponibilidades"
                                            description="Intenta modificar o limpiar los filtros de búsqueda."
                                            icon="search">

                                            <a href="{{ route('auxiliar.agenda.index') }}" class="btn sigac-btn-primary">

                                                Limpiar filtros

                                            </a>

                                        </x-sigac.empty-state>
                                    @else
                                        <x-sigac.empty-state title="No hay disponibilidades registradas"
                                            description="Los horarios registrados aparecerán en este listado."
                                            icon="calendar-x">

                                            <a href="{{ route('auxiliar.agenda.create') }}"
                                                class="btn sigac-btn-primary">

                                                <i class="bi bi-calendar-plus"></i>
                                                Registrar disponibilidad

                                            </a>

                                        </x-sigac.empty-state>
                                    @endif

                                </td>

                            </tr>
                        @endforelse

                    </tbody>

                </table>

            </div>

            @if ($agendas->hasPages())
                <div class="mt-4">

                    {{ $agendas->links('pagination::bootstrap-5') }}

                </div>
            @endif

        </x-sigac.card>

    </div>

@endsection
