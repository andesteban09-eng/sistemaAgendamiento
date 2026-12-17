<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;
use App\Rules\UserDataRules;

class RegisterRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            ...UserDataRules::names(),

            'email' => UserDataRules::email(),

            'password' => PasswordPolicy::rules(),

            'password_confirmation' => [
                'required',
                'string',
                'max:72',
            ],
        ];
    }
}
