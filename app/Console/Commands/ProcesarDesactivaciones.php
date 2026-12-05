<?php

namespace App\Console\Commands;

use App\Services\Profesionales\GestionProfesionalesService;
use App\Services\Sedes\GestionSedesService;
use Illuminate\Console\Command;

class ProcesarDesactivaciones extends Command
{
    protected $signature = 'sigac:procesar-desactivaciones';

    protected $description =
    'Procesa las solicitudes pendientes de desactivación '
        . 'de sedes y profesionales.';

    public function handle(
        GestionSedesService $gestionSedes,
        GestionProfesionalesService $gestionProfesionales
    ): int {
        $sedes = $gestionSedes->procesarPendientes();

        $profesionales = $gestionProfesionales
            ->procesarPendientes();

        $this->info(
            "Sedes desactivadas: {$sedes}"
        );

        $this->info(
            "Profesionales desactivados: {$profesionales}"
        );

        return self::SUCCESS;
    }
}
