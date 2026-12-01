<?php

namespace App\Http\Requests\Api\V1\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'last_name' => ['required', 'string'],
            'email' => [
                'required',
                'email',
                Rule::unique('users')->ignore($this->user()?->id),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $user = $this->user();

            if ($user->google_id && $this->input('email') !== $user->email) {
                $validator->errors()->add(
                    'email',
                    'Google accounts cannot change their email address.'
                );
            }
        });
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => "The user's first name.",
                'example' => 'Wolfgang Amadeus',
            ],
            'last_name' => [
                'description' => "The user's last name.",
                'example' => 'Mozart',
            ],
            'email' => [
                'description' => "The user's email address. Must be unique and cannot be changed by Google accounts.",
                'example' => 'mozart@member.com',
            ],
        ];
    }
}
