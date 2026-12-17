<?php

namespace App\Console\Commands;

use App\Services\Citas\RecordatoriosCitasService;
use Illuminate\Console\Command;

class ProcesarRecordatorios extends Command
{
    protected $signature = 'sigac:citas-recordatorios';

    protected $description =
        'Procesa los recordatorios de próximas citas';

    public function handle(
        RecordatoriosCitasService $recordatorios
    ): int {
        $total = $recordatorios->procesarProximas();

        $this->info(
            "Recordatorios procesados: {$total}"
        );

        return self::SUCCESS;
    }
}
