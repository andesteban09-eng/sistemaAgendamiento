<?php

namespace App\Console\Commands;

use App\Services\Citas\InasistenciaCitasService;
use Illuminate\Console\Command;

class ProcesarInasistencias extends Command
{
    protected $signature = 'sigac:citas-inasistencias';

    protected $description =
    'Registra las inasistencias de citas pendientes vencidas';

    public function handle(
        InasistenciaCitasService $inasistencias
    ): int {
        $total = $inasistencias->procesarVencidas();

        $this->info(
            "Inasistencias registradas: {$total}"
        );

        return self::SUCCESS;
    }
}
