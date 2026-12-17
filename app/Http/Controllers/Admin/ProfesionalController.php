<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PerfilServicio;
use App\Models\ProfesionalSalud;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Rules\UserDataRules;
use App\Services\Profesionales\GestionProfesionalesService;
use App\Services\Profile\ProfileService;
use App\Services\Security\AccountSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfesionalController extends Controller
{
    public function index()
    {
        $profesionales = User::query()
            ->where('rol', 'profesional')
            ->with('profesional')
            ->orderBy('id', 'desc')
            ->get();

        return view(
            'admin.profesionales.index',
            compact('profesionales')
        );
    }

    public function create()
    {
        $servicios = $this->serviciosDisponibles();

        return view(
            'admin.profesionales.create',
            compact('servicios')
        );
    }

    public function store(
        Request $request,
        AccountSecurityService $accounts,
        ProfileService $profiles
    ) {
        $datos = $this->validarDatos($request);

        DB::transaction(function () use (
            $datos,
            $accounts,
            $profiles
        ) {
            $usuario = $accounts->createAccount(
                $datos,
                'profesional'
            );

            $profesional = $profiles->saveProfessionalProfile(
                $usuario,
                null,
                $datos
            );

            $this->sincronizarServicios(
                $profesional,
                $datos['servicios'] ?? []
            );
        }, 3);

        return redirect()
            ->route('admin.profesionales.index')
            ->with(
                'success',
                'Profesional registrado correctamente.'
            );
    }

    public function show(User $profesional)
    {
        abort_unless($profesional->rol === 'profesional', 404);

        $usuario = $profesional;
        $profesional = $usuario->profesional;

        $profesional?->load([
            'perfilesServicio.servicio.tipoServicio',
            'perfilesServicio.tipoServicio',
        ]);

        return view(
            'admin.profesionales.show',
            compact('usuario', 'profesional')
        );
    }

    public function edit(User $profesional)
    {
        abort_unless($profesional->rol === 'profesional', 404);

        $usuario = $profesional;
        $profesional = $usuario->profesional;

        $servicios = $this->serviciosDisponibles();

        $serviciosAsignados = $profesional
            ? $profesional->perfilesServicio()
                ->where('estadoperfil', 'Activo')
                ->pluck('idservicio')
                ->toArray()
            : [];

        return view(
            'admin.profesionales.edit',
            compact(
                'usuario',
                'profesional',
                'servicios',
                'serviciosAsignados'
            )
        );
    }

    public function update(
        Request $request,
        User $profesional,
        AccountSecurityService $accounts,
        ProfileService $profiles
    ) {
        abort_unless(
            $profesional->rol === 'profesional',
            404
        );

        $datos = $this->validarDatos(
            $request,
            $profesional
        );

        DB::transaction(function () use (
            $datos,
            $profesional,
            $accounts,
            $profiles
        ) {
            $perfil = ProfesionalSalud::query()
                ->where('idusuario', $profesional->id)
                ->lockForUpdate()
                ->first();

            $usuario = User::query()
                ->whereKey($profesional->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $usuario->rol === 'profesional',
                404
            );

            $perfil ??= $usuario->profesional()->first();

            $accounts->updateAccount(
                $usuario,
                $datos
            );

            $perfil = $profiles->saveProfessionalProfile(
                $usuario,
                $perfil,
                $datos
            );

            $this->sincronizarServicios(
                $perfil,
                $datos['servicios'] ?? []
            );
        }, 3);

        return redirect()
            ->route('admin.profesionales.index')
            ->with(
                'success',
                'Profesional actualizado correctamente.'
            );
    }

    public function destroy(
        User $profesional,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($profesional->rol === 'profesional', 404);

        // Desactivación lógica de la cuenta.
        // No modifica el estado operativo ni elimina registros.

        $accountSecurity->deactivate($profesional);

        return redirect()
            ->route('admin.profesionales.index')
            ->with(
                'success',
                'Cuenta del profesional desactivada correctamente.'
            );
    }

    public function toggleEstado(
        User $profesional,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($profesional->rol === 'profesional', 404);

        $estado = $accountSecurity->toggle($profesional);

        $mensaje = $estado === 'activo'
            ? 'Cuenta del profesional activada correctamente.'
            : 'Cuenta del profesional desactivada correctamente.';

        return redirect()
            ->route('admin.profesionales.index')
            ->with('success', $mensaje);
    }

    public function toggleEstadoOperativo(
        Request $request,
        User $profesional,
        GestionProfesionalesService $gestionProfesionales
    ) {
        abort_unless($profesional->rol === 'profesional', 404);

        $datos = $request->validate([
            'accion' => [
                'required',
                Rule::in(['activar', 'desactivar']),
            ],
        ]);

        $perfil = $profesional->profesional;

        if (! $perfil) {
            return redirect()
                ->route('admin.profesionales.index')
                ->withErrors([
                    'profesional' => 'El usuario no tiene un perfil profesional registrado.',
                ]);
        }

        if ($datos['accion'] === 'activar') {
            $gestionProfesionales->activar($perfil);

            return redirect()
                ->route('admin.profesionales.index')
                ->with(
                    'success',
                    'Perfil profesional habilitado correctamente.'
                );
        }

        $estado = $gestionProfesionales
            ->solicitarDesactivacion($perfil);

        if ($estado === ProfesionalSalud::ESTADO_PENDIENTE) {
            return redirect()
                ->route('admin.profesionales.index')
                ->with(
                    'warning',
                    'El profesional tiene citas que impiden su '
                        .'desactivación. El cierre se realizará '
                        .'cuando estas sean resueltas.'
                );
        }

        return redirect()
            ->route('admin.profesionales.index')
            ->with(
                'success',
                'Perfil profesional desactivado correctamente.'
            );
    }

    private function serviciosDisponibles()
    {
        return Servicio::query()
            ->where('estadoservicio', 'Activo')
            ->whereHas('tipoServicio', function ($query) {
                $query->where(
                    'estadotiposervicio',
                    'Activo'
                );
            })
            ->with('tipoServicio')
            ->orderBy('nombre')
            ->get();
    }

    private function validarDatos(
        Request $request,
        ?User $usuario = null
    ): array {
        return $request->validate([
            ...UserDataRules::names(),

            'email' => UserDataRules::email(
                unique: true,
                user: $usuario
            ),

            'password' => PasswordPolicy::newPasswordRules(
                $usuario === null
            ),

            ...UserDataRules::professionalDocument(
                $usuario?->profesional?->idprofesionalsalud
            ),

            'telefono' => UserDataRules::phone(),

            'servicios' => 'nullable|array',

            'servicios.*' => [
                'integer',
                'distinct',
                Rule::exists('servicio', 'idservicio')
                    ->where(function ($query) {
                        $query
                            ->where('estadoservicio', 'Activo')
                            ->whereIn(
                                'idtiposervicio',
                                TipoServicio::where(
                                    'estadotiposervicio',
                                    'Activo'
                                )->pluck('idtiposervicio')->all()
                            );
                    }),
            ],
        ]);
    }

    private function sincronizarServicios(
        ProfesionalSalud $profesional,
        array $serviciosSeleccionados
    ): void {
        $serviciosDisponibles = Servicio::query()
            ->where('estadoservicio', 'Activo')
            ->whereHas('tipoServicio', function ($query) {
                $query->where(
                    'estadotiposervicio',
                    'Activo'
                );
            })
            ->pluck('idservicio');

        PerfilServicio::query()
            ->where(
                'idprofesionalsalud',
                $profesional->idprofesionalsalud
            )
            ->whereIn(
                'idservicio',
                $serviciosDisponibles
            )
            ->whereNotIn(
                'idservicio',
                $serviciosSeleccionados
            )
            ->update([
                'estadoperfil' => 'Inactivo',
            ]);

        foreach ($serviciosSeleccionados as $idservicio) {
            $servicio = Servicio::find($idservicio);

            if (! $servicio) {
                continue;
            }

            PerfilServicio::updateOrCreate(
                [
                    'idprofesionalsalud' => $profesional->idprofesionalsalud,

                    'idservicio' => $servicio->idservicio,
                ],
                [
                    'idtiposervicio' => $servicio->idtiposervicio,

                    'fechaasignacion' => now(),

                    'estadoperfil' => 'Activo',
                ]
            );
        }
    }
}
