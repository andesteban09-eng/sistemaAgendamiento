<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:255',
            ],

            'password' => [
                'bail',
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail(
                            'La contraseña no puede superar los 72 bytes.'
                        );
                    }
                },
            ],

            'device_name' => [
                'bail',
                'required',
                'string',
                'max:100',
            ],
        ];
    }
}
