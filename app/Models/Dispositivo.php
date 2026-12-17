<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class Dispositivo extends Model
{
    protected $table = 'dispositivos';

    protected $fillable = [
        'user_id',
        'personal_access_token_id',
        'fcm_token',
        'token_hash',
        'plataforma',
        'ultima_actividad',
    ];

    protected $hidden = [
        'fcm_token',
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'fcm_token' => 'encrypted',
            'ultima_actividad' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(
            PersonalAccessToken::class,
            'personal_access_token_id'
        );
    }

    public function scopeVigentes(Builder $query): Builder
    {
        $expiracion = config('sanctum.expiration');

        return $query
            ->whereHas('user', function (Builder $query) {
                $query->where('estado', 'activo')
                    ->whereNotNull('email_verified_at')
                    ->whereIn('rol', ['paciente', 'profesional']);
            })
            ->whereHas('accessToken', function (Builder $query) use ($expiracion) {
                $query
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereColumn(
                        'personal_access_tokens.tokenable_id',
                        'dispositivos.user_id'
                    )
                    ->where(function (Builder $query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    });

                if ($expiracion) {
                    $query->where(
                        'created_at',
                        '>',
                        now()->subMinutes((int) $expiracion)
                    );
                }
            });
    }
}
