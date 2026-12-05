<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Paciente;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use App\Services\Security\CredentialRevocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RuntimeException;

class PacienteController extends Controller
{
    public function index()
    {
        $pacientes = User::query()
            ->where('rol', 'paciente')
            ->with('paciente')
            ->orderBy('id', 'asc')
            ->get();

        return view(
            'admin.pacientes.index',
            compact('pacientes')
        );
    }

    public function create()
    {
        return view('admin.pacientes.create');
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
                'rol' => 'paciente',
                'estado' => 'activo',
            ]);

            Paciente::create([
                'tipodoc' => $datos['tipodoc'],
                'numdoc' => $datos['numdoc'],
                'telefono' => $datos['telefono'],
                'direccion' => $datos['direccion'],
                'ciudad' => $datos['ciudad'],
                'fecharegistro' => now(),
                'estadopaciente' => 'Activo',
                'idusuario' => $usuario->id,
            ]);
        }, 3);

        return redirect()
            ->route('admin.pacientes.index')
            ->with(
                'success',
                'Paciente registrado correctamente.'
            );
    }

    public function show(User $paciente)
    {
        abort_unless($paciente->rol === 'paciente', 404);

        $usuario = $paciente;
        $paciente = $usuario->paciente;

        return view(
            'admin.pacientes.show',
            compact('usuario', 'paciente')
        );
    }

    public function edit(User $paciente)
    {
        abort_unless($paciente->rol === 'paciente', 404);

        $usuario = $paciente;
        $paciente = $usuario->paciente;

        return view(
            'admin.pacientes.edit',
            compact('usuario', 'paciente')
        );
    }

    public function update(
        Request $request,
        User $paciente,
        CredentialRevocationService $credentials
    ) {
        abort_unless($paciente->rol === 'paciente', 404);

        $datos = $this->validarDatos(
            $request,
            $paciente
        );

        DB::transaction(function () use (
            $paciente,
            $datos,
            $credentials
        ) {
            $usuario = User::query()
                ->whereKey($paciente->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $usuario->rol === 'paciente',
                404
            );

            $perfil = $usuario->paciente()
                ->lockForUpdate()
                ->first();

            $usuario->fill([
                'name' => $datos['name'],
                'last_name' => $datos['last_name'],
                'email' => $datos['email'],
            ]);

            $correoModificado = $usuario->isDirty('email');

            if ($correoModificado) {
                $usuario->email_verified_at = null;
            }

            if (!$usuario->save()) {
                throw new RuntimeException(
                    'No fue posible actualizar '
                        . 'la cuenta del paciente.'
                );
            }

            if ($perfil === null) {
                $perfil = new Paciente();

                $perfil->fecharegistro = now();
            }

            $perfil->fill([
                'tipodoc' => $datos['tipodoc'],
                'numdoc' => $datos['numdoc'],
                'telefono' => $datos['telefono'],
                'direccion' => $datos['direccion'],
                'ciudad' => $datos['ciudad'],
                'estadopaciente' => $usuario->estado === 'activo'
                    ? 'Activo'
                    : 'Inactivo',
            ]);

            if (!$usuario->paciente()->save($perfil)) {
                throw new RuntimeException(
                    'No fue posible actualizar '
                        . 'el perfil del paciente.'
                );
            }

            if ($correoModificado) {
                $credentials->revoke($usuario);
            }
        }, 3);

        return redirect()
            ->route('admin.pacientes.index')
            ->with(
                'success',
                'Paciente actualizado correctamente.'
            );
    }

    public function destroy(
        User $paciente,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($paciente->rol === 'paciente', 404);

        $accountSecurity->deactivate($paciente);

        return redirect()
            ->route('admin.pacientes.index')
            ->with(
                'success',
                'Cuenta del paciente desactivada correctamente.'
            );
    }

    public function toggleEstado(
        User $paciente,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($paciente->rol === 'paciente', 404);

        $estado = $accountSecurity->toggle($paciente);

        $mensaje = $estado === 'activo'
            ? 'Cuenta del paciente activada correctamente.'
            : 'Cuenta del paciente desactivada correctamente.';

        return redirect()
            ->route('admin.pacientes.index')
            ->with('success', $mensaje);
    }

    private function validarDatos(
        Request $request,
        ?User $usuario = null
    ): array {
        $emailUnico = Rule::unique('users', 'email');

        $documentoUnico = Rule::unique(
            'paciente',
            'numdoc'
        );

        if ($usuario !== null) {
            $emailUnico->ignore($usuario->id);

            $perfil = $usuario->paciente;

            if ($perfil !== null) {
                $documentoUnico->ignore(
                    $perfil->idpaciente,
                    'idpaciente'
                );
            }
        }

        $reglas = [
            'name' => 'required|string|max:255',

            'last_name' => 'required|string|max:255',

            'email' => [
                'required',
                'email',
                'max:255',
                $emailUnico,
            ],

            'tipodoc' => 'required|string|max:40',

            'numdoc' => [
                'required',
                'string',
                'max:45',
                $documentoUnico,
            ],

            'telefono' => 'required|string|max:20',

            'direccion' => 'required|string|max:150',

            'ciudad' => 'required|string|max:60',
        ];

        if ($usuario === null) {
            $reglas['password'] = [
                'required',
                'string',
                'min:8',
            ];
        }

        return $request->validate($reglas);
    }
}
