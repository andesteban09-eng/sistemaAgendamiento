<?php

namespace App\Http\Requests\Api\V1;

class ConsultarNotificacionesRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],

            'per_page' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:50',
            ],

            'leida' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ];
    }
}
