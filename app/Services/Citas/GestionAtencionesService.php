<?php

namespace App\Services\Citas;

use App\Exceptions\AgendamientoException;
use App\Models\Cita;
use App\Models\ProfesionalSalud;
use App\Models\User;
use App\Services\Notificaciones\NotificacionesCitasService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GestionAtencionesService
{
    public function __construct(
        private readonly NotificacionesCitasService $notificaciones,
        private readonly InasistenciaCitasService $inasistencias
    ) {}

    public function puedeRealizar(
        Cita $cita,
        bool $puedeAtender
    ): bool {
        return $puedeAtender
            && $cita->estadocita === Cita::ESTADO_CONFIRMADA;
    }

    public function realizar(
        User $usuario,
        int $idcita
    ): ?Cita {
        $profesional = $usuario->profesional;

        abort_unless(
            $usuario->rol === 'profesional'
                && $usuario->estado === 'activo'
                && $profesional,
            403
        );

        return DB::transaction(function () use (
            $idcita,
            $profesional
        ) {
            // Bloquear el perfil operativo del profesional.

            $profesionalActual = ProfesionalSalud::query()
                ->whereKey($profesional->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $profesionalActual->puedeFinalizarAtenciones(),
                403
            );

            // Consultar exclusivamente una cita asignada
            // al profesional autenticado.

            $citaActual = Cita::query()
                ->where('idcita', $idcita)
                ->whereHas('agenda', function ($query) use (
                    $profesionalActual
                ) {
                    $query->where(
                        'idprofesionalsalud',
                        $profesionalActual->idprofesionalsalud
                    );
                })
                ->lockForUpdate()
                ->firstOrFail();

            // Bloquear y verificar nuevamente la agenda.

            $agenda = $citaActual->agenda()
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (string) $agenda->idprofesionalsalud
                    === (string) $profesionalActual->idprofesionalsalud,
                403
            );

            // Validar la transición de estado.

            if (! $this->puedeRealizar(
                $citaActual,
                $profesionalActual->puedeFinalizarAtenciones()
            )) {
                return null;
            }

            $actualizada = $citaActual->update([
                'estadocita' => Cita::ESTADO_REALIZADA,
            ]);

            if (! $actualizada) {
                return null;
            }

            $this->notificaciones->notificarCambioEstado(
                $citaActual
            );

            return $citaActual;
        }, 3);
    }

    public function confirmar(Cita $cita): bool
    {
        return DB::transaction(function () use ($cita) {
            $citaActual = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $citaActual->estadocita
                !== Cita::ESTADO_PENDIENTE
            ) {
                throw new AgendamientoException(
                    'Solo se puede confirmar la llegada de una cita pendiente.',
                    'INVALID_APPOINTMENT_STATE'
                );
            }

            if ($this->inasistencias->registrarBloqueada(
                $citaActual
            )) {
                return false;
            }

            if (! $citaActual->update([
                'estadocita' => Cita::ESTADO_CONFIRMADA,
            ])) {
                throw new RuntimeException(
                    'No fue posible confirmar la llegada del paciente.'
                );
            }

            $this->notificaciones->notificarCambioEstado(
                $citaActual
            );

            return true;
        }, 3);
    }
}
