<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cita extends Model
{
    public const ESTADO_PENDIENTE = 'Pendiente';

    public const ESTADO_CONFIRMADA = 'Confirmada';

    public const ESTADO_REALIZADA = 'Realizada';

    public const ESTADO_CANCELADA = 'Cancelada';

    public const ESTADO_NO_ASISTIO = 'NoAsistio';

    protected $table = 'cita';

    protected $primaryKey = 'idcita';

    public $timestamps = false;

    protected $fillable = [
        'idpaciente',
        'idtiposervicio',
        'idhorariodispo',
        'idservicio',
        'fechacita',
        'detalle',
        'estadocita',
        'numreprogramaciones',
    ];

    protected $casts = [
        'fechacita' => 'datetime',
        'numreprogramaciones' => 'integer',
    ];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(
            Paciente::class,
            'idpaciente',
            'idpaciente'
        );
    }

    public function agenda(): BelongsTo
    {
        return $this->belongsTo(
            Agenda::class,
            'idhorariodispo',
            'idhorariodispo'
        );
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(
            Servicio::class,
            'idservicio',
            'idservicio'
        );
    }

    public function tipoServicio(): BelongsTo
    {
        return $this->belongsTo(
            TipoServicio::class,
            'idtiposervicio',
            'idtiposervicio'
        );
    }

    public function fechaHoraInicio(): Carbon
    {
        return Carbon::parse(
            $this->getRawOriginal('fechacita'),
            'America/Bogota'
        );
    }

    public function scopeOcupaHorario(Builder $query): Builder
    {
        return $query->where(
            'estadocita',
            '!=',
            self::ESTADO_CANCELADA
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
