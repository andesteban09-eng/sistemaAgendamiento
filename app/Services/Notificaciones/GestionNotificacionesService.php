<?php

namespace App\Services\Notificaciones;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GestionNotificacionesService
{
    public function listar(
        User $usuario,
        array $filtros = []
    ): LengthAwarePaginator {
        $consulta = $usuario->notifications();

        if (array_key_exists('leida', $filtros)) {
            if ((bool) $filtros['leida']) {
                $consulta->whereNotNull('read_at');
            } else {
                $consulta->whereNull('read_at');
            }
        }

        return $consulta
            ->orderByDesc('id')
            ->paginate(
                perPage: (int) ($filtros['per_page'] ?? 15),
                page: (int) ($filtros['page'] ?? 1)
            );
    }

    public function contarNoLeidas(User $usuario): int
    {
        return $usuario->unreadNotifications()->count();
    }

    public function marcarComoLeida(
        User $usuario,
        string $id
    ): void {
        $consulta = $usuario->notifications()
            ->whereKey($id);

        $consulta->firstOrFail();

        $consulta
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);
    }

    public function marcarTodasComoLeidas(
        User $usuario
    ): void {
        $usuario->unreadNotifications()->update([
            'read_at' => now(),
        ]);
    }
}
