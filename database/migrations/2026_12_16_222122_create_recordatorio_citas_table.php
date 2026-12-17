<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recordatorios_cita', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('idcita');

            $table->unsignedInteger('version');

            $table->unsignedInteger('anticipacion');

            $table->timestamp('procesado_en');

            $table->foreign('idcita', 'rec_cita_fk')
                ->references('idcita')
                ->on('cita')
                ->cascadeOnDelete();

            $table->unique(
                ['idcita', 'version', 'anticipacion'],
                'rec_cita_version_ant_uk'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordatorios_cita');
    }
};
