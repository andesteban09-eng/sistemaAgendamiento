<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfesionalSalud extends Model
{
    public const ESTADO_ACTIVO = 'Activo';

    public const ESTADO_PENDIENTE = 'Pendiente';

    public const ESTADO_INACTIVO = 'Inactivo';

    protected $table = 'profesionalsalud';

    protected $primaryKey = 'idprofesionalsalud';

    public $timestamps = false;

    protected $fillable = [
        'tipodoc',
        'numdoc',
        'telefono',
        'estadoprofesionalsalud',
        'idusuario',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'idusuario',
            'id'
        );
    }

    public function perfilesServicio(): HasMany
    {
        return $this->hasMany(
            PerfilServicio::class,
            'idprofesionalsalud',
            'idprofesionalsalud'
        );
    }

    public function agendas(): HasMany
    {
        return $this->hasMany(
            Agenda::class,
            'idprofesionalsalud',
            'idprofesionalsalud'
        );
    }

    public function estaHabilitado(): bool
    {
        return $this->estadoprofesionalsalud
            === self::ESTADO_ACTIVO;
    }

    public function puedeFinalizarAtenciones(): bool
    {
        return in_array(
            $this->estadoprofesionalsalud,
            [
                self::ESTADO_ACTIVO,
                self::ESTADO_PENDIENTE,
            ],
            true
        );
    }
}
