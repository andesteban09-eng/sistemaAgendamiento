<?php
$usuarioMenu = auth()->user();
$esPacienteMenu = $usuarioMenu && $usuarioMenu->rol === 'paciente';

$urlCuentaMenu = $usuarioMenu ? route('dashboard') : route('login');

$urlAgendarMenu = $esPacienteMenu ? route('Paciente.citas.create') : $urlCuentaMenu;
?>

@unless (request()->routeIs('login', 'register'))
    <div class="sigac-public-topbar">
        <div class="container d-flex align-items-center justify-content-between">
            <span>
                <i class="bi bi-heart-pulse me-1" aria-hidden="true"></i>
                Gestión digital en salud
            </span>

            <span class="d-none d-sm-inline">
                Sistema integral de agendamiento
            </span>
        </div>
    </div>
@endunless

<nav class="navbar navbar-expand-lg sticky-top sigac-public-navbar" aria-label="Navegación principal">

    <div class="container">

        <a class="navbar-brand" href="{{ route('inicio') }}" aria-label="SIGAC: ir al inicio">

            <img src="{{ asset('img/logo-SIGAC.png') }}" alt="SIGAC">
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu"
            aria-controls="navMenu" aria-expanded="false" aria-label="Abrir menú de navegación">

            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <div class="collapse navbar-collapse" id="navMenu">

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">

                <li class="nav-item">
                    <a class="nav-link" href="{{ route('inicio') }}">

                        <i class="bi bi-house-door me-1" aria-hidden="true"></i>
                        Inicio
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="{{ route('inicio') }}#servicios">

                        <i class="bi bi-heart-pulse me-1" aria-hidden="true"></i>
                        Servicios
                    </a>
                </li>
                @auth
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('profile') }}">

                            <i class="bi bi-person me-1" aria-hidden="true"></i>
                            Mi perfil
                        </a>
                    </li>
                @endauth

                @unless (request()->routeIs('login'))
                    <li class="nav-item">
                        <a class="btn sigac-public-account" href="{{ $urlCuentaMenu }}">

                            <i class="bi bi-person-circle" aria-hidden="true"></i>

                            {{ $usuarioMenu ? 'Mi panel' : 'Iniciar sesión' }}
                        </a>
                    </li>
                @endunless

            </ul>

        </div>

    </div>

</nav>
