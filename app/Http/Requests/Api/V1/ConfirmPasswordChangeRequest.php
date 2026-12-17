<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;

class ConfirmPasswordChangeRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'challenge_id' => [
                'required',
                'string',
                'uuid',
            ],

            'current_password' => PasswordPolicy::credentialsRules(),

            'password' => PasswordPolicy::rules(),

            'password_confirmation' => [
                'required',
                'string',
            ],
        ];
    }
}
