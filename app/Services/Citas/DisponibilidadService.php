<?php

namespace App\Services\Citas;

use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Servicio;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Illuminate\Support\Facades\DB;
use LogicException;

class DisponibilidadService
{
    public function obtenerServicioActivo(
        int $idservicio
    ): ?Servicio {
        return Servicio::query()
            ->where('idservicio', $idservicio)
            ->where('estadoservicio', 'Activo')
            ->whereHas('tipoServicio', function ($query) {
                $query->where(
                    'estadotiposervicio',
                    'Activo'
                );
            })
            ->first();
    }

    public function consultaHorariosHabilitados(
        int $idservicio
    ): Builder {
        return Agenda::query()
            ->enSedeActiva()
            ->whereHas(
                'profesional.perfilesServicio',
                function ($query) use ($idservicio) {
                    $query->where('idservicio', $idservicio)
                        ->where('estadoperfil', 'Activo');
                }
            )
            ->whereHas('profesional', function ($query) {
                $query->where(
                    'estadoprofesionalsalud',
                    'Activo'
                )->whereHas('user', function ($query) {
                    $query->where('estado', 'activo');
                });
            });
    }

    public function aplicarLimiteTemporal(
        Builder $query,
        CarbonInterface $limite,
        bool $inclusivo = false
    ): Builder {
        $segundos =
            ($limite->hour * 3600) +
            ($limite->minute * 60) +
            $limite->second;

        $operador = $inclusivo ? '>=' : '>';

        return $query->where(function ($query) use (
            $limite,
            $segundos,
            $operador
        ) {
            $query->where(
                'fecha',
                '>',
                $limite->toDateString()
            )->orWhere(function ($query) use (
                $limite,
                $segundos,
                $operador
            ) {
                $query->where(
                    'fecha',
                    $limite->toDateString()
                )->whereRaw(
                    "horainicio {$operador} NUMTODSINTERVAL(?, 'SECOND')",
                    [$segundos]
                );
            });
        });
    }

    public function horarioOcupado(
        int $idhorariodispo,
        ?int $idcitaExcluir = null
    ): bool {
        return Cita::query()
            ->where('idhorariodispo', $idhorariodispo)
            ->ocupaHorario()
            ->when(
                $idcitaExcluir !== null,
                fn($query) => $query->where(
                    'idcita',
                    '!=',
                    $idcitaExcluir
                )
            )
            ->exists();
    }

    public function obtenerFechaHora(
        Agenda $agenda
    ): Carbon {
        $hora = (string) $agenda->getRawOriginal(
            'horainicio'
        );

        if (! preg_match(
            '/(\d{2}):(\d{2}):(\d{2})/',
            $hora,
            $partes
        )) {
            throw new RuntimeException(
                'No fue posible determinar la hora del horario seleccionado.'
            );
        }

        return Carbon::create(
            $agenda->fecha->year,
            $agenda->fecha->month,
            $agenda->fecha->day,
            (int) $partes[1],
            (int) $partes[2],
            (int) $partes[3],
            'America/Bogota'
        );
    }

    public function consultarHorarios(
        int $idservicio,
        CarbonInterface $limite,
        bool $inclusivo = false
    ): Collection {
        if (! $this->obtenerServicioActivo($idservicio)) {
            return new Collection();
        }

        $query = $this->consultaHorariosHabilitados(
            $idservicio
        );

        return $this->aplicarLimiteTemporal(
            $query,
            $limite,
            $inclusivo
        )
            ->whereDoesntHave('cita', function ($query) {
                $query->ocupaHorario();
            })
            ->with([
                'profesional.user',
                'sede',
            ])
            ->orderBy('fecha')
            ->orderBy('horainicio')
            ->get();
    }

    public function consultarHorariosReprogramacion(
        Cita $cita
    ): Collection {
        $horarios = $this->consultarHorarios(
            (int) $cita->idservicio,
            now('America/Bogota')->addHours(24),
            true
        );

        $horarioOriginal = Agenda::query()
            ->with([
                'profesional.user',
                'sede',
            ])
            ->find($cita->idhorariodispo);

        if (
            $horarioOriginal &&
            ! $horarios->contains(
                'idhorariodispo',
                $horarioOriginal->idhorariodispo
            )
        ) {
            $horarios->prepend($horarioOriginal);
        }

        return $horarios;
    }
    public function bloquearHorarioDisponible(
        int $idhorariodispo,
        int $idsede,
        int $idservicio,
        CarbonInterface $limite,
        bool $inclusivo = false,
        ?int $idcitaExcluir = null
    ): Agenda {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'El bloqueo de horarios requiere una transacción activa.'
            );
        }

        $query = $this->consultaHorariosHabilitados(
            $idservicio
        )
            ->where('idhorariodispo', $idhorariodispo)
            ->where('idsede', $idsede);

        $agenda = $this->aplicarLimiteTemporal(
            $query,
            $limite,
            $inclusivo
        )
            ->lockForUpdate()
            ->first();

        if (! $agenda) {
            throw new RuntimeException(
                'El horario seleccionado ya no está disponible.'
            );
        }

        if ($this->horarioOcupado(
            (int) $agenda->idhorariodispo,
            $idcitaExcluir
        )) {
            throw new RuntimeException(
                'El horario seleccionado ya no está disponible.'
            );
        }

        return $agenda;
    }
}
