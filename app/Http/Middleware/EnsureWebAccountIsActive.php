<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $usuario = $request->user('web');

        if (
            $usuario !== null
            && $usuario->estado !== 'activo'
        ) {
            $guard = Auth::guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->logoutCurrentDevice();
            } else {
                Auth::logout();
            }

            $request->session()->invalidate();

            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'La cuenta se encuentra inactiva.',
                ], 403);
            }

            return redirect()
                ->route('login')
                ->withErrors([
                    'form.email' =>
                    'La cuenta se encuentra inactiva.',
                ]);
        }

        return $next($request);
    }
}
