<?php

namespace App\Http\Requests\Api\V1\Paciente;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ActualizarCitaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idhorariodispo' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],

            'detalle' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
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
                    ! array_key_exists(
                        'idhorariodispo',
                        $this->all()
                    )
                    && ! array_key_exists(
                        'detalle',
                        $this->all()
                    )
                ) {
                    $validator->errors()->add(
                        'solicitud',
                        'Debes indicar al menos un atributo '
                            .'para actualizar.'
                    );
                }
            },
        ];
    }
}
