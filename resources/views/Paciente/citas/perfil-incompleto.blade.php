@extends('layouts.dashboard')

@section('contenido')
    <div class="sigac-page sigac-paciente">

        <x-sigac.page-header title="Agendar una cita"
            subtitle="Completa tu información para acceder a los servicios disponibles."
            eyebrow="SIGAC · PORTAL DE PACIENTES" />

        <div class="row justify-content-center">

            <div class="col-12 col-lg-9 col-xl-7">

                <x-sigac.card>

                    <x-sigac.empty-state title="Completa tu perfil para agendar"
                        description="Antes de agendar tu primera cita, necesitamos que completes tu información personal como paciente."
                        icon="person-vcard" />

                    <div class="border rounded-3 p-3 mb-3">

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 py-2">

                            <span>
                                <i class="bi bi-person-check me-2"></i>
                                Cuenta registrada
                            </span>

                            <x-sigac.status label="Completado" variant="success" />

                        </div>

                        <hr class="my-2">

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 py-2">

                            <span>
                                <i class="bi bi-envelope-check me-2"></i>
                                Correo electrónico verificado
                            </span>

                            <x-sigac.status label="Completado" variant="success" />

                        </div>

                        <hr class="my-2">

                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 py-2">

                            <span>
                                <i class="bi bi-person-vcard me-2"></i>
                                Información del paciente
                            </span>

                            <x-sigac.status label="Pendiente" variant="warning" />

                        </div>

                    </div>

                    <x-sigac.alert variant="info" title="¿Qué información necesitas completar?">

                        Registra tu tipo y número de documento,
                        teléfono, dirección y ciudad desde la
                        sección de perfil.

                        Una vez guardes esta información,
                        podrás consultar los horarios disponibles
                        y agendar tus citas.

                    </x-sigac.alert>

                    <div class="d-flex flex-column flex-sm-row justify-content-center gap-2 mt-3">

                        <a href="{{ route('profile') }}" class="btn sigac-btn-primary">
                            <i class="bi bi-person-fill-gear me-1"></i>
                            Completar mi perfil
                        </a>

                        <a href="{{ route('dashboard') }}" class="btn sigac-btn-light">
                            <i class="bi bi-arrow-left me-1"></i>
                            Volver al inicio
                        </a>

                    </div>

                </x-sigac.card>

            </div>

        </div>

    </div>
@endsection
