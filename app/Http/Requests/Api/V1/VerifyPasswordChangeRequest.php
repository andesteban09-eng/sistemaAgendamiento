<?php

namespace App\Http\Requests\Api\V1;

class VerifyPasswordChangeRequest extends StrictFormRequest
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

            'otp' => [
                'required',
                'string',
                'regex:/\A[0-9]{6}\z/',
            ],
        ];
    }
}
