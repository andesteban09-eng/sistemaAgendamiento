<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Rules\UserDataRules;
use App\Services\Profile\ProfileService;
use App\Services\Security\AccountSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
                'paciente'
            );

            $profiles->savePatientProfile(
                $usuario,
                null,
                $datos
            );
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
        AccountSecurityService $accounts,
        ProfileService $profiles
    ) {
        abort_unless($paciente->rol === 'paciente', 404);

        $datos = $this->validarDatos(
            $request,
            $paciente
        );

        DB::transaction(function () use (
            $paciente,
            $datos,
            $accounts,
            $profiles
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

            $accounts->updateAccount(
                $usuario,
                [
                    'name' => $datos['name'],
                    'last_name' => $datos['last_name'],
                    'email' => $datos['email'],
                ]
            );

            $profiles->savePatientProfile(
                $usuario,
                $perfil,
                $datos
            );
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
        $perfil = $usuario?->paciente;

        $reglas = [
            ...UserDataRules::names(),

            'email' => UserDataRules::email(
                unique: true,
                user: $usuario
            ),

            ...UserDataRules::patientDocument(
                $perfil?->idpaciente
            ),

            ...UserDataRules::patientContact(),
        ];

        if ($usuario === null) {
            $reglas['password'] =
                PasswordPolicy::newPasswordRules();
        }

        return $request->validate($reglas);
    }
}
