<?php

namespace App\Http\Requests\Api\V1\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Hash;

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
                'current_password' => ['sometimes', 'required', 'string'],
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $user = $this->user();

            if ($validator->errors()->has('email')) {
                return;
            }

            if ($this->input('email') === $user->email) {
                return;
            }

            if ($user->google_id) {
                $validator->errors()->add(
                    'email',
                    'Google accounts cannot change their email address.'
                );

                return;
            }

            if ($validator->errors()->has('current_password')) {
                return;
            }

            if (
                ! $user->password ||
                ! Hash::check($this->input('current_password', ''), $user->password)
            ) {
                $validator->errors()->add(
                    'current_password',
                    'The current password is required and must be correct to change your email address.'
                );
            }
        });
    }

    public function bodyParameters(): array
    {
        return [
            'name' => [
                'description' => 'The user\'s first name.',
                'example' => 'John',
            ],
            'last_name' => [
                'description' => 'The user\'s last name.',
                'example' => 'Doe',
            ],
            'email' => [
                'description' => 'The user\'s email address. Changing it requires the current password, resets email verification, and revokes all active access tokens. Google accounts cannot change their email address.',
                'example' => 'john@example.com',
            ],
            'current_password' => [
                'description' => 'The user\'s current password. Required only when changing the email address.',
                'example' => 'password123',
            ],
        ];
    }
}
