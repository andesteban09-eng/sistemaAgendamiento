<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $perfil = match ($this->rol) {
            'paciente' => $this->paciente,
            'profesional' => $this->profesional,
            default => null,
        };

        $datosPerfil = match (true) {
            $perfil === null => null,

            $this->rol === 'paciente' => [
                'tipodoc' => $perfil->tipodoc,
                'numdoc' => $perfil->numdoc,
                'telefono' => $perfil->telefono,
                'ciudad' => $perfil->ciudad,
                'direccion' => $perfil->direccion,
                'estado' => $perfil->estadopaciente,
            ],

            $this->rol === 'profesional' => [
                'tipodoc' => $perfil->tipodoc,
                'numdoc' => $perfil->numdoc,
                'telefono' => $perfil->telefono,
                'estado' => $perfil->estadoprofesionalsalud,
            ],

            default => null,
        };

        return [
            'user' => new UserResource($this->resource),

            'perfil_completo' => $perfil !== null,

            'puede_editar_documento' => $this->rol === 'paciente'
                && $perfil === null,

            'perfil' => $datosPerfil,
        ];
    }
}
