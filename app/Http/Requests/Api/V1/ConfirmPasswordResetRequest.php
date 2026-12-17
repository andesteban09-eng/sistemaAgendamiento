<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;

class ConfirmPasswordResetRequest extends StrictFormRequest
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

            'recovery_token' => [
                'required',
                'string',
                'regex:/\A[a-f0-9]{64}\z/',
            ],

            'password' => PasswordPolicy::rules(),

            'password_confirmation' => [
                'required',
                'string',
            ],
        ];
    }
}
