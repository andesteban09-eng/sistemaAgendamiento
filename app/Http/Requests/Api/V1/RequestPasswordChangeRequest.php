<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PasswordPolicy;

class RequestPasswordChangeRequest extends StrictFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => PasswordPolicy::credentialsRules(),
        ];
    }
}
