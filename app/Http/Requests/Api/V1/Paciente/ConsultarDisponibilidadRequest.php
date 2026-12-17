<?php

namespace App\Http\Requests\Api\V1\Paciente;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConsultarDisponibilidadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desde' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.now('America/Bogota')->toDateString(),
            ],

            'hasta' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:desde',
            ],

            'idsede' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $permitidos = array_keys($this->rules());

                foreach (array_keys($this->all()) as $campo) {
                    if (! in_array($campo, $permitidos, true)) {
                        $validator->errors()->add(
                            $campo,
                            'Este atributo no está permitido.'
                        );
                    }
                }
                if (
                    $validator->errors()->has('desde')
                    || $validator->errors()->has('hasta')
                ) {
                    return;
                }

                $desde = Carbon::parse(
                    $this->input('desde'),
                    'America/Bogota'
                )->startOfDay();

                $hasta = Carbon::parse(
                    $this->input('hasta'),
                    'America/Bogota'
                )->startOfDay();

                if ($hasta->gt($desde->copy()->addDays(30))) {
                    $validator->errors()->add(
                        'hasta',
                        'El rango de consulta no puede superar los 31 días.'
                    );
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'desde.required' => 'Debes indicar la fecha inicial.',

            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',

            'desde.after_or_equal' => 'La fecha inicial no puede ser anterior a hoy.',

            'hasta.required' => 'Debes indicar la fecha final.',

            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',

            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',

            'idsede.integer' => 'El identificador de la sede debe ser un entero.',

            'idsede.min' => 'El identificador de la sede no es válido.',
        ];
    }
}
