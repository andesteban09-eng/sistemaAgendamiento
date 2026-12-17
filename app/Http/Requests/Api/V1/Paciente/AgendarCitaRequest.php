<?php

namespace App\Http\Requests\Api\V1\Paciente;

use Illuminate\Foundation\Http\FormRequest;

class AgendarCitaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idtiposervicio' => [
                'bail',
                'required',
                'integer',
                'min:1',
            ],

            'idservicio' => [
                'bail',
                'required',
                'integer',
                'min:1',
            ],

            'idhorariodispo' => [
                'bail',
                'required',
                'integer',
                'min:1',
            ],

            'detalle' => [
                'nullable',
                'string',
                'max:100',
            ],

            'idpaciente' => ['prohibited'],
            'idusuario' => ['prohibited'],
            'estadocita' => ['prohibited'],
            'fechacita' => ['prohibited'],
            'numreprogramaciones' => ['prohibited'],
            'rol' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'idtiposervicio.required' => 'Debes seleccionar un tipo de servicio.',

            'idservicio.required' => 'Debes seleccionar un servicio.',

            'idhorariodispo.required' => 'Debes seleccionar un horario.',

            'detalle.max' => 'Las observaciones no pueden superar los 100 caracteres.',

            'prohibited' => 'El campo :attribute no puede ser establecido por el cliente.',
        ];
    }
}
