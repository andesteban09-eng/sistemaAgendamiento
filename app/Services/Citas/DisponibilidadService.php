<?php

namespace App\Services\Citas;

use App\Exceptions\AgendamientoException;
use App\Models\Agenda;
use App\Models\Cita;
use App\Models\Servicio;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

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

        $esSqlite = $query->getModel()
            ->getConnection()
            ->getDriverName() === 'sqlite';

        return $query->where(function ($query) use (
            $limite,
            $segundos,
            $operador,
            $esSqlite
        ) {
            if ($esSqlite) {
                $query->whereDate(
                    'fecha',
                    '>',
                    $limite->toDateString()
                );
            } else {
                $query->where(
                    'fecha',
                    '>',
                    $limite->toDateString()
                );
            }

            $query->orWhere(function ($query) use (
                $limite,
                $segundos,
                $operador,
                $esSqlite
            ) {
                if ($esSqlite) {
                    $query->whereDate(
                        'fecha',
                        $limite->toDateString()
                    );

                    $query->whereRaw(
                        "substr(horainicio, -8) {$operador} ?",
                        [$limite->format('H:i:s')]
                    );

                    return;
                }

                $query->where(
                    'fecha',
                    $limite->toDateString()
                );

                $query->whereRaw(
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
                fn ($query) => $query->where(
                    'idcita',
                    '!=',
                    $idcitaExcluir
                )
            )
            ->exists();
    }

    public function pacienteTieneConflictoHorario(
        int $idpaciente,
        CarbonInterface $fechacita,
        ?int $idcitaExcluir = null
    ): bool {
        return Cita::query()
            ->where('idpaciente', $idpaciente)
            ->where(
                'fechacita',
                $fechacita->format('Y-m-d H:i:s')
            )
            ->ocupaHorario()
            ->when(
                $idcitaExcluir !== null,
                fn ($query) => $query->where(
                    'idcita',
                    '!=',
                    $idcitaExcluir
                )
            )
            ->exists();
    }

    public function verificarDisponibilidadPaciente(
        int $idpaciente,
        CarbonInterface $fechacita,
        ?int $idcitaExcluir = null
    ): void {
        if ($this->pacienteTieneConflictoHorario(
            $idpaciente,
            $fechacita,
            $idcitaExcluir
        )) {
            throw new AgendamientoException(
                'El paciente ya tiene una cita programada '
                    .'para la fecha y hora seleccionadas.',
                'PATIENT_SCHEDULE_CONFLICT'
            );
        }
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
        bool $inclusivo = false,
        ?CarbonInterface $hasta = null,
        ?int $idsede = null,
        ?int $idpaciente = null,
        ?int $idcitaExcluir = null
    ): Collection {
        if (! $this->obtenerServicioActivo($idservicio)) {
            return new Collection;
        }

        $query = $this->consultaHorariosHabilitados(
            $idservicio
        );

        $horarios = $this->aplicarLimiteTemporal(
            $query,
            $limite,
            $inclusivo
        )
            ->when(
                $hasta !== null,
                fn ($query) => $query->where(
                    'fecha',
                    '<',
                    $hasta->copy()->addDay()
                        ->startOfDay()
                        ->toDateString()
                )
            )
            ->when(
                $idsede !== null,
                fn ($query) => $query->where(
                    'idsede',
                    $idsede
                )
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
            ->orderBy('idhorariodispo')
            ->get();

        if ($idpaciente === null) {
            return $horarios;
        }

        return $this->excluirConflictosPaciente(
            $horarios,
            $idpaciente,
            $limite,
            $hasta,
            $idcitaExcluir
        );
    }

    public function consultarHorariosReprogramacion(
        Cita $cita
    ): Collection {
        $horarios = $this->consultarHorarios(
            idservicio: (int) $cita->idservicio,
            limite: now('America/Bogota')->addHours(24),
            inclusivo: true,
            idpaciente: (int) $cita->idpaciente,
            idcitaExcluir: (int) $cita->idcita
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
            throw new AgendamientoException(
                'El horario seleccionado ya no está disponible.',
                'SCHEDULE_UNAVAILABLE'
            );
        }

        if ($this->horarioOcupado(
            (int) $agenda->idhorariodispo,
            $idcitaExcluir
        )) {
            throw new AgendamientoException(
                'El horario seleccionado ya no está disponible.',
                'SCHEDULE_UNAVAILABLE'
            );
        }

        return $agenda;
    }

    private function excluirConflictosPaciente(
        Collection $horarios,
        int $idpaciente,
        CarbonInterface $limite,
        ?CarbonInterface $hasta = null,
        ?int $idcitaExcluir = null
    ): Collection {
        if ($horarios->isEmpty()) {
            return $horarios;
        }

        $fechasOcupadas = Cita::query()
            ->where('idpaciente', $idpaciente)
            ->ocupaHorario()
            ->where(
                'fechacita',
                '>=',
                $limite->format('Y-m-d H:i:s')
            )
            ->when(
                $hasta !== null,
                fn ($query) => $query->where(
                    'fechacita',
                    '<',
                    $hasta->copy()->addDay()
                        ->startOfDay()
                        ->format('Y-m-d H:i:s')
                )
            )
            ->when(
                $idcitaExcluir !== null,
                fn ($query) => $query->where(
                    'idcita',
                    '!=',
                    $idcitaExcluir
                )
            )
            ->get(['fechacita'])
            ->mapWithKeys(fn (Cita $cita) => [
                $cita->fechaHoraInicio()
                    ->format('Y-m-d H:i:s') => true,
            ]);

        return $horarios
            ->reject(
                fn (Agenda $agenda) => $fechasOcupadas->has(
                    $this->obtenerFechaHora($agenda)
                        ->format('Y-m-d H:i:s')
                )
            )
            ->values();
    }
}
