<?php

namespace App\Http\Requests\Api\V1;

class RegistrarDispositivoRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fcm_token' => [
                'bail',
                'required',
                'string',
                'max:4096',
                'regex:/\A[!-~]+\z/',
            ],

            'plataforma' => [
                'required',
                'string',
                'in:android,ios',
            ],
        ];
    }
}
