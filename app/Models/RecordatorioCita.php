<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecordatorioCita extends Model
{
    protected $table = 'recordatorios_cita';

    public $timestamps = false;

    protected $fillable = [
        'idcita',
        'version',
        'anticipacion',
        'procesado_en',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'anticipacion' => 'integer',
            'procesado_en' => 'datetime',
        ];
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(
            Cita::class,
            'idcita',
            'idcita'
        );
    }

    public function recordatorios(): HasMany
    {
        return $this->hasMany(
            RecordatorioCita::class,
            'idcita',
            'idcita'
        );
    }
}
