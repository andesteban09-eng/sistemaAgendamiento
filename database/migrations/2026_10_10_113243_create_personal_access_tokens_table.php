<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();

            $table->morphs('tokenable', 'pat_tokenable_idx');

            $table->text('name');

            $table->string('token', 64)
                ->unique('pat_token_uq');

            $table->text('abilities')->nullable();

            $table->timestamp('last_used_at')->nullable();

            $table->timestamp('expires_at')
                ->nullable()
                ->index('pat_expires_idx');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
