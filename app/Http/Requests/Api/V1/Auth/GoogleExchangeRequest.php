<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class GoogleExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:64', 'alpha_num:ascii'],
            'code_verifier' => ['required', 'string', 'size:64', 'alpha_num:ascii'],
        ];
    }
}