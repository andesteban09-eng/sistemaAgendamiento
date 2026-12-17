<?php

namespace App\Http\Resources\Api\V1\Paciente;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TipoServicioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'idtiposervicio' => (int) $this->idtiposervicio,

            'nombre' => $this->nombre,

            'descripcion' => $this->descripcion,
        ];
    }
}
