
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');

            $table->unsignedBigInteger('personal_access_token_id');

            $table->text('fcm_token');

            $table->string('token_hash', 64);

            $table->string('plataforma', 20);

            $table->timestamp('ultima_actividad');

            $table->timestamps();

            $table->foreign('user_id', 'disp_user_fk')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign(
                'personal_access_token_id',
                'disp_pat_fk'
            )
                ->references('id')
                ->on('personal_access_tokens')
                ->cascadeOnDelete();

            $table->unique('token_hash', 'disp_hash_uq');

            $table->unique(
                'personal_access_token_id',
                'disp_pat_uq'
            );

            $table->index('user_id', 'disp_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos');
    }
};
