<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePatientProfileIsComplete
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        abort_unless(
            $user && $user->rol === 'paciente',
            403
        );

        if ($user->hasCompletePatientProfile()) {
            return $next($request);
        }

        if (
            $request->expectsJson() ||
            $request->routeIs('Paciente.citas.horarios')
        ) {
            return response()->json([
                'message' => 'Debes completar tu perfil de paciente antes de agendar una cita.',
                'code' => 'PATIENT_PROFILE_INCOMPLETE',
            ], 409);
        }

        if ($request->routeIs('Paciente.citas.create')) {
            return response()->view(
                'Paciente.citas.perfil-incompleto'
            );
        }

        return redirect()->route(
            'Paciente.citas.create'
        );
    }
}
