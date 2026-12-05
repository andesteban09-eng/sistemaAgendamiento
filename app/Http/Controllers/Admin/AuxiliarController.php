<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use App\Services\Security\CredentialRevocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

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

    public function store(Request $request)
    {
        $datos = $this->validarDatos($request);

        User::create([
            'name' => $datos['name'],
            'last_name' => $datos['last_name'],
            'email' => $datos['email'],
            'password' => Hash::make($datos['password']),
            'rol' => 'auxiliar',
            'estado' => 'activo',
        ]);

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
        CredentialRevocationService $credentials
    ) {
        abort_unless($auxiliar->rol === 'auxiliar', 404);

        $datos = $this->validarDatos(
            $request,
            $auxiliar
        );

        DB::transaction(function () use (
            $auxiliar,
            $datos,
            $credentials
        ) {
            $usuario = User::query()
                ->whereKey($auxiliar->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $usuario->rol === 'auxiliar',
                404
            );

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

            $usuario->save();

            if ($correoModificado || $passwordModificado) {
                $credentials->revoke($usuario);
            }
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
        $emailUnico = Rule::unique('users', 'email');

        if ($usuario !== null) {
            $emailUnico->ignore($usuario->id);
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
        ]);
    }
}
