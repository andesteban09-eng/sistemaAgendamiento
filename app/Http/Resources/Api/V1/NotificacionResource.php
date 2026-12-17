<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class NotificacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $datos = $this->data;

        return [
            'id' => (string) $this->id,

            'tipo' => $datos['tipo'] ?? 'general',

            'titulo' => $datos['titulo']
                ?? 'Notificación',

            'mensaje' => $datos['mensaje'] ?? '',

            'idcita' => isset($datos['idcita'])
                ? (int) $datos['idcita']
                : null,

            'leida' => $this->read_at !== null,

            'leida_en' => $this->read_at
                ?->copy()
                ->setTimezone('America/Bogota')
                ->toIso8601String(),

            'creada_en' => $this->created_at
                ?->copy()
                ->setTimezone('America/Bogota')
                ->toIso8601String(),

            'datos' => (object) Arr::only($datos, [
                'estado',
                'motivo',
                'version',
                'anticipacion',
                'fecha',
                'hora',
                'sede',
                'servicio',
                'anterior',
                'nueva',
                'numreprogramaciones',
                'reprogramaciones_restantes',
            ]),
        ];
    }
}
