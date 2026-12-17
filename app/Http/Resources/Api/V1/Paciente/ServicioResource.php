<?php

namespace App\Http\Resources\Api\V1\Paciente;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'idservicio' => (int) $this->idservicio,

            'idtiposervicio' => (int) $this->idtiposervicio,

            'nombre' => $this->nombre,

            'precio' => $this->precio === null
                ? null
                : (string) $this->precio,

            'prerequisitos' => $this->prerequisitos,
        ];
    }
}
