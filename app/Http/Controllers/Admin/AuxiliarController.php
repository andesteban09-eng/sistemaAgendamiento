<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Rules\UserDataRules;
use App\Services\Security\AccountSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuxiliarController extends Controller
{
    public function index()
    {
        $auxiliares = User::query()
            ->where('rol', 'auxiliar')
            ->orderBy('id', 'desc')
            ->get();

        return view(
            'admin.auxiliares.index',
            compact('auxiliares')
        );
    }

    public function create()
    {
        return view('admin.auxiliares.create');
    }

    public function store(
        Request $request,
        AccountSecurityService $accounts
    ) {
        $datos = $this->validarDatos($request);

        $accounts->createAccount(
            $datos,
            'auxiliar'
        );

        return redirect()
            ->route('admin.auxiliares.index')
            ->with(
                'success',
                'Auxiliar registrado correctamente.'
            );
    }

    public function show(User $auxiliar)
    {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        return view(
            'admin.auxiliares.show',
            compact('auxiliar')
        );
    }

    public function edit(User $auxiliar)
    {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        return view(
            'admin.auxiliares.edit',
            compact('auxiliar')
        );
    }

    public function update(
        Request $request,
        User $auxiliar,
        AccountSecurityService $accounts
    ) {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        $datos = $this->validarDatos(
            $request,
            $auxiliar
        );

        DB::transaction(function () use (
            $auxiliar,
            $datos,
            $accounts
        ) {
            $usuario = User::query()
                ->whereKey($auxiliar->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $usuario->rol === 'auxiliar',
                404
            );

            $accounts->updateAccount(
                $usuario,
                $datos
            );
        }, 3);

        return redirect()
            ->route('admin.auxiliares.index')
            ->with(
                'success',
                'Auxiliar actualizado correctamente.'
            );
    }

    public function destroy(
        User $auxiliar,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        $accountSecurity->deactivate($auxiliar);

        return redirect()
            ->route('admin.auxiliares.index')
            ->with(
                'success',
                'Cuenta del auxiliar desactivada correctamente.'
            );
    }

    public function toggleEstado(
        User $auxiliar,
        AccountSecurityService $accountSecurity
    ) {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        $estado = $accountSecurity->toggle($auxiliar);

        $mensaje = $estado === 'activo'
            ? 'Cuenta del auxiliar activada correctamente.'
            : 'Cuenta del auxiliar desactivada correctamente.';

        return redirect()
            ->route('admin.auxiliares.index')
            ->with('success', $mensaje);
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
        ]);
    }
}
