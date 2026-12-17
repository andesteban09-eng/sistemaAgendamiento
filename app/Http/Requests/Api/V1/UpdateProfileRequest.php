<?php

namespace App\Http\Requests\Api\V1;

class UpdateProfileRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usuario = $this->user();

        $rules = [
            'name' => ['sometimes'],
            'last_name' => ['sometimes'],
            'telefono' => ['sometimes'],
        ];

        if ($usuario->rol === 'paciente') {
            $rules['ciudad'] = ['sometimes'];
            $rules['direccion'] = ['sometimes'];

            if (! $usuario->hasCompletePatientProfile()) {
                $rules['tipodoc'] = ['sometimes'];
                $rules['numdoc'] = ['sometimes'];
            }
        }

        return $rules;
    }
}
