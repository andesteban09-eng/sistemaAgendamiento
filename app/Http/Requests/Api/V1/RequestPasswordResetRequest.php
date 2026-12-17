<?php

namespace App\Http\Requests\Api\V1;

class RequestPasswordResetRequest extends StrictFormRequest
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

            'challenge_id' => [
                'required_with:recovery_token',
                'string',
                'uuid',
            ],

            'recovery_token' => [
                'required_with:challenge_id',
                'string',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ];
    }
}
