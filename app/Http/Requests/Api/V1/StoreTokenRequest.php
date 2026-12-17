<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;

class StoreTokenRequest extends StrictFormRequest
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

            'password' => PasswordPolicy::credentialsRules(),

            'device_name' => [
                'bail',
                'required',
                'string',
                'max:100',
            ],
        ];
    }
}
