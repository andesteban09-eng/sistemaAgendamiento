<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class StrictFormRequest extends FormRequest
{
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $allowed = array_keys($this->rules());

                $unknown = array_diff(
                    array_keys($this->all()),
                    $allowed
                );

                foreach ($unknown as $field) {
                    $validator->errors()->add(
                        $field,
                        'Este atributo no está permitido.'
                    );
                }
            },
        ];
    }
}
