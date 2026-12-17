<?php

namespace App\Http\Requests\Api\V1\Profesional;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConsultarAgendaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->rol === 'profesional';
    }

    public function rules(): array
    {
        return [
            'desde' => [
                'bail',
                'required',
                'date_format:Y-m-d',
            ],

            'hasta' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                'after_or_equal:desde',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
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

                if ($desde->diffInDays($hasta) > 41) {
                    $validator->errors()->add(
                        'hasta',
                        'El intervalo de consulta no puede superar los 42 días.'
                    );
                }

                $permitidos = ['desde', 'hasta'];

                foreach (array_keys($this->all()) as $campo) {
                    if (! in_array($campo, $permitidos, true)) {
                        $validator->errors()->add(
                            $campo,
                            'Este parámetro no está permitido.'
                        );
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'desde.required' => 'Debes indicar la fecha inicial.',

            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',

            'hasta.required' => 'Debes indicar la fecha final.',

            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',

            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ];
    }
}
