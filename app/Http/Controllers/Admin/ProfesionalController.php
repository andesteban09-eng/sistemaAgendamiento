<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PerfilServicio;
use App\Models\ProfesionalSalud;
use App\Models\Servicio;
use App\Models\TipoServicio;
use App\Models\User;
use App\Services\Profesionales\GestionProfesionalesService;
use App\Services\Security\AccountSecurityService;
use App\Services\Security\CredentialRevocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RuntimeException;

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

    public function store(Request $request)
    {
        $datos = $this->validarDatos($request);

        DB::transaction(function () use ($datos) {
            $usuario = User::create([
                'name' => $datos['name'],
                'last_name' => $datos['last_name'],
                'email' => $datos['email'],
                'password' => Hash::make($datos['password']),
                'rol' => 'profesional',
                'estado' => 'activo',
            ]);

            $profesional = $usuario->profesional()->create([
                'tipodoc' => $datos['tipodoc'],
                'numdoc' => $datos['numdoc'],
                'telefono' => $datos['telefono'],
                'estadoprofesionalsalud' =>
                ProfesionalSalud::ESTADO_ACTIVO,
            ]);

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
        CredentialRevocationService $credentials
    ) {
        abort_unless($profesional->rol === 'profesional', 404);

        $datos = $this->validarDatos(
            $request,
            $profesional
        );

        DB::transaction(function () use (
            $datos,
            $profesional,
            $credentials
        ) {
            // Mantener el orden de bloqueo:
            // perfil profesional y posteriormente cuenta.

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

            // Actualizar datos personales sin modificar
            // el estado de la cuenta.

            $usuario->fill([
                'name' => $datos['name'],
                'last_name' => $datos['last_name'],
                'email' => $datos['email'],
            ]);

            $correoModificado = $usuario->isDirty('email');

            $passwordModificado =
                !empty($datos['password'])
                && !Hash::check(
                    $datos['password'],
                    $usuario->password
                );

            if ($correoModificado) {
                $usuario->email_verified_at = null;
            }

            if ($passwordModificado) {
                $usuario->password = Hash::make(
                    $datos['password']
                );
            }

            if (!$usuario->save()) {
                throw new RuntimeException(
                    'No fue posible actualizar la cuenta.'
                );
            }

            // Completar o actualizar el perfil profesional.
            // Los perfiles existentes conservan su estado operativo.

            if (!$perfil) {
                $perfil = new ProfesionalSalud([
                    'estadoprofesionalsalud' =>
                    ProfesionalSalud::ESTADO_ACTIVO,
                ]);
            }

            $perfil->fill([
                'tipodoc' => $datos['tipodoc'],
                'numdoc' => $datos['numdoc'],
                'telefono' => $datos['telefono'],
            ]);

            if (!$usuario->profesional()->save($perfil)) {
                throw new RuntimeException(
                    'No fue posible actualizar el perfil profesional.'
                );
            }

            $this->sincronizarServicios(
                $perfil,
                $datos['servicios'] ?? []
            );

            // Revocar credenciales únicamente cuando
            // cambien los datos sensibles de autenticación.

            if ($correoModificado || $passwordModificado) {
                $credentials->revoke($usuario);
            }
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

        if (!$perfil) {
            return redirect()
                ->route('admin.profesionales.index')
                ->withErrors([
                    'profesional' =>
                    'El usuario no tiene un perfil profesional registrado.',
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
                        . 'desactivación. El cierre se realizará '
                        . 'cuando estas sean resueltas.'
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
        $emailUnico = Rule::unique('users', 'email');

        $documentoUnico = Rule::unique(
            'profesionalsalud',
            'numdoc'
        );

        if ($usuario) {
            $emailUnico->ignore($usuario->id);

            if ($usuario->profesional) {
                $documentoUnico->ignore(
                    $usuario->profesional->idprofesionalsalud,
                    'idprofesionalsalud'
                );
            }
        }

        return $request->validate([
            'name' => 'required|string|max:255',

            'last_name' => 'required|string|max:255',

            'email' => [
                'required',
                'email',
                'max:255',
                $emailUnico,
            ],

            'password' => [
                $usuario ? 'nullable' : 'required',
                'string',
                'min:8',
            ],

            'tipodoc' => 'required|string|max:40',

            'numdoc' => [
                'required',
                'string',
                'max:45',
                $documentoUnico,
            ],

            'telefono' => 'required|string|max:20',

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

            if (!$servicio) {
                continue;
            }

            PerfilServicio::updateOrCreate(
                [
                    'idprofesionalsalud' =>
                    $profesional->idprofesionalsalud,

                    'idservicio' =>
                    $servicio->idservicio,
                ],
                [
                    'idtiposervicio' =>
                    $servicio->idtiposervicio,

                    'fechaasignacion' => now(),

                    'estadoperfil' => 'Activo',
                ]
            );
        }
    }
}
