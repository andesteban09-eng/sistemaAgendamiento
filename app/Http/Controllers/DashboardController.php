<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Profesional\ProfesionalDashboardController;
use App\Http\Controllers\Auxiliar\AuxiliarDashboardController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Services\Dashboards\PacienteDashboardService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        PacienteDashboardService $dashboard
    ): View {
        $usuario = Auth::user();

        $rol = strtolower($usuario->rol);

        if ($rol === 'paciente') {
            return view(
                'Paciente.dashboardPaciente',
                $dashboard->consultar($usuario)
            );
        }

        return match ($rol) {
            'profesional' =>
            app(
                ProfesionalDashboardController::class
            )->index(),

            'administrador' =>
            app(
                AdminDashboardController::class
            )->index(),

            'auxiliar' =>
            app(
                AuxiliarDashboardController::class
            )->index(),

            default => abort(
                403,
                'Rol no autorizado.'
            ),
        };
    }
}
