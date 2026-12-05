@extends('layouts.admin')

@section('contenido')

    @php
        $activo = $usuario->estado === 'activo';

        $verificado = $usuario->hasVerifiedEmail();

        $perfilCompleto = $profesional !== null;

        $estadoCuenta = ucfirst($usuario->estado);

        $varianteCuenta = $activo ? 'success' : 'neutral';

        $estadoOperativo = $profesional?->estadoprofesionalsalud ?? 'Sin registrar';

        $varianteOperativa = match ($estadoOperativo) {
            'Activo' => 'success',
            'Pendiente' => 'warning',
            'Inactivo' => 'neutral',
            default => 'warning',
        };

        $etiquetaVerificacion = $verificado ? 'Verificado' : 'Sin verificar';

        $varianteVerificacion = $verificado ? 'success' : 'warning';

        $etiquetaPerfil = $perfilCompleto ? 'Completo' : 'Incompleto';

        $variantePerfil = $perfilCompleto ? 'success' : 'warning';

        $perfilesActivos = $profesional ? $profesional->perfilesServicio->where('estadoperfil', 'Activo') : collect();

        $cantidadServicios = $perfilesActivos->count();
    @endphp

    <div class="sigac-page">

        <x-sigac.page-header title="Información del profesional"
            subtitle="Consulta los datos personales, estados y servicios asignados."
            eyebrow="SIGAC · GESTIÓN DE PROFESIONALES">

            <x-slot:actions>

                <a href="{{ route('admin.profesionales.index') }}" class="btn sigac-btn-light">

                    <i class="bi bi-arrow-left"></i>
                    Volver

                </a>

                <a href="{{ route('admin.profesionales.edit', $usuario) }}" class="btn sigac-btn-light">

                    <i class="bi bi-pencil"></i>
                    Editar profesional

                </a>

            </x-slot:actions>

        </x-sigac.page-header>

        @unless ($perfilCompleto)
            <x-sigac.alert variant="warning" title="Perfil profesional incompleto">

                Esta cuenta todavía no tiene un perfil profesional
                asociado. Puedes completar su información desde
                la opción Editar profesional.

            </x-sigac.alert>
        @endunless

        {{-- Identificación --}}

        <x-sigac.card>

            <div class="sigac-identity">

                <div class="sigac-icon sigac-icon-info">

                    <i class="bi bi-person-badge" aria-hidden="true"></i>

                </div>

                <div class="sigac-identity-content">

                    <h2>

                        {{ $usuario->name }}
                        {{ $usuario->last_name }}

                    </h2>

                    <p class="sigac-description mb-0">

                        @if ($perfilCompleto)
                            Profesional #{{ $profesional->idprofesionalsalud }}
                        @else
                            Usuario #{{ $usuario->id }}
                            · Sin perfil profesional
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

                        {{ $profesional?->tipodoc ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>Número de documento</dt>

                    <dd>

                        {{ $profesional?->numdoc ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>Teléfono</dt>

                    <dd>

                        {{ $profesional?->telefono ?? 'No registrado' }}

                    </dd>

                </div>

                <div>

                    <dt>ID usuario</dt>

                    <dd>{{ $usuario->id }}</dd>

                </div>

            </dl>

        </x-sigac.card>

        {{-- Estado y seguridad --}}

        <x-sigac.card title="Estado y seguridad"
            subtitle="El acceso a SIGAC y la habilitación profesional se administran independientemente.">

            <dl class="sigac-details">

                <div>

                    <dt>Estado de la cuenta</dt>

                    <dd>

                        <x-sigac.status :label="$estadoCuenta" :variant="$varianteCuenta" />

                    </dd>

                </div>

                <div>

                    <dt>Estado operativo</dt>

                    <dd>

                        <x-sigac.status :label="$estadoOperativo" :variant="$varianteOperativa" />

                    </dd>

                </div>

                <div>

                    <dt>Verificación del correo</dt>

                    <dd>

                        <x-sigac.status :label="$etiquetaVerificacion" :variant="$varianteVerificacion" />

                    </dd>

                </div>

                <div>

                    <dt>Registro del perfil</dt>

                    <dd>

                        <x-sigac.status :label="$etiquetaPerfil" :variant="$variantePerfil" />

                    </dd>

                </div>

                <div>

                    <dt>Fecha de verificación</dt>

                    <dd>

                        {{ $usuario->email_verified_at?->format('d/m/Y H:i') ?? 'Pendiente de verificación' }}

                    </dd>

                </div>

            </dl>

            @unless ($activo)
                <x-sigac.alert variant="warning" title="Cuenta desactivada">

                    El profesional no puede acceder al sistema.
                    La desactivación de la cuenta no modifica
                    automáticamente su estado operativo ni sus citas.

                </x-sigac.alert>
            @endunless

            @if ($estadoOperativo === 'Pendiente')
                <x-sigac.alert variant="warning" title="Desactivación operativa pendiente">

                    Existen citas que impiden finalizar la
                    desactivación profesional.

                    No se permiten nuevas reservas ni disponibilidades.
                    Si conserva el acceso a su cuenta, el profesional
                    podrá finalizar las citas confirmadas.

                </x-sigac.alert>
            @elseif ($estadoOperativo === 'Inactivo')
                <x-sigac.alert variant="info" title="Profesional no habilitado">

                    El profesional no está habilitado para prestar
                    servicios ni recibir nuevas agendas o reservas.

                    Su información, servicios asignados e historial
                    permanecen registrados.

                </x-sigac.alert>
            @endif

        </x-sigac.card>

        {{-- Indicadores profesionales --}}

        <section class="sigac-metrics">

            <x-sigac.metric-card label="Asignaciones de servicio activas" :value="$cantidadServicios" icon="clipboard2-check"
                color="success" />

        </section>

        {{-- Servicios asignados --}}

        <x-sigac.card title="Servicios asignados"
            subtitle="Asignaciones conservadas independientemente del estado operativo del profesional.">

            @forelse ($perfilesActivos->groupBy('tipoServicio.nombre') as $nombreTipo => $perfiles)
                <div class="mb-4">

                    <h3 class="fs-6 fw-semibold border-bottom pb-2 mb-3">

                        {{ $nombreTipo ?: 'Tipo de servicio no registrado' }}

                    </h3>

                    <div class="row g-3">

                        @foreach ($perfiles as $perfil)
                            @php
                                $servicio = $perfil->servicio;

                                $servicioHabilitado =
                                    $servicio?->estadoservicio === 'Activo' &&
                                    $servicio?->tipoServicio?->estadotiposervicio === 'Activo';

                                $etiquetaServicio = $servicioHabilitado ? 'Servicio activo' : 'Servicio no disponible';

                                $varianteServicio = $servicioHabilitado ? 'success' : 'warning';
                            @endphp

                            <div class="col-12 col-md-6 col-lg-4">

                                <div class="sigac-resource h-100">

                                    <div class="sigac-icon sigac-icon-info">

                                        <i class="bi bi-clipboard-check" aria-hidden="true"></i>

                                    </div>

                                    <div>

                                        <div class="fw-semibold">

                                            {{ $servicio?->nombre ?? 'Servicio no registrado' }}

                                        </div>

                                        @if ($servicio?->precio !== null)
                                            <div>

                                                ${{ number_format($servicio->precio, 0, ',', '.') }}

                                            </div>
                                        @endif

                                        <div class="mt-2">

                                            <x-sigac.status :label="$etiquetaServicio" :variant="$varianteServicio" />

                                        </div>

                                    </div>

                                </div>

                            </div>
                        @endforeach

                    </div>

                </div>

            @empty

                <x-sigac.empty-state title="No hay servicios asignados"
                    description="Este profesional no tiene asignaciones de servicio activas." icon="clipboard-x" />
            @endforelse

        </x-sigac.card>

    </div>

@endsection
