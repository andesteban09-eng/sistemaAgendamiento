@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/inicio.css') }}">
@endpush

@section('contenido')
    <?php
    $usuario = auth()->user();
    $esPaciente = $usuario && $usuario->rol === 'paciente';
    $panel = $usuario ? route('dashboard') : route('login');
    $agendar = $esPaciente ? route('Paciente.citas.create') : $panel;
    $misCitas = $esPaciente ? route('Paciente.citas.index') : $panel;
    $perfil = $usuario ? route('profile') : route('login');
    ?>
    <main class="sigac-inicio">
        @include('partials.inicio.hero')
        @include('partials.inicio.accesos')
        @include('partials.inicio.servicios')
    </main>
@endsection
