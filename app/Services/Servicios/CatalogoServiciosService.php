<?php

namespace App\Services\Servicios;

use App\Models\TipoServicio;
use Illuminate\Database\Eloquent\Collection;

class CatalogoServiciosService
{
    public function tiposActivos(): Collection
    {
        return TipoServicio::query()
            ->where('estadotiposervicio', 'Activo')
            ->orderBy('nombre')
            ->get();
    }

    public function obtenerTipoActivo(
        int $idtiposervicio
    ): TipoServicio {
        return TipoServicio::query()
            ->whereKey($idtiposervicio)
            ->where('estadotiposervicio', 'Activo')
            ->firstOrFail();
    }

    public function serviciosActivos(
        int $idtiposervicio
    ): Collection {
        $tipo = $this->obtenerTipoActivo(
            $idtiposervicio
        );

        return $tipo->servicios()
            ->where('estadoservicio', 'Activo')
            ->orderBy('nombre')
            ->get();
    }

    public function catalogoCompleto(): Collection
    {
        return TipoServicio::query()
            ->where('estadotiposervicio', 'Activo')
            ->with([
                'servicios' => function ($query) {
                    $query
                        ->where('estadoservicio', 'Activo')
                        ->orderBy('nombre');
                },
            ])
            ->orderBy('nombre')
            ->get();
    }
}
