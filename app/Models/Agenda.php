<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;

class Agenda extends Model
{
    protected $table = 'agenda';

    protected $primaryKey = 'idhorariodispo';

    public $timestamps = false;

    protected $fillable = [
        'idprofesionalsalud',
        'idsede',
        'fecha',
        'horainicio',
        'consultorio',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(
            ProfesionalSalud::class,
            'idprofesionalsalud',
            'idprofesionalsalud'
        );
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(
            Sede::class,
            'idsede',
            'idsede'
        );
    }
    public function cita(): HasOne
    {
        return $this->hasOne(
            Cita::class,
            'idhorariodispo',
            'idhorariodispo'
        );
    }
    public function scopeEnSedeActiva(Builder $query): Builder
    {
        return $query->whereHas('sede', function (Builder $query) {
            $query->where(
                'estadosede',
                Sede::ESTADO_ACTIVO
            );
        });
    }
}
