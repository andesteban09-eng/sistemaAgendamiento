<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;

class RequestEmailVerificationRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
            ],

            'password' => PasswordPolicy::credentialsRules(),
        ];
    }
}
