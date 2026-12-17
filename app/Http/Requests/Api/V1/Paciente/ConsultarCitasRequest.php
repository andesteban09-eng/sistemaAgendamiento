<?php

namespace App\Http\Requests\Api\V1\Paciente;

use App\Models\Cita;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConsultarCitasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => [
                'sometimes',
                'required',
                'string',
                Rule::in([
                    Cita::ESTADO_PENDIENTE,
                    Cita::ESTADO_CONFIRMADA,
                    Cita::ESTADO_REALIZADA,
                    Cita::ESTADO_CANCELADA,
                    Cita::ESTADO_NO_ASISTIO,
                ]),
            ],

            'desde' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
            ],

            'hasta' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::when(
                    $this->has('desde'),
                    ['after_or_equal:desde']
                ),
            ],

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
            },
        ];
    }
}
